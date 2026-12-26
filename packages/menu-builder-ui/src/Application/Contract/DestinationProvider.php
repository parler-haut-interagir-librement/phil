<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Application\Contract;

use Phil\MenuBuilderUi\Domain\ValueObject\Destination;

/**
 * The places of the application a menu may lead to: its pages, its sections, its accounts elsewhere. A service
 * implementing it is found by autoconfiguration, or by the tag `phil_menu_builder_ui.destinations`.
 *
 * What it gives is what an editor can publish: leave out the pages the public must not learn of.
 */
interface DestinationProvider
{
    public const string TAG = 'phil_menu_builder_ui.destinations';

    /**
     * The destinations whose title holds the search, all of them when it is empty, in the order to list them.
     *
     * @param string $locale the language of the titles
     * @param int    $limit  no use giving more
     *
     * @return iterable<Destination>
     */
    public function offer(string $search, string $locale, int $limit): iterable;

    /**
     * The destinations of these identifiers; one it does not know, or that is no longer published, is left out. Each
     * page that shows the menu calls it, once, with all the identifiers.
     *
     * @param list<string> $ids    those of the other providers too
     * @param string|null  $locale the language the menu is shown in
     *
     * @return iterable<Destination>
     */
    public function find(array $ids, ?string $locale): iterable;
}
