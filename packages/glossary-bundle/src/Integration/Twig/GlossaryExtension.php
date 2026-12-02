<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Integration\Twig;

use Override;
use Phil\GlossaryBundle\Application\Glossary;
use Phil\GlossaryBundle\Application\Schema\DefinedTermSet;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

/**
 * The glossaries in Twig. `glossary_link` links the terms of an HTML text; a text that is not marked safe is escaped
 * first. `glossary_term()` marks one term by its slug; `glossary_entries()` and `glossary_url()` feed a page of the
 * application's own; `glossary_page()` renders `@PhilGlossary/glossary.html.twig`, which the application overrides like
 * any bundle template; `glossary_json_ld()` describes the page for search engines.
 *
 * The locale is the request's, set by Symfony on each request, unless a call names one.
 */
final class GlossaryExtension implements LocaleAwareInterface
{
    public const string TEMPLATE = '@PhilGlossary/glossary.html.twig';

    public function __construct(private readonly Glossary $glossary, private string $locale)
    {
    }

    /**
     * @param list<string> $except the slugs of the terms not linked, as the term a page defines
     */
    #[AsTwigFilter(name: 'glossary_link', isSafe: ['html'], preEscape: 'html')]
    public function link(string $html, ?string $glossary = null, ?string $locale = null, array $except = []): string
    {
        return $this->glossary->link($html, $this->scope($glossary, $locale), $except);
    }

    #[AsTwigFunction(name: 'glossary_term', isSafe: ['html'])]
    public function term(string $slug, ?string $text = null, ?string $glossary = null, ?string $locale = null): string
    {
        return $this->glossary->mark($slug, $this->scope($glossary, $locale), $text) ?? htmlspecialchars($text ?? $slug, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5);
    }

    /**
     * @return list<GlossaryEntry>
     */
    #[AsTwigFunction(name: 'glossary_entries')]
    public function entries(?string $glossary = null, ?string $locale = null): array
    {
        return $this->glossary->entries($this->scope($glossary, $locale));
    }

    #[AsTwigFunction(name: 'glossary_url')]
    public function url(GlossaryEntry $entry, ?string $glossary = null, ?string $locale = null): ?string
    {
        return $this->glossary->url($entry, $this->scope($glossary, $locale));
    }

    /**
     * @param array<string, mixed> $context more variables for the template: `title`, the heading
     */
    #[AsTwigFunction(name: 'glossary_page', needsEnvironment: true, isSafe: ['html'])]
    public function page(Environment $twig, ?string $glossary = null, ?string $locale = null, array $context = []): string
    {
        $scope = $this->scope($glossary, $locale);

        return $twig->render(self::TEMPLATE, ['entries' => $this->glossary->entries($scope), 'glossary' => $scope->glossary, 'locale' => $scope->locale, ...$context]);
    }

    #[AsTwigFunction(name: 'glossary_json_ld', isSafe: ['html'])]
    public function jsonLd(string $name, ?string $url = null, ?string $glossary = null, ?string $locale = null): string
    {
        $scope = $this->scope($glossary, $locale);
        $entries = $this->glossary->entries($scope);
        $urls = [];

        foreach ($entries as $entry) {
            $urls[$entry->slug->value] = $this->glossary->url($entry, $scope);
        }

        return DefinedTermSet::jsonLd($entries, $name, $url, $scope->locale, $urls);
    }

    #[Override]
    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
    }

    #[Override]
    public function getLocale(): string
    {
        return $this->locale;
    }

    private function scope(?string $glossary, ?string $locale): GlossaryScope
    {
        return $this->glossary->scope($locale ?? $this->locale, $glossary);
    }
}
