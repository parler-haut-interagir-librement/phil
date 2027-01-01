<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Application;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The summaries of the checks of the bundle, in the language given: the default one of the site, never the one of a
 * request, since a probe would read a language at random. Without a translator, or a translation in that language, a
 * summary is in English.
 */
final readonly class Summaries
{
    private const string DOMAIN = 'phil_monitoring';

    public function __construct(
        private ?TranslatorInterface $translator = null,
        private string $locale = 'en',
    ) {
    }

    /**
     * @param array<string, string|int> $parameters
     */
    public function say(string $key, array $parameters = []): string
    {
        $translated = $this->translator?->trans($key, $parameters, self::DOMAIN, $this->locale) ?? $key;

        if ($key !== $translated) {
            return $translated;
        }

        /** @var array<string, string> $english */
        $english = require \dirname(__DIR__, 2).'/translations/'.self::DOMAIN.'.en.php';

        return strtr($english[$key], $parameters);
    }
}
