<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Signature;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Phil\ActivitypubBundle\Application\Contract\RemoteActors;
use Phil\ActivitypubBundle\Application\InboundRequest;
use Phil\ActivitypubBundle\Domain\Contract\SeenSignatureStore;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\Exception\RemoteUnreachable;
use Phil\ActivitypubBundle\Domain\Exception\SignatureRefused;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\PublicKey;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;
use Psr\Clock\ClockInterface;

/**
 * Checks the HTTP signature of a request to an inbox and returns the actor that made it. The `Signature-Input` header
 * tells RFC 9421 from the older draft: a request that has one is judged by RFC 9421 alone, or a false signature could be
 * passed off as an older one.
 */
final readonly class HttpSignatureVerifier
{
    /** The only algorithm of the Fediverse, by its name in RFC 9421. */
    public const string RSA = 'rsa-v1_5-sha256';

    /** Its names in the draft: `hs2019` takes the algorithm from the key, which is RSA for every server that sends it. */
    private const array CAVAGE_ALGORITHMS = ['rsa-sha256', 'hs2019'];

    /**
     * @param int $maxSkew how many seconds the date of a request may stray from the clock
     */
    public function __construct(
        private RemoteActors $actors,
        private SeenSignatureStore $seen,
        private ClockInterface $clock,
        private int $maxSkew = 300,
    ) {
    }

    /**
     * @param ?Address $author the actor the request speaks for: a key of another server is refused before it is read
     *
     * @throws SignatureRefused when the signature is missing, stale, seen already, covers too little, or does not match
     */
    public function verify(InboundRequest $request, ?Address $author = null): RemoteActor
    {
        $input = $request->header('signature-input');
        $signature = $request->header('signature') ?? throw SignatureRefused::because('the request is not signed');
        [$keyId, $signed, $bytes] = null === $input ? $this->cavage($request, $signature) : $this->rfc9421($request, $input, $signature);

        $actor = $this->signer($keyId, $author);
        $key = $actor->publicKey;

        if (!$key instanceof PublicKey || $key->id->value !== $keyId) {
            throw SignatureRefused::because('the actor does not hold the key');
        }

        $now = $this->clock->now();

        if (!$key->isUsableAt($now)) {
            throw SignatureRefused::because('the key is expired or revoked');
        }

        if (!$key->isRsa()) {
            throw SignatureRefused::because('the key is not an RSA key');
        }

        if (1 !== openssl_verify($signed, $bytes, $key->key(), \OPENSSL_ALGO_SHA256)) {
            throw SignatureRefused::because('the signature does not match the key');
        }

        // The text signed, not the signature: its bytes may be written in more than one way. A request dated ahead of the
        // clock stays valid for twice the skew.
        if (!$this->seen->remember(hash('sha256', $keyId."\n".$signed), $now->add(new DateInterval('PT'.(2 * $this->maxSkew).'S')), $now)) {
            throw SignatureRefused::because('the signature was received already');
        }

        return $actor;
    }

    /**
     * Whether the server of the actor says itself that the actor is gone, by a 410 at its address.
     */
    public function isGone(Address $actor): bool
    {
        try {
            $this->actors->fetch($actor);
        } catch (RemoteUnreachable $exception) {
            return 410 === $exception->status;
        } catch (InvalidDocument) {
            // The server still answers for the actor, though nobody can read how.
        }

        return false;
    }

    /**
     * @return array{string, string, string} the id of the key, the text signed and the signature
     */
    private function rfc9421(InboundRequest $request, string $input, string $header): array
    {
        $signature = MessageSignature::parse($input, $header);
        ['created' => $created, 'expires' => $expires, 'keyid' => $keyId, 'alg' => $algorithm] = $signature->parameters + ['created' => null, 'expires' => null, 'keyid' => null, 'alg' => self::RSA];

        if (!\is_string($keyId)) {
            throw SignatureRefused::because('the signature names no key');
        }

        if (self::RSA !== $algorithm) {
            throw SignatureRefused::because(\sprintf('the algorithm "%s" is not supported', $algorithm));
        }

        if (!$signature->covers('@method')) {
            throw SignatureRefused::because('the component "@method" is not signed');
        }

        if (!$this->coversAddress($signature, $request)) {
            throw SignatureRefused::because('the address of the request is not signed whole');
        }

        if ('' !== $request->body && !$signature->covers('content-digest')) {
            throw SignatureRefused::because('the component "content-digest" is not signed');
        }

        $now = $this->clock->now()->getTimestamp();

        if (!\is_int($created) || abs($now - $created) > $this->maxSkew) {
            throw SignatureRefused::because('the date is missing or too far from now');
        }

        if (null !== $expires && (!\is_int($expires) || $expires <= $now)) {
            throw SignatureRefused::because('the signature is expired');
        }

        if ('' !== $request->body && !ContentDigest::matches($request->header('content-digest') ?? '', $request->body)) {
            throw SignatureRefused::because('the digest does not match the body');
        }

        $host = $request->header('host') ?? throw SignatureRefused::because('the request names no host');

        return [$keyId, $signature->base($request->method, Address::originOf($this->withoutDefaultPort($host)), $request->target, $request->headers), $signature->signature];
    }

    /**
     * `@target-uri`, or the components that say as much: the authority, then the path with its query.
     */
    private function coversAddress(MessageSignature $signature, InboundRequest $request): bool
    {
        return $signature->covers('@target-uri') || ($signature->covers('@authority') && (
            $signature->covers('@request-target')
            || ($signature->covers('@path') && ($signature->covers('@query') || !str_contains($request->target, '?')))
        ));
    }

    private function withoutDefaultPort(string $host): string
    {
        $host = strtolower($host);

        return str_ends_with($host, ':443') ? substr($host, 0, -4) : $host;
    }

    /**
     * @return array{string, string, string} the id of the key, the text signed and the signature
     */
    private function cavage(InboundRequest $request, string $header): array
    {
        $signature = SignatureHeader::parse($header);

        if (!\in_array($signature->algorithm, self::CAVAGE_ALGORITHMS, true)) {
            throw SignatureRefused::because(\sprintf('the algorithm "%s" is not supported', $signature->algorithm));
        }

        foreach (['(request-target)', 'host', 'date', ...('' === $request->body ? [] : ['digest'])] as $required) {
            if (!\in_array($required, $signature->headers, true)) {
                throw SignatureRefused::because(\sprintf('the header "%s" is not signed', $required));
            }
        }

        $this->checkDate($request->header('date') ?? '');

        if ('' !== $request->body && !hash_equals(Digest::of($request->body), $request->header('digest') ?? '')) {
            throw SignatureRefused::because('the digest does not match the body');
        }

        return [$signature->keyId, SigningString::of($request->method, $request->target, $request->headers, $signature->headers), $signature->signature];
    }

    private function checkDate(string $date): void
    {
        $sent = DateTimeImmutable::createFromFormat('D, d M Y H:i:s \G\M\T', $date, new DateTimeZone('UTC'));

        if (false === $sent || abs($this->clock->now()->getTimestamp() - $sent->getTimestamp()) > $this->maxSkew) {
            throw SignatureRefused::because('the date is missing or too far from now');
        }
    }

    private function signer(string $keyId, ?Address $author): RemoteActor
    {
        try {
            $key = Address::of($keyId, 'keyId');

            if ($author instanceof Address && $key->host !== $author->host) {
                throw SignatureRefused::because('the key is not of the server of the actor');
            }

            return $this->actors->fetch($key);
        } catch (InvalidDocument|RemoteUnreachable $exception) {
            throw SignatureRefused::because('the key cannot be read: '.$exception->getMessage());
        }
    }
}
