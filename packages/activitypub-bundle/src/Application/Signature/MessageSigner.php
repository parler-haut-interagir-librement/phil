<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Signature;

use DateTimeImmutable;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;

/**
 * Signs a request of an actor of the site by RFC 9421, with the components Mastodon requires: `@method`, `@target-uri`
 * and, with a body, `content-digest`.
 */
final readonly class MessageSigner
{
    /**
     * @param ?string $body null for a request without a body, such as a signed GET
     *
     * @return array<string, string> the headers to send
     */
    public function sign(LocalActor $signer, string $method, Address $url, ?string $body, DateTimeImmutable $now): array
    {
        $covered = null === $body ? [] : ['content-digest' => ContentDigest::of($body)];
        $signature = MessageSignature::covering(['@method', '@target-uri', ...array_keys($covered)], $now->getTimestamp(), $signer->actor->publicKey->id->value);
        $base = $signature->base($method, $url->origin(), $url->target, $covered);

        return [
            ...(isset($covered['content-digest']) ? ['Content-Digest' => $covered['content-digest']] : []),
            ...$signature->signedBy($signer->signature($base))->toHeaders(),
        ];
    }
}
