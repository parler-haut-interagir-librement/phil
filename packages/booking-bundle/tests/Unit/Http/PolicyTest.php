<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Http;

use Phil\BookingBundle\Domain\ValueObject\AppointmentType;
use Phil\BookingBundle\Domain\ValueObject\CancellationPolicy;
use Phil\BookingBundle\Domain\ValueObject\PageType;
use Phil\BookingBundle\Tests\Fixture\Site;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;
use Twig\Extra\Intl\IntlExtension;
use Twig\Loader\FilesystemLoader;

/**
 * The notice of a policy as it is read before booking.
 */
#[CoversNothing]
final class PolicyTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function notices(): iterable
    {
        yield 'none' => [0, 'You can change your mind at no cost until the appointment starts.', 'Vous pouvez changer d’idée sans frais jusqu’au début du rendez-vous.'];
        yield 'one minute' => [1, 'You can change your mind at no cost up to 1 minute before the appointment.', 'Vous pouvez changer d’idée sans frais jusqu’à 1 minute avant le rendez-vous.'];
        yield 'minutes' => [90, 'You can change your mind at no cost up to 90 minutes before the appointment.', 'Vous pouvez changer d’idée sans frais jusqu’à 90 minutes avant le rendez-vous.'];
        yield 'one hour' => [60, 'You can change your mind at no cost up to 1 hour before the appointment.', 'Vous pouvez changer d’idée sans frais jusqu’à 1 heure avant le rendez-vous.'];
        yield 'hours' => [1440, 'You can change your mind at no cost up to 24 hours before the appointment.', 'Vous pouvez changer d’idée sans frais jusqu’à 24 heures avant le rendez-vous.'];
    }

    #[DataProvider('notices')]
    public function testTheNoticeIsInItsOwnUnit(int $minutes, string $english, string $french): void
    {
        $site = new Site();
        $twig = new Environment(new FilesystemLoader(\dirname(__DIR__, 3).'/templates'));
        $twig->addExtension(new TranslationExtension($site->translator));
        $twig->addExtension(new IntlExtension());

        $page = new PageType(new AppointmentType('visit', 'room', [30], new CancellationPolicy($minutes)));

        foreach (['en' => $english, 'fr' => $french] as $locale => $notice) {
            $site->translator->setLocale($locale);
            self::assertSame($notice, new Crawler($twig->render('_policy.html.twig', ['page' => $page]))->filter('li')->text());
        }
    }
}
