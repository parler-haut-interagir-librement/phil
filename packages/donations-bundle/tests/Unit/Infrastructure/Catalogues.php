<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure;

use Phil\DonationsBundle\Infrastructure\Mailer\DonationMail;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;

/**
 * The translator of an application, with the catalogues of the bundle.
 */
final class Catalogues
{
    public static function translator(string $locale = 'en'): Translator
    {
        $translator = new Translator($locale);
        $translator->setFallbackLocales(['en']);
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', self::path($language), $language, DonationMail::DOMAIN);
        }

        return $translator;
    }

    public static function path(string $language): string
    {
        return \dirname(__DIR__, 3).'/translations/phil_donations.'.$language.'.php';
    }
}
