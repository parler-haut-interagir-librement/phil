<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Application;

use Phil\PressKitBundle\Domain\PressRelease;

/**
 * The releases a kit shows, as schema.org `NewsArticle` items in one JSON-LD graph, for search engines that read the
 * structured data of a page. A release under embargo is never in it: only those of `ShownPressKit` are.
 *
 * The kit names both the author and the publisher, as an organization: it speaks for itself.
 */
final readonly class NewsArticles
{
    /**
     * Flags that keep the JSON safe inside `<script type="application/ld+json">`: `<`, `>`, `&` and quotes become
     * `\u` escapes, so a release that writes `</script>` cannot close the element.
     */
    private const int SCRIPT_SAFE = \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR;

    private function __construct()
    {
    }

    /**
     * The JSON-LD of the releases of the kit, or null when it shows none.
     *
     * @param string $page     the absolute address of the page of the kit; each release is its fragment `#release-<key>`
     * @param string $language the language of the page, such as `fr` or `en-CA`, for a kit that does not say its own
     */
    public static function json(ShownPressKit $shown, string $page, string $language): ?string
    {
        if ([] === $shown->releases) {
            return null;
        }

        $organization = ['@type' => 'Organization', 'name' => $shown->kit->name];

        return json_encode([
            '@context' => 'https://schema.org',
            '@graph' => array_map(
                static fn (PressRelease $release): array => self::article($release, $page, $shown->kit->language ?? $language, $organization),
                $shown->releases,
            ),
        ], self::SCRIPT_SAFE);
    }

    /**
     * @param array{'@type': string, name: string} $organization
     *
     * @return array<string, mixed>
     */
    private static function article(PressRelease $release, string $page, string $language, array $organization): array
    {
        $url = $page.'#release-'.$release->key;

        return array_filter([
            '@type' => 'NewsArticle',
            '@id' => $url,
            'url' => $url,
            'mainEntityOfPage' => $page,
            'headline' => $release->title,
            'datePublished' => $release->date->format(\DATE_ATOM),
            'dateline' => $release->dateline,
            'description' => $release->summary,
            'articleBody' => $release->body,
            'inLanguage' => $language,
            'author' => $organization,
            'publisher' => $organization,
        ], static fn (mixed $value): bool => null !== $value);
    }
}
