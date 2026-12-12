<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Domain\ValueObject;

use Phil\DddBundle\Domain\Exception\InvalidValue;

/**
 * Where the page of a product withdrawn for good sends its visitors: to the product that replaces it, to another page
 * of the site — a category —, or nowhere, its page answering `410 Gone`. Google's advice: send to a relevant
 * replacement when there is one, and tell that the page is gone otherwise.
 *
 * Kept as text: `product:<sku>`, `path:/<path>` or `gone`.
 */
final readonly class Successor
{
    private const string PRODUCT = 'product:';

    private const string PATH = 'path:';

    private const string GONE = 'gone';

    private function __construct(
        public ?string $product,
        public ?string $path,
    ) {
    }

    public static function product(string $sku): self
    {
        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D', $sku)) {
            throw InvalidValue::because(\sprintf('"%s" is not a SKU: up to 64 letters, digits, ".", "_" or "-", starting with a letter or digit.', $sku));
        }

        return new self($sku, null);
    }

    /**
     * A path of the site, as a link writes it: one `/` first, without a host, spaces, control characters or `\`.
     */
    public static function path(string $path): self
    {
        if (1 !== preg_match('#^/(?!/)[\x21-\x5B\x5D-\x7E]{0,254}$#D', $path)) {
            throw InvalidValue::because(\sprintf('"%s" is not a path of the site: one "/" first, then up to 254 visible ASCII characters without "\\".', $path));
        }

        return new self(null, $path);
    }

    public static function gone(): self
    {
        return new self(null, null);
    }

    /**
     * Reads a successor as `toString()` wrote it; `null` for anything else.
     */
    public static function fromString(string $successor): ?self
    {
        try {
            return match (true) {
                self::GONE === $successor => self::gone(),
                str_starts_with($successor, self::PRODUCT) => self::product(substr($successor, \strlen(self::PRODUCT))),
                str_starts_with($successor, self::PATH) => self::path(substr($successor, \strlen(self::PATH))),
                default => null,
            };
        } catch (InvalidValue) {
            return null;
        }
    }

    public function toString(): string
    {
        return match (true) {
            null !== $this->product => self::PRODUCT.$this->product,
            null !== $this->path => self::PATH.$this->path,
            default => self::GONE,
        };
    }

    public function isGone(): bool
    {
        return null === $this->product && null === $this->path;
    }
}
