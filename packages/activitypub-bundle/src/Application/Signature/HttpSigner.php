<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Signature;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;

/**
 * Signs a request of an actor of the site by draft-cavage-http-signatures-12, as Mastodon checks it:
 * `(request-target)`, `host`, `date` and, with a body, `digest`, by RSA with SHA-256.
 */
final readonly class HttpSigner
{
    /**
     * @param ?string $body null for a request without a body, such as a signed GET
     *
     * @return array<string, string> the headers to send, `Signature` among them
     */
    public function sign(LocalActor $signer, string $method, Address $url, ?string $body, DateTimeImmutable $now): array
    {
        $headers = ['host' => $url->host, 'date' => $now->setTimezone(new DateTimeZone('UTC'))->format('D, d M Y H:i:s \G\M\T')];

        if (null !== $body) {
            $headers['digest'] = Digest::of($body);
        }

        $names = ['(request-target)', ...array_keys($headers)];

        $signature = $signer->signature(SigningString::of($method, $url->target, $headers, $names));

        return [
            'Host' => $headers['host'],
            'Date' => $headers['date'],
            ...(null === $body ? [] : ['Digest' => $headers['digest']]),
            'Signature' => SignatureHeader::of($signer->actor->publicKey->id->value, $names, $signature)->toString(),
        ];
    }
}
