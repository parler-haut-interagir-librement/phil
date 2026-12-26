<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Application;

use Phil\MenuBuilderUi\Application\Event\MenuReset;
use Phil\MenuBuilderUi\Application\Event\MenuSaved;
use Phil\MenuBuilderUi\Domain\Exception\InvalidOutline;
use Phil\MenuBuilderUi\Domain\Exception\MenuConflict;
use Phil\MenuBuilderUi\Domain\Exception\MenuRefused;
use Phil\MenuBuilderUi\Domain\Repository\OutlineRepository;
use Phil\MenuBuilderUi\Domain\ValueObject\EntryProblem;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\OutlineEntry;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Opens the menus people edit, saves them whole, and puts them back to their default. It does not ask who edits: the
 * caller does.
 */
final readonly class MenuEditor
{
    /** @var array<string, StoredMenu> */
    private array $menus;

    /**
     * @param iterable<StoredMenu> $menus
     * @param list<string>         $locales the languages of the labels; the first one is required
     */
    public function __construct(
        iterable $menus,
        private OutlineRepository $outlines,
        private Destinations $destinations,
        private StartingOutline $starting,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        private array $locales = ['en'],
    ) {
        $byName = [];

        foreach ($menus as $menu) {
            $byName[$menu->name()] = $menu;
        }

        $this->menus = $byName;
    }

    /**
     * @return list<StoredMenu> in the order they were declared
     */
    public function menus(): array
    {
        return array_values($this->menus);
    }

    public function menu(string $name): ?StoredMenu
    {
        return $this->menus[$name] ?? null;
    }

    public function open(StoredMenu $menu): MenuDraft
    {
        $stored = $this->outlines->find($menu->name());
        $isUnreadable = false;

        try {
            $outline = $stored?->outline();
        } catch (InvalidOutline) {
            $outline = null;
            $isUnreadable = true;
        }

        return new MenuDraft(
            $menu,
            $outline instanceof MenuOutline ? MenuOutline::arranged($outline->entries, $menu->maxLevels) : $this->starting->of($menu),
            $stored?->revision() ?? 0,
            $outline instanceof MenuOutline,
            $isUnreadable,
        );
    }

    /**
     * What must be corrected before the outline is saved: a label missing in the first language, and a destination no
     * provider gives.
     *
     * @return list<EntryProblem>
     */
    public function problems(MenuOutline $outline): array
    {
        $required = $this->locales[0] ?? 'en';
        $destinations = $this->destinations->find($outline->destinations(), $required);
        $problems = [];

        foreach ($outline->entries as $entry) {
            if (!isset($entry->labels[$required])) {
                $problems[] = new EntryProblem($entry->key, 'label', 'problem.label');
            }

            if (null !== $entry->destination && !isset($destinations[$entry->destination])) {
                $problems[] = new EntryProblem($entry->key, 'destination', 'problem.destination');
            }
        }

        return $problems;
    }

    /**
     * Saves the whole menu over the revision it was opened at.
     *
     * @return int the new revision
     *
     * @throws InvalidOutline when it has more levels than the menu
     * @throws MenuRefused    when an entry must be corrected
     * @throws MenuConflict   when someone saved it in the meantime
     */
    public function save(StoredMenu $menu, MenuOutline $outline, int $revision): int
    {
        if ($outline->levels() > $menu->maxLevels) {
            throw InvalidOutline::because(\sprintf('The menu "%s" has up to %d levels.', $menu->name(), $menu->maxLevels), 'error.too_deep', ['%limit%' => (string) $menu->maxLevels]);
        }

        $problems = $this->problems($outline);

        if ([] !== $problems) {
            throw MenuRefused::on($menu->name(), $problems);
        }

        $saved = $this->outlines->write($menu->name(), $outline, $revision, $this->clock->now());
        $this->events?->dispatch(new MenuSaved($menu->name(), $saved, $outline));

        return $saved;
    }

    /**
     * Puts the menu back to its default. What was saved is lost.
     *
     * @return int the new revision
     *
     * @throws MenuConflict when someone saved it in the meantime
     */
    public function reset(StoredMenu $menu, int $revision): int
    {
        $saved = $this->outlines->write($menu->name(), null, $revision, $this->clock->now());
        $this->events?->dispatch(new MenuReset($menu->name(), $saved));

        return $saved;
    }

    /**
     * A new entry leading to a destination, named after it in each language; without one, the title of a group. A label
     * given is the one of the first language.
     */
    public function newEntry(?string $destination, string $label = ''): OutlineEntry
    {
        $labels = [];

        if (null !== $destination) {
            foreach ($this->locales as $locale) {
                $labels[$locale] = $this->destinations->find([$destination], $locale)[$destination]->title ?? '';
            }
        }

        if ('' !== $label) {
            $labels[$this->locales[0] ?? 'en'] = $label;
        }

        return OutlineEntry::of(OutlineEntry::newKey(), $labels, $destination);
    }
}
