<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Unit\Fixture;

use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;

/**
 * The catalogs of the bundle, without a kernel.
 */
final class Words
{
    public static function translator(string $locale = 'en'): Translator
    {
        $translator = new Translator($locale);
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', \dirname(__DIR__, 3).'/translations/phil_live_preview.'.$language.'.php', $language, 'phil_live_preview');
        }

        return $translator;
    }

    /**
     * @return array<string, string>
     */
    public static function of(string $locale): array
    {
        /** @var array<string, string> $words */
        $words = require \dirname(__DIR__, 3).'/translations/phil_live_preview.'.$locale.'.php';

        return $words;
    }
}
