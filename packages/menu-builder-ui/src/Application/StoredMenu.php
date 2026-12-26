<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Application;

use Override;
use Phil\MenuBuilderUi\Domain\Exception\InvalidOutline;
use Phil\MenuBuilderUi\Domain\Repository\OutlineRepository;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBundle\Application\MenuBuilder;
use Phil\MenuBundle\Application\MenuContext;
use Phil\MenuBundle\Domain\Menu;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Throwable;

/**
 * A menu people edit: the application declares one service for each, and shows it as any menu of `phil/menu-bundle`.
 * Until it is saved, and after it is put back, it shows its default.
 */
#[AutoconfigureTag(self::TAG)]
final readonly class StoredMenu implements MenuBuilder
{
    public const string TAG = 'phil_menu_builder_ui.menu';

    /**
     * @param string                $name      the menu's, up to 100 letters, digits, `_`, `-` and `.`
     * @param string                $title     what the editor calls it
     * @param int                   $maxLevels 1 for a flat menu, up to 5
     * @param Menu|MenuBuilder|null $default   the menu shown while nothing is stored; a builder has another name
     */
    public function __construct(
        private string $name,
        public string $title,
        private OutlineRepository $outlines,
        private OutlineItems $items,
        public int $maxLevels = 2,
        private Menu|MenuBuilder|null $default = null,
        private ?LoggerInterface $logger = null,
    ) {
        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,99}$/D', $name)) {
            throw InvalidOutline::because('The name of an edited menu is up to 100 letters, digits, "_", "-" and ".".');
        }

        if ($maxLevels < 1 || $maxLevels > MenuOutline::MAX_LEVELS) {
            throw InvalidOutline::because(\sprintf('The menu "%s" has from 1 to %d levels.', $name, MenuOutline::MAX_LEVELS));
        }
    }

    #[Override]
    public function name(): string
    {
        return $this->name;
    }

    #[Override]
    public function build(MenuContext $context): Menu
    {
        try {
            $outline = $this->outlines->find($this->name)?->outline();
        } catch (InvalidOutline $invalidOutline) {
            // A menu is on every page: an unreadable row must not take the site down.
            $this->logger?->error('The stored outline of the menu "{menu}" is unreadable: its default is shown.', ['menu' => $this->name, 'exception' => $invalidOutline]);
            $outline = null;
        }

        if (!$outline instanceof MenuOutline) {
            return $this->default($context);
        }

        try {
            return Menu::of($this->name, $this->items->of($outline, $context->locale));
        } catch (Throwable $throwable) {
            // The destinations come from the application: a page without a title, or a database that does not answer.
            $this->logger?->error('The destinations of the menu "{menu}" failed: its default is shown.', ['menu' => $this->name, 'exception' => $throwable]);

            return $this->default($context);
        }
    }

    /**
     * The menu shown while nothing is stored.
     */
    public function default(MenuContext $context): Menu
    {
        $menu = $this->default instanceof MenuBuilder ? $this->default->build($context) : $this->default;

        return Menu::of($this->name, $menu->items ?? [], $menu?->translationDomain);
    }
}
