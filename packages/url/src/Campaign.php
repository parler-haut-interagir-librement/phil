<?php

declare(strict_types=1);

namespace Phil\Url;

use Phil\Url\Exception\InvalidUrl;

/**
 * A campaign, as a site tags the links it publishes about itself — in a newsletter, a post, a poster — so that its own
 * statistics count where a visit came from: the five `utm_*` parameters of Google Analytics, which Plausible, Matomo
 * and the others read too. The inverse of `TrackingParameters`, which takes them out of the links others share.
 *
 * Each value is trimmed and in lowercase, `Newsletter` and `newsletter` counting as one source; source, medium and name
 * are required, and none is longer than 100 characters.
 */
final readonly class Campaign
{
    public const int MAX_LENGTH = 100;

    public string $source;

    public string $medium;

    public string $name;

    public ?string $term;

    public ?string $content;

    /**
     * @param string      $source  who sends the visit: `newsletter`, `mastodon`, `poster`
     * @param string      $medium  how: `email`, `social`, `print`
     * @param string      $name    what for: `fall-2026`, `general-assembly`
     * @param string|null $term    a paid keyword
     * @param string|null $content which of several links of one message: `header`, `button`
     */
    public function __construct(string $source, string $medium, string $name, ?string $term = null, ?string $content = null)
    {
        $this->source = $this->value('utm_source', $source);
        $this->medium = $this->value('utm_medium', $medium);
        $this->name = $this->value('utm_campaign', $name);
        $this->term = null === $term || '' === trim($term) ? null : $this->value('utm_term', $term);
        $this->content = null === $content || '' === trim($content) ? null : $this->value('utm_content', $content);
    }

    /**
     * The parameters, in the order the tools list them, each value escaped for a query.
     *
     * @return array<string, string>
     */
    public function parameters(): array
    {
        return array_map(rawurlencode(...), array_filter([
            'utm_source' => $this->source,
            'utm_medium' => $this->medium,
            'utm_campaign' => $this->name,
            'utm_term' => $this->term,
            'utm_content' => $this->content,
        ], static fn (?string $value): bool => null !== $value));
    }

    private function value(string $parameter, string $value): string
    {
        $value = mb_strtolower(trim($value));

        if ('' === $value || mb_strlen($value) > self::MAX_LENGTH || 1 === preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw InvalidUrl::campaign($parameter, self::MAX_LENGTH);
        }

        return $value;
    }
}
