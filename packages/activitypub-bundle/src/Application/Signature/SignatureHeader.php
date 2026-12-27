<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Signature;

use Phil\ActivitypubBundle\Domain\Exception\SignatureRefused;
use SodiumException;

/**
 * The `Signature` header of draft-cavage-http-signatures-12, the one Mastodon, Lemmy and Mbin send.
 */
final readonly class SignatureHeader
{
    /**
     * @param list<string> $headers the signed headers, in lowercase and in their order
     */
    private function __construct(
        public string $keyId,
        public string $algorithm,
        public array $headers,
        public string $signature,
    ) {
    }

    /**
     * @throws SignatureRefused when the header lacks a parameter, or its signature is not base64
     */
    public static function parse(string $header): self
    {
        preg_match_all('/([a-zA-Z]+)="([^"]*)"/', $header, $pairs, \PREG_SET_ORDER);
        $parameters = [];

        foreach ($pairs as [, $name, $value]) {
            $parameters[$name] ??= $value;
        }

        $keyId = $parameters['keyId'] ?? '';

        try {
            $signature = sodium_base642bin($parameters['signature'] ?? '', \SODIUM_BASE64_VARIANT_ORIGINAL);
        } catch (SodiumException) {
            $signature = '';
        }

        if ('' === $keyId || '' === $signature) {
            throw SignatureRefused::because('the header lacks a keyId or a base64 signature');
        }

        // The draft signs only the Date header when none is named.
        $headers = array_values(array_filter(explode(' ', strtolower($parameters['headers'] ?? 'date')), static fn (string $name): bool => '' !== $name));

        return new self($keyId, strtolower($parameters['algorithm'] ?? 'hs2019'), $headers, $signature);
    }

    public function toString(): string
    {
        return \sprintf('keyId="%s",algorithm="%s",headers="%s",signature="%s"', $this->keyId, $this->algorithm, implode(' ', $this->headers), sodium_bin2base64($this->signature, \SODIUM_BASE64_VARIANT_ORIGINAL));
    }

    /**
     * @param list<string> $headers
     */
    public static function of(string $keyId, array $headers, string $signature): self
    {
        return new self($keyId, 'rsa-sha256', $headers, $signature);
    }
}
