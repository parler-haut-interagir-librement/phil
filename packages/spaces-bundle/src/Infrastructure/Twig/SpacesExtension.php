<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Infrastructure\Twig;

use Phil\Spaces\SpaceRef;
use Phil\Spaces\Spaces;
use Phil\Spaces\SpaceView;
use Twig\Attribute\AsTwigFunction;

/**
 * `space_ref('group', id)`, the subject of `is_granted('forum.post', …)`, and `space_view('group', id)`, the active
 * modules, tabs and settings of the space. Built at the first call: a page without spaces opens no store.
 */
final readonly class SpacesExtension
{
    public function __construct(
        private Spaces $spaces,
    ) {
    }

    #[AsTwigFunction(name: 'space_ref')]
    public function ref(string $kind, string $id): SpaceRef
    {
        return new SpaceRef($kind, $id);
    }

    #[AsTwigFunction(name: 'space_view')]
    public function view(string $kind, string $id): SpaceView
    {
        return $this->spaces->view(new SpaceRef($kind, $id));
    }
}
