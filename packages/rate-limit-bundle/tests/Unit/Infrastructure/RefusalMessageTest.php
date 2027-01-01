<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Tests\Unit\Infrastructure;

use Phil\RateLimitBundle\Infrastructure\Form\RateLimitTypeExtension;
use Phil\RateLimitBundle\Infrastructure\Http\TooManyRequestsResponder;
use Phil\RateLimitBundle\Infrastructure\RefusalMessage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

#[CoversClass(RefusalMessage::class)]
final class RefusalMessageTest extends TestCase
{
    private const array ENGLISH = [
        TooManyRequestsResponder::DETAIL => 'Too many requests. Try again in ',
        TooManyRequestsResponder::UNAVAILABLE_DETAIL => 'The service is unavailable for now. Try again in ',
        RateLimitTypeExtension::MESSAGE => 'Too many submissions of this form. Try again in ',
        RateLimitTypeExtension::UNAVAILABLE_MESSAGE => 'This form cannot be received for now. Try again in ',
    ];

    private const array FRENCH = [
        TooManyRequestsResponder::DETAIL => 'Trop de requêtes. Réessayez dans ',
        TooManyRequestsResponder::UNAVAILABLE_DETAIL => 'Le service est indisponible pour le moment. Réessayez dans ',
        RateLimitTypeExtension::MESSAGE => 'Ce formulaire a été envoyé trop souvent. Réessayez dans ',
        RateLimitTypeExtension::UNAVAILABLE_MESSAGE => 'Ce formulaire ne peut pas être reçu pour le moment. Réessayez dans ',
    ];

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function delays(): iterable
    {
        foreach (['en' => ['0 seconds.', '1 second.', '2 seconds.', '60 seconds.'], 'fr' => ['0 seconde.', '1 seconde.', '2 secondes.', '60 secondes.'], 'fr_CA' => ['0 seconde.', '1 seconde.', '2 secondes.', '60 secondes.']] as $locale => $delays) {
            foreach ([0, 1, 2, 60] as $position => $seconds) {
                yield $locale.', '.$seconds => [$locale, $seconds, $delays[$position]];
            }
        }
    }

    #[DataProvider('delays')]
    public function testTheDelayAgreesWithItsNumberInEveryMessage(string $locale, int $seconds, string $delay): void
    {
        foreach ('en' === $locale ? self::ENGLISH : self::FRENCH as $message => $start) {
            self::assertSame($start.$delay, RefusalMessage::of($this->translator($locale), $message, $seconds));
        }
    }

    public function testTheDelayAgreesWithItsNumberWithoutATranslator(): void
    {
        foreach (self::ENGLISH as $message => $start) {
            self::assertSame($start.'0 seconds.', RefusalMessage::of(null, $message, 0));
            self::assertSame($start.'1 second.', RefusalMessage::of(null, $message, 1));
            self::assertSame($start.'2 seconds.', RefusalMessage::of(null, $message, 2));
        }
    }

    public function testATranslationOfTheApplicationInOneFormIsKept(): void
    {
        $translator = $this->translator('fr');
        $translator->addResource('array', [TooManyRequestsResponder::DETAIL => 'Attendez %seconds% s.'], 'fr', 'phil_rate_limit');

        self::assertSame('Attendez 1 s.', RefusalMessage::of($translator, TooManyRequestsResponder::DETAIL, 1));
        self::assertSame('Attendez 60 s.', RefusalMessage::of($translator, TooManyRequestsResponder::DETAIL, 60));
    }

    private function translator(string $locale): Translator
    {
        $translator = new Translator($locale);
        $translator->addLoader('array', new ArrayLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('array', require \dirname(__DIR__, 3).'/translations/phil_rate_limit.'.$language.'.php', $language, 'phil_rate_limit');
        }

        return $translator;
    }
}
