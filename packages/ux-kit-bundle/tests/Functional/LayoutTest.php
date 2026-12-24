<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The page the templates of the bundles extend.
 */
#[CoversNothing]
final class LayoutTest extends KitTestCase
{
    private const string PAGE = "{% extends '@PhilUxKit/layout.html.twig' %}{% block title %}Votes{% endblock %}{% block content %}<h1>Votes</h1>{% endblock %}";

    public function testAPageFillsTheTitleAndTheContent(): void
    {
        $html = $this->render(self::PAGE);

        self::assertStringStartsWith('<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Votes</title>', $html);
        self::assertStringContainsString('<main id="main"><h1>Votes</h1></main></body></html>', $html);
    }

    public function testTheFirstLinkLeadsToTheContent(): void
    {
        self::assertMatchesRegularExpression('#<body><a href="\#main" data-slot="skip-link"[^>]*>[^<]+</a><main id="main">#', $this->render(self::PAGE));
    }

    public function testTheLanguageIsThatOfTheRequestAsHtmlWritesIt(): void
    {
        $requests = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requests);
        $request = Request::create('/');
        $request->setLocale('fr_CA');

        $requests->push($request);

        self::assertStringContainsString('<html lang="fr-CA">', $this->render(self::PAGE));
    }

    public function testTheStylesheetIsThatOfTheKitAndNoStyleIsWritten(): void
    {
        $html = $this->render(self::PAGE);

        self::assertStringContainsString('<link rel="stylesheet" href="/phil-ux/phil-ux.css"></head>', $html);
        self::assertStringNotContainsString('<style', $html);
        self::assertStringNotContainsString('style=', $html);
    }

    public function testThePageAddsToTheHeadAndReplacesTheStylesheet(): void
    {
        $html = $this->render("{% extends '@PhilUxKit/layout.html.twig' %}{% block head %}<meta name=\"robots\" content=\"noindex\">{% endblock %}{% block stylesheets %}<link rel=\"stylesheet\" href=\"/own.css\">{% endblock %}{% block javascripts %}<script src=\"/own.js\"></script>{% endblock %}");

        self::assertStringContainsString('<title></title><meta name="robots" content="noindex"><link rel="stylesheet" href="/own.css"><script src="/own.js"></script></head>', $html);
    }

    public function testAPageMayReplaceTheWholeBody(): void
    {
        self::assertStringContainsString('</head><body><p>Alone</p></body></html>', str_replace("\n", '', $this->render("{% extends '@PhilUxKit/layout.html.twig' %}{% block body %}<p>Alone</p>{% endblock %}")));
    }

    public function testThePageRendersWithoutTheAssetsAndTwigComponent(): void
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 2).'/templates', 'PhilUxKit');

        $html = new Environment($loader, ['strict_variables' => true])->createTemplate(self::PAGE)->render();

        self::assertStringContainsString('<html lang="en">', $html);
        self::assertStringContainsString('<h1>Votes</h1>', $html);
        self::assertStringNotContainsString('<link', $html);
        self::assertStringNotContainsString('<a ', $html);
    }
}
