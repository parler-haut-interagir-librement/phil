<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Signature;

use Closure;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Domain\Contract\SignatureVersionStore;
use Phil\ActivitypubBundle\Domain\SignatureVersion;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Psr\Clock\ClockInterface;

/**
 * Sends a request signed by RFC 9421, then by the older draft when the server refuses the first, and keeps for each
 * server the generation it accepted: "double knocking", as the ActivityPub and HTTP Signatures report of the W3C Social
 * Web Community Group names it.
 */
final readonly class DoubleKnock
{
    /** How servers refuse a signature: Mastodon answers 401, Lemmy 400, others 403. */
    private const array REFUSALS = [400, 401, 403];

    public function __construct(
        private HttpSigner $cavage,
        private MessageSigner $rfc9421,
        private SignatureVersionStore $versions,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param ?string                             $body null for a request without a body
     * @param Closure(array<string, string>): int $send sends the request with the headers given, and returns the status
     *
     * @return int the status of the last answer
     */
    public function send(LocalActor $signer, string $method, Address $url, ?string $body, Closure $send): int
    {
        $known = $this->versions->find($url->host);
        $version = $known ?? SignatureVersion::Rfc9421;
        $status = $send($this->sign($version, $signer, $method, $url, $body));

        // A server that never read RFC 9421 may also break on it rather than refuse it.
        if (\in_array($status, self::REFUSALS, true) || (500 === $status && !$known instanceof SignatureVersion)) {
            $version = $version->other();
            $status = $send($this->sign($version, $signer, $method, $url, $body));
        }

        if ($status >= 200 && $status < 300 && $version !== $known) {
            $this->versions->save($url->host, $version);
        }

        return $status;
    }

    /**
     * @return array<string, string>
     */
    private function sign(SignatureVersion $version, LocalActor $signer, string $method, Address $url, ?string $body): array
    {
        return SignatureVersion::Rfc9421 === $version
            ? $this->rfc9421->sign($signer, $method, $url, $body, $this->clock->now())
            : $this->cavage->sign($signer, $method, $url, $body, $this->clock->now());
    }
}
