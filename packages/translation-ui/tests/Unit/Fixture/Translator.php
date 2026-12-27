<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Fixture;

use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator as SymfonyTranslator;

/**
 * A translator with a few messages of a site, and the texts of the package.
 */
final class Translator
{
    public static function of(string $locale = 'fr'): SymfonyTranslator
    {
        $translator = new SymfonyTranslator($locale);
        $translator->setFallbackLocales(['en']);
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['hello' => 'Hello', 'name' => 'Hello %name%', 'blank' => ' ', 'only' => 'Only here'], 'en');
        $translator->addResource('array', ['hello' => 'Bonjour', 'name' => 'Bonjour %name%', 'blank' => ' ', 'french' => 'Orphelin'], 'fr');
        $translator->addResource('array', ['bad' => 'Mauvais'], 'fr', 'validators');
        $translator->addResource('array', ['bad' => 'Bad'], 'en', 'validators');

        foreach (['en', 'fr'] as $language) {
            $texts = require \dirname(__DIR__, 3).'/translations/phil_translation_ui.'.$language.'.php';
            \assert(\is_array($texts));
            $translator->addResource('array', $texts, $language, 'phil_translation_ui');
        }

        return $translator;
    }
}
