<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Fixture;

use Override;
use Phil\WikiBundle\Application\Contract\PageUrlsInterface;

final class FakePageUrls implements PageUrlsInterface
{
    #[Override]
    public function page(string $wiki, string $slug, ?string $anchor = null): string
    {
        return '/'.$wiki.'/'.$slug.(null === $anchor ? '' : '#'.$anchor);
    }

    #[Override]
    public function create(string $wiki, string $title): string
    {
        return '/'.$wiki.'/new?title='.rawurlencode($title).'&x="y"';
    }
}
