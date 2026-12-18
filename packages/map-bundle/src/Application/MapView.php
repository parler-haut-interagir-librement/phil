<?php

declare(strict_types=1);

namespace Phil\MapBundle\Application;

use Symfony\UX\Map\Map;

/**
 * A map ready to render with `phil_map()`: Symfony UX Map's map, the label that names it to assistive technologies, the
 * title of its list and the list itself, which the page shows whether or not the map is drawn, and the words of the
 * search above the list, which only shows with JavaScript.
 */
final readonly class MapView
{
    public const string PLACES = 'places';

    public const string NEIGHBOURHOOD = 'neighbourhood';

    public const string PLAN = 'plan';

    /**
     * @param self::PLACES|self::NEIGHBOURHOOD|self::PLAN $kind
     * @param list<ListedPlace>                           $places
     * @param string                                      $searchLabel the label of the search; no search when empty
     * @param string                                      $shownLabel  how many places match, `%shown%` of `%total%`
     */
    public function __construct(
        public Map $map,
        public string $kind,
        public string $label,
        public string $listTitle,
        public array $places,
        public string $searchLabel = '',
        public string $shownLabel = '',
    ) {
    }
}
