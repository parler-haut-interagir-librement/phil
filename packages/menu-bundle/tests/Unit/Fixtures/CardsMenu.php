<?php

declare(strict_types=1);

namespace Phil\MenuBundle\Tests\Unit\Fixtures;

use DateTimeImmutable;
use Override;
use Phil\MenuBundle\Application\MenuBuilder;
use Phil\MenuBundle\Application\MenuContext;
use Phil\MenuBundle\Domain\Menu;
use Phil\MenuBundle\Domain\MenuItem;

/**
 * Cards with one thing each: a date without a count, a place to go without a footer, no place to go.
 */
final class CardsMenu implements MenuBuilder
{
    #[Override]
    public function name(): string
    {
        return 'cards';
    }

    #[Override]
    public function build(MenuContext $context): Menu
    {
        return Menu::of('cards', [
            MenuItem::of('dated', 'Dated')->withRoute('home')->withUpdatedAt(new DateTimeImmutable('2026-12-24T10:00:00+00:00')),
            MenuItem::of('nothing-new', 'Nothing new')->withRoute('about')->withCount(null, 0),
            MenuItem::of('heading', 'Heading')->withDescription('Leads nowhere.'),
        ]);
    }
}
