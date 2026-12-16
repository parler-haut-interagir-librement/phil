<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Unit\Twig;

use DateTimeZone;
use Phil\TimezoneDisplayBundle\Infrastructure\Twig\TimeZoneOfferExtension;
use Phil\TimezoneDisplayBundle\Tests\Unit\Fixture\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\RequestStack;

#[CoversClass(TimeZoneOfferExtension::class)]
final class TimeZoneOfferExtensionTest extends TestCase
{
    private const string TARGET = 'data-phil--timezone-display--browser-time-zone-target';

    public function testTheFormWaitsHiddenForTheBrowserToFillInItsZone(): void
    {
        $site = new Site();
        $form = new Crawler($site->offers->offer($site->twig))->filter('form');

        self::assertSame('post', $form->attr('method'));
        self::assertSame('/time-zone/offer', $form->attr('action'));
        self::assertNotNull($form->attr('hidden'));
        self::assertSame(TimeZoneOfferExtension::CONTROLLER, $form->attr('data-controller'));
        self::assertSame('', $form->filter('['.self::TARGET.'="name"]')->text());
        self::assertSame('time_zone', $form->filter('['.self::TARGET.'="field"]')->attr('name'));
        self::assertSame('', $form->filter('['.self::TARGET.'="field"]')->attr('value') ?? '');
        self::assertSame('/events/7?day=2', $form->filter('input[name="_target"]')->attr('value'));
        self::assertTrue($site->guard->isTrusted((string) $form->filter('input[name="_token"]')->attr('value')));
        self::assertSame(['accept', 'decline'], $form->filter('button[name="answer"]')->each(static fn (Crawler $button): ?string => $button->attr('value')));
        self::assertStringContainsString('Your browser’s time zone:', $form->text());
        self::assertSame(['Yes, use it', 'No, thank you'], $form->filter('button')->each(static fn (Crawler $button): string => $button->text()));
    }

    public function testTheFormSpeaksTheRequestsLanguage(): void
    {
        $site = new Site('fr');

        self::assertStringContainsString('Afficher les heures du site dans ce fuseau pour votre compte ?', $site->offers->offer($site->twig));
    }

    public function testAnAddressThatWouldLeaveTheSiteComesBackHome(): void
    {
        $site = new Site(uri: 'http://example.com//elsewhere.example/path');

        self::assertSame('/', new Crawler($site->offers->offer($site->twig))->filter('input[name="_target"]')->attr('value'));
    }

    public function testNothingIsOfferedToAnAccountWithAZoneOrThatDeclinedOrToAVisitor(): void
    {
        $site = new Site();
        $site->store->save('ada', new DateTimeZone('Europe/Paris'));
        $site->store->decline('bob');

        self::assertSame('', $site->offers->offer($site->twig));

        $site->current->account = 'bob';

        self::assertSame('', $site->offers->offer($site->twig));

        $site->current->account = null;

        self::assertSame('', $site->offers->offer($site->twig));
    }

    public function testWithoutARequestTheFormComesBackHome(): void
    {
        $site = new Site();
        $offers = new TimeZoneOfferExtension($site->zones, $site->guard, $site->urls, new RequestStack());

        self::assertSame('/', new Crawler($offers->offer($site->twig))->filter('input[name="_target"]')->attr('value'));
    }
}
