<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Application;

use LogicException;
use Phil\HttpCacheTagsBundle\Domain\Exception\UndeclaredContextValue;
use SensitiveParameter;

/**
 * The fingerprint of the visitor's cache contexts, which the cache in front adds to its key: one cached page per
 * combination of contexts, instead of one per visitor that `Vary: Cookie` would make. Keyed by the kernel's secret, so
 * that a fingerprint is not computed from the values it hides.
 */
final readonly class ContextFingerprint
{
    /**
     * @param iterable<CacheContext> $contexts
     * @param positive-int           $maxVariants
     */
    public function __construct(
        private iterable $contexts,
        #[SensitiveParameter]
        private string $secret,
        private int $maxVariants,
    ) {
    }

    /**
     * @return ?non-empty-string null when every context has its default value
     *
     * @throws UndeclaredContextValue when a context gives a value it did not declare
     * @throws LogicException         when the contexts make more variants of a page than allowed
     */
    public function current(): ?string
    {
        $variants = 1;
        $values = [];

        foreach ($this->contexts as $context) {
            $declared = $context->values();
            $variants *= \count($declared);
            $value = $context->current();

            if (!\in_array($value, $declared, true)) {
                throw UndeclaredContextValue::of($context->name(), $value, $declared);
            }

            if ($value !== $declared[0]) {
                $values[$context->name()] = $value;
            }
        }

        if ($variants > $this->maxVariants) {
            throw new LogicException(\sprintf('The cache contexts make %d variants of a page, more than phil_http_cache_tags.context.max_variants, %d: each variant is cached apart.', $variants, $this->maxVariants));
        }

        if ([] === $values) {
            return null;
        }

        ksort($values);

        if ('' === $this->secret) {
            throw new LogicException('The context fingerprint is keyed by the kernel secret: set framework.secret.');
        }

        // A key of its own, so that a fingerprint never matches a digest the secret makes for another use.
        $key = hash_hkdf('sha256', $this->secret, 32, 'phil_http_cache_tags.context');

        return substr(hash_hmac('sha256', http_build_query($values), $key), 0, 32);
    }
}
