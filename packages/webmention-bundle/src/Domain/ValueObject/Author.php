<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Domain\ValueObject;

use Phil\Url\Exception\UrlException;
use Phil\Url\Url;

/**
 * The author of a mention, as the h-card of its h-entry names them: a name of 100 characters at most, its spaces
 * collapsed, and the address of their page when it is a public one. Their photo is not kept: showing it from their
 * site would tell that site of every view.
 */
final readonly class Author
{
    public const int MAX_NAME = 100;

    private function __construct(
        public string $name,
        public ?Url $url,
    ) {
    }

    /**
     * An author, or null when neither a name nor a public address remains.
     */
    public static function of(string $name, ?string $url): ?self
    {
        $name = Text::line($name, self::MAX_NAME);
        $address = null === $url ? null : self::publicUrl($url);

        return '' === $name && !$address instanceof Url ? null : new self($name, $address);
    }

    private static function publicUrl(string $url): ?Url
    {
        try {
            return Url::fromString($url);
        } catch (UrlException) {
            return null;
        }
    }

    /**
     * @return array{name: string, url: ?string}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'url' => $this->url?->toString()];
    }
}
