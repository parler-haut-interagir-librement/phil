<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Fixture;

use Phil\TranslationBundle\Infrastructure\Http\SameOriginGuard;
use Phil\TranslationUi\Application\MessageDocuments;
use Phil\TranslationUi\Application\PluralPreview;
use Phil\TranslationUi\Application\PublicationReport;
use Phil\TranslationUi\Application\ReviewQueue;
use Phil\TranslationUi\Application\SegmentEditor;
use Phil\TranslationUi\Application\SiteDocuments;
use Phil\TranslationUi\Application\SiteLanguages;
use Phil\TranslationUi\Infrastructure\Http\DocumentPreview;
use Phil\TranslationUi\Infrastructure\Http\OverviewController;
use Phil\TranslationUi\Infrastructure\Http\Pages;
use Phil\TranslationUi\Infrastructure\Http\QueueController;
use Phil\TranslationUi\Infrastructure\Http\SegmentController;
use Phil\TranslationUi\Infrastructure\Http\SessionPageMode;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Csrf\SameOriginCsrfTokenManager;

/**
 * The controllers on the services of a test, for a site in French, Canadian French and German.
 */
final class Screens
{
    public const string TOKEN = 'a-token-of-24-characters';

    public World $world;

    public Files $files;

    public Drawn $drawn;

    public Listener $listener;

    private readonly RequestStack $requests;

    /**
     * @param list<string> $languages
     */
    public function __construct(
        private readonly array $languages = ['fr', 'fr-CA', 'de'],
    ) {
        $this->world = new World();
        $this->files = new Files();
        $this->drawn = new Drawn();
        $this->listener = new Listener();
        $this->requests = new RequestStack();
        $this->world->site = new SiteDocuments([$this->world->documents, $this->messages()], $this->world->policy);
    }

    /**
     * @param array<string, mixed> $query
     */
    public function get(array $query = [], string $locale = 'en'): Request
    {
        $request = new Request($query);
        $request->setLocale($locale);

        $session = new Session(new MockArraySessionStorage());
        $request->setSession($session);
        $request->cookies->set($session->getName(), 'a');

        return $request;
    }

    /**
     * A form sent from the site.
     *
     * @param array<string, mixed> $fields
     */
    public function post(array $fields, string $site = 'same-origin'): Request
    {
        $request = $this->get();
        $request->setMethod('POST');
        $request->request->replace([SameOriginGuard::FIELD => self::TOKEN, ...$fields]);
        $request->headers->set('Sec-Fetch-Site', $site);

        $this->requests->push($request);

        return $request;
    }

    public function overview(bool $hasMode = true): OverviewController
    {
        return new OverviewController($this->pages(), $this->world->reader, new PublicationReport($this->world->site, $this->world->reader), $hasMode ? new SessionPageMode($this->requests) : null);
    }

    public function queue(): QueueController
    {
        return new QueueController($this->pages(), new ReviewQueue($this->world->site, $this->world->reader));
    }

    public function segment(): SegmentController
    {
        return new SegmentController(
            $this->pages(),
            $this->world->reader,
            new SegmentEditor($this->world->translations, $this->world->reader, $this->world->policy, $this->listener),
            $this->world->translations,
            $this->messages(),
            new PluralPreview(),
            new DocumentPreview($this->world->segmenter),
            Translator::of('en'),
        );
    }

    private function messages(): MessageDocuments
    {
        return new MessageDocuments($this->files, $this->world->segmenter, 'en', ['messages']);
    }

    private function pages(): Pages
    {
        return new Pages($this->world->site, new SiteLanguages($this->languages), $this->world->policy, new SameOriginGuard(new SameOriginCsrfTokenManager($this->requests, null, null, [SameOriginGuard::TOKEN_ID])), $this->drawn, Router::urls(), 'layout.html.twig');
    }
}
