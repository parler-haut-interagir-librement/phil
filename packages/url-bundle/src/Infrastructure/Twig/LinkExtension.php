<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Infrastructure\Twig;

use Phil\Url\Campaign;
use Phil\Url\Exception\UrlException;
use Phil\Url\Url;
use Phil\UrlBundle\Application\Link\Link;
use Phil\UrlBundle\Application\LocaleOrigins;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/**
 * Links in templates: a `Link` as a whole tag, a page's canonical address on the domain of its language, and the site's
 * own links tagged for a campaign.
 */
final readonly class LinkExtension
{
    public function __construct(
        private LocaleOrigins $origins = new LocaleOrigins([]),
        private bool $allowLocalhost = false,
    ) {
    }

    /**
     * `<a href="…">…</a>`, every attribute escaped; `target="_blank"` with `rel="noopener noreferrer"` for a new window.
     */
    #[AsTwigFunction(name: 'link_tag', isSafe: ['html'])]
    public function tag(?Link $link): string
    {
        if (!$link instanceof Link) {
            return '';
        }

        $attributes = array_filter([
            'href' => $link->href,
            'target' => $link->newWindow ? '_blank' : null,
            'rel' => $link->relation(),
            'title' => $link->title,
            'aria-label' => $link->ariaLabel,
        ], static fn (?string $value): bool => null !== $value);

        $html = '<a';

        foreach ($attributes as $name => $value) {
            $html .= ' '.$name.'="'.$this->escape($value).'"';
        }

        return $html.($link->download ? ' download' : '').'>'.$this->escape($link->text).'</a>';
    }

    /**
     * The canonical address of a page in a language, on that language's domain: `canonical_url('/en/sheets/42', 'en')`;
     * an empty text when the language has no domain declared in `phil_url.locale_origins`.
     */
    #[AsTwigFunction(name: 'canonical_url')]
    public function canonical(string $page, string $locale): string
    {
        return $this->origins->canonical($page, $locale)?->toString() ?? '';
    }

    /**
     * The site's own address tagged for a campaign: `url|campaign_url('newsletter', 'email', 'fall-2026')`; a text that
     * is no address as it is. A campaign without source, medium or name is an error of the template, and throws.
     */
    #[AsTwigFilter(name: 'campaign_url')]
    public function campaign(Url|string $url, string $source, string $medium, string $name, ?string $term = null, ?string $content = null): string
    {
        $campaign = new Campaign($source, $medium, $name, $term, $content);

        try {
            return ($url instanceof Url ? $url : Url::fromString($url, $this->allowLocalhost))->withCampaign($campaign)->toString();
        } catch (UrlException) {
            return $url instanceof Url ? $url->toString() : $url;
        }
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }
}
