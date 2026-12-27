<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Application;

use Phil\LocaleBundle\Application\Contract\LocaleSource;
use Symfony\Component\HttpFoundation\Request;

/**
 * Asks the sources in the order of the configuration, and keeps the first that names a language the site serves.
 */
final readonly class LocaleResolver
{
    /** The source that may also say the region of the visitor, when their language came from another one. */
    public const string ACCEPT_LANGUAGE = 'accept_language';

    /** How many languages one source may ask for; the rest is ignored. */
    private const int MAX_TAGS = 16;

    /**
     * @param iterable<LocaleSource> $sources
     */
    public function __construct(
        private SiteLocales $locales,
        private iterable $sources,
    ) {
    }

    /**
     * @param bool $authenticated whether the firewall has run; without it, the sources that need it are skipped
     */
    public function resolve(Request $request, bool $authenticated = true): ResolvedLocale
    {
        $served = null;
        $origin = ResolvedLocale::DEFAULT;
        $tags = [];
        $vary = [];
        $awaits = false;
        $hasAsked = false;

        foreach ($this->sources as $source) {
            if (!$authenticated && $source->needsAuthentication()) {
                $awaits = true;

                continue;
            }

            $vary = [...$vary, ...$source->vary()];
            $asked = $this->asked($source, $request);
            $served = $this->locales->closest($asked);

            $hasAsked = $hasAsked || array_any($asked, static fn (string $tag): bool => LanguageRange::tryFromString($tag) instanceof LanguageRange);

            if ($served instanceof ServedLocale) {
                $origin = $source->name();
                $tags = $asked;

                break;
            }
        }

        $isUnserved = $hasAsked && !$served instanceof ServedLocale;
        $served ??= $this->locales->default;
        $formatting = $served->formats[0];

        if (1 < \count($served->formats)) {
            foreach ($this->sources as $source) {
                if (self::ACCEPT_LANGUAGE === $source->name()) {
                    $vary = [...$vary, ...$source->vary()];
                    $tags = [...$tags, ...$this->asked($source, $request)];
                }
            }

            $formatting = LocaleFormats::choose($served, $tags);
        }

        return new ResolvedLocale($served->locale, $formatting, $origin, array_values(array_unique($vary)), $awaits, $isUnserved);
    }

    /**
     * @return list<string>
     */
    private function asked(LocaleSource $source, Request $request): array
    {
        return \array_slice($source->requested($request), 0, self::MAX_TAGS);
    }
}
