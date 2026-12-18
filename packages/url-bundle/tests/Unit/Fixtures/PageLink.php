<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Tests\Unit\Fixtures;

use Override;
use Phil\UrlBundle\Application\Link\LinkKind;

/**
 * A kind of the application: a page of its content, chosen by its number.
 */
final readonly class PageLink implements LinkKind
{
    public function __construct(
        private string $name = 'page',
    ) {
    }

    #[Override]
    public function name(): string
    {
        return $this->name;
    }

    #[Override]
    public function label(): string
    {
        return 'Page';
    }

    #[Override]
    public function href(string $value): ?string
    {
        return 1 === preg_match('/^[0-9]+$/D', $value) ? '/pages/'.$value : null;
    }

    #[Override]
    public function text(string $value): string
    {
        return 'Page '.$value;
    }
}
