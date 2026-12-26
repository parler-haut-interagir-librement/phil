<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Functional\App;

use Override;
use Phil\MenuBundle\Application\MenuBuilder;
use Phil\MenuBundle\Application\MenuContext;
use Phil\MenuBundle\Domain\Menu;
use Phil\MenuBundle\Domain\MenuItem;

final readonly class DefaultMainMenu implements MenuBuilder
{
    #[Override]
    public function name(): string
    {
        return 'main_default';
    }

    #[Override]
    public function build(MenuContext $context): Menu
    {
        return Menu::of($this->name(), [
            MenuItem::of('home', 'page.home')->withRoute('app_home'),
            MenuItem::of('games', 'page.games')->withRoute('app_page', ['slug' => 'games']),
        ], 'messages');
    }
}
