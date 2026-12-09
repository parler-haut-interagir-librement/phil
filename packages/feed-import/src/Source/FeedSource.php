<?php

declare(strict_types=1);

namespace Phil\FeedImport\Source;

use Phil\FeedImport\Exception\InvalidSource;
use Phil\Url\Exception\UrlException;
use Phil\Url\ShownAddress;
use Phil\Url\Url;

/**
 * A feed an application follows: its identifier, under which its state is kept, and its address — a public `http` or
 * `https` address, as `phil/url` reads it. `feed://` and `feed:https://`, which some sites still link, are read as
 * the web address they wrap.
 */
final readonly class FeedSource
{
    private function __construct(
        public string $id,
        public Url $url,
    ) {
    }

    /**
     * @throws InvalidSource when the identifier is empty, longer than 255 bytes or holds a control character, or the
     *                       address is not a public web address
     */
    public static function of(string $id, Url|string $url): self
    {
        if ('' === $id || \strlen($id) > 255 || 1 === preg_match('/[\x00-\x1F\x7F]/', $id)) {
            throw InvalidSource::identifier($id);
        }

        if (\is_string($url)) {
            $text = trim($url);

            $lower = strtolower($text);

            if (str_starts_with($lower, 'feed:http://') || str_starts_with($lower, 'feed:https://')) {
                $text = substr($text, 5);
            } elseif (str_starts_with($lower, 'feed://')) {
                $text = 'https://'.substr($text, 7);
            }

            try {
                $url = Url::fromString($text);
            } catch (UrlException $urlException) {
                throw InvalidSource::address(ShownAddress::of($text), $urlException);
            }
        }

        return new self($id, $url);
    }
}
