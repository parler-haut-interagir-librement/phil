<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Infrastructure\Twig;

use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\ItemRef;
use Twig\Attribute\AsTwigFunction;

/**
 * The lists an item is on, for its page, and those a member made public, for their profile:
 *
 * ```twig
 * {% for list in curated_lists_containing('game', game.id) %}
 *     <a href="{{ path('phil_curated_lists_show', {list: list.id}) }}">{{ list.definition.title }}</a>
 * {% endfor %}
 * ```
 */
final readonly class CuratedListsExtension
{
    public function __construct(
        private CuratedLists $lists,
    ) {
    }

    /**
     * The public lists that hold the item and, for a viewer, the private ones they curate: a page that names a viewer
     * is theirs alone, and out of shared caches.
     *
     * @return list<CuratedList>
     */
    #[AsTwigFunction('curated_lists_containing')]
    public function containing(string $type, string $item, ?string $viewer = null): array
    {
        return $this->lists->listsContaining($viewer, new ItemRef($type, $item));
    }

    /**
     * @return list<CuratedList>
     */
    #[AsTwigFunction('curated_lists_public_of')]
    public function publicOf(string $member): array
    {
        return $this->lists->publicListsOf($member);
    }
}
