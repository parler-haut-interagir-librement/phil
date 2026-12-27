<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Functional\App;

use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentExpiry\Action\ExpiryActions;
use Phil\ContentExpiry\Freshness;
use Phil\ContentExpiry\Visibility;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * The page of an editor, with the four templates of the package.
 */
final readonly class PanelsController
{
    public function __construct(
        private Environment $twig,
        private Freshness $freshness,
        private Visibility $visibility,
        private ExpiryActions $actions,
    ) {
    }

    public function __invoke(string $kind, string $id, string $locale): Response
    {
        $publication = Publication::of(ContentReference::of($kind, $id), $locale);

        return new Response($this->twig->render('panels.html.twig', [
            'state' => $this->freshness->of($publication),
            'states' => $this->freshness->ofLanguages($publication->reference),
            'moments' => $this->visibility->preview($publication),
            'actions' => $this->actions->names(),
        ]));
    }
}
