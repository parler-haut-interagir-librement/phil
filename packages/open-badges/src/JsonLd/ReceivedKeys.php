<?php

declare(strict_types=1);

namespace Phil\OpenBadges\JsonLd;

use Phil\OpenBadges\Exception\InvalidCredential;

/**
 * What the keys of a received document must follow. The signature covers the quads only, while the document is read by
 * its compact keys once it verifies: its contexts are URLs, and what they have a term for is written with that term, so
 * that the keys say what the quads say.
 *
 * @internal
 */
final class ReceivedKeys
{
    /**
     * @throws InvalidCredential when a context is written in the document
     */
    public static function checkContexts(mixed $context): void
    {
        foreach (\is_array($context) && array_is_list($context) ? $context : [$context] as $one) {
            if (!\is_string($one)) {
                throw InvalidCredential::because('The JSON-LD contexts of a secured credential are URLs: a context written in the document is refused.');
            }
        }
    }

    /**
     * @throws InvalidCredential when a property or a type is written otherwise than with its term
     */
    public static function checkTerm(string $written, ActiveContext $context): void
    {
        if (!\array_key_exists($written, $context->terms) && $context->hasTermFor($context->expandIri($written, true))) {
            throw InvalidCredential::because(\sprintf('A secured credential writes "%s" with the term its contexts have for it.', $written));
        }
    }
}
