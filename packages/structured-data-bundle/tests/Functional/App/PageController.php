<?php

declare(strict_types=1);

namespace Phil\StructuredDataBundle\Tests\Functional\App;

use Phil\IndexingConsent\Indexing;
use Phil\IndexingConsent\IndexingPolicy;
use Phil\StructuredData\Contract\NodeCollector;
use Phil\StructuredData\Node;
use Phil\StructuredData\Reference;
use Phil\StructuredData\Schema;
use Phil\StructuredDataBundle\Application\PageStructuredData;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

final readonly class PageController
{
    public function __construct(
        private Environment $twig,
        private NodeCollector $graph,
        private PageStructuredData $page,
    ) {
    }

    /**
     * The page of a tournament: the approved revision moved it to the 10th of April; a draft moves it to May.
     */
    public function revised(Request $request): Response
    {
        $this->page->describe($this->tournament(true), $this->nodes($request));

        return new Response($this->twig->render('event.html.twig'));
    }

    /**
     * A tournament announced in a draft only.
     */
    public function unannounced(Request $request): Response
    {
        $this->page->describe($this->tournament(false), $this->nodes($request));

        return new Response($this->twig->render('event.html.twig'));
    }

    /**
     * An editor previews the draft: the page shows it, and adds its nodes as any part of a page may.
     */
    public function preview(Request $request): Response
    {
        $this->page->preview();
        $this->graph->add(...$this->nodes($request)($this->tournament(true)->draft));

        return new Response($this->twig->render('event.html.twig'));
    }

    public function event(Request $request): Response
    {
        $request->attributes->set('script_nonce', 'bm9uY2U=');
        $this->graph->add(Schema::event('Tournoi de printemps', '2027-04-10T10:00:00-04:00', 'Salle Saint-Denis', $request->getUri().'#event'));

        return new Response($this->twig->render('event.html.twig'));
    }

    public function shared(Request $request): Response
    {
        $url = $request->getSchemeAndHttpHost().$request->getPathInfo();
        $this->graph->add(Schema::webPage($url, $url.'#webpage', 'La page'), Schema::article('Le titre du modèle', $url.'#article', image: 'https://example.com/image.png', description: 'Le résumé', mainEntityOfPage: new Reference($url.'#webpage')));

        return new Response($this->twig->render('shared.html.twig', ['title' => $request->query->get('title')]));
    }

    public function withdrawn(Request $request): Response
    {
        $request->attributes->set(IndexingPolicy::REQUEST_ATTRIBUTE, Indexing::NotIndexed);
        $this->graph->add(Schema::event('Tournoi privé', '2027-04-10T10:00:00-04:00', 'Salle Saint-Denis', $request->getUri().'#event'));

        return new Response($this->twig->render('event.html.twig'));
    }

    public function plain(): Response
    {
        return new Response($this->twig->render('plain.html.twig'));
    }

    private function tournament(bool $approved): Tournament
    {
        return new Tournament(
            $approved ? new TournamentRevision('2027-04-10T10:00:00-04:00', 'Salle Saint-Denis', true) : null,
            new TournamentRevision('2027-05-01T10:00:00-04:00', 'Salle Jarry', false),
        );
    }

    /**
     * @return callable(object): list<Node>
     */
    private function nodes(Request $request): callable
    {
        return static function (object $revision) use ($request): array {
            \assert($revision instanceof TournamentRevision);

            return [Schema::event('Tournoi de printemps', $revision->startDate, $revision->venue, $request->getSchemeAndHttpHost().$request->getPathInfo().'#event')];
        };
    }
}
