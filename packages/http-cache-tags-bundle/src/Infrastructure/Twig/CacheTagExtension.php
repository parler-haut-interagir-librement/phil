<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Infrastructure\Twig;

use DateTimeInterface;
use Phil\HttpCacheTagsBundle\Application\ResponseTags;
use Twig\Attribute\AsTwigFunction;

/**
 * What a template says of the response it renders, writing nothing: `{{ cache_tag('page:' ~ page.id) }}`,
 * `{{ cache_max_age(60) }}`, `{{ cache_changes_at(page.unpublishAt) }}`, `{{ cache_vary('Accept-Language') }}`.
 */
final readonly class CacheTagExtension
{
    public function __construct(
        private ResponseTags $tags,
    ) {
    }

    #[AsTwigFunction(name: 'cache_tag')]
    public function tag(string ...$tags): string
    {
        $this->tags->add(...$tags);

        return '';
    }

    #[AsTwigFunction(name: 'cache_max_age')]
    public function maxAge(int $seconds): string
    {
        $this->tags->maxAge($seconds);

        return '';
    }

    #[AsTwigFunction(name: 'cache_changes_at')]
    public function changesAt(?DateTimeInterface $moment): string
    {
        $this->tags->changesAt($moment);

        return '';
    }

    #[AsTwigFunction(name: 'cache_vary')]
    public function vary(string ...$headers): string
    {
        $this->tags->varyBy(...$headers);

        return '';
    }
}
