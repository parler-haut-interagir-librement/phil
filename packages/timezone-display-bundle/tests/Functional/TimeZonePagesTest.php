<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Functional;

use Override;
use Phil\TimezoneDisplayBundle\Application\VisitorTimeZone;
use Phil\TimezoneDisplayBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\TimezoneDisplayBundle\Infrastructure\DependencyInjection\TimezoneDisplayServices;
use Phil\TimezoneDisplayBundle\Infrastructure\Doctrine\DbalAccountTimeZoneStore;
use Phil\TimezoneDisplayBundle\Infrastructure\Doctrine\TimezoneDisplaySchemaListener;
use Phil\TimezoneDisplayBundle\Infrastructure\Http\OfferController;
use Phil\TimezoneDisplayBundle\Infrastructure\Security\TokenCurrentAccount;
use Phil\TimezoneDisplayBundle\Infrastructure\Twig\LocalTimeExtension;
use Phil\TimezoneDisplayBundle\Infrastructure\Twig\TimeZoneOfferExtension;
use Phil\TimezoneDisplayBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The bundle in an application: its table from the ORM's schema, its functions in a page, its translated form, and the
 * offer answered as a browser without JavaScript would post it, the browser's zone filled in by hand.
 */
#[CoversClass(LocalTimeExtension::class)]
#[CoversClass(TimeZoneOfferExtension::class)]
#[CoversClass(OfferController::class)]
#[CoversClass(VisitorTimeZone::class)]
#[CoversClass(DbalAccountTimeZoneStore::class)]
#[CoversClass(TimezoneDisplaySchemaListener::class)]
#[CoversClass(TimezoneDisplayServices::class)]
#[CoversClass(RequirementsPass::class)]
#[CoversClass(TokenCurrentAccount::class)]
final class TimeZonePagesTest extends WebTestCase
{
    private KernelBrowser $client;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->kernel()->resetDatabase();
    }

    public function testTheSchemaOfTheOrmHoldsTheTable(): void
    {
        self::assertTrue($this->kernel()->connection()->createSchemaManager()->tablesExist(['phil_timezone_display_accounts']));
    }

    public function testAVisitorSeesTheSitesTimeAndNoOffer(): void
    {
        $page = $this->client->request('GET', '/event');

        self::assertResponseIsSuccessful();
        self::assertSame('America/Toronto', $page->filter('#zone')->text());
        self::assertStringContainsString('Dec 11, 2026, 5:30', $page->filter('#posted time')->text());
        self::assertStringContainsString('EST in Toronto', $page->filter('#starts time')->text());
        self::assertCount(0, $page->filter('form'));
    }

    public function testAnAccountAcceptsTheOfferAndSeesTimesInItsZone(): void
    {
        $this->signIn();
        $page = $this->client->request('GET', '/event?day=2');
        $form = $page->selectButton('Yes, use it')->form();
        $form['time_zone'] = 'Europe/Paris';

        self::assertSame('/time-zone/offer', parse_url($form->getUri(), \PHP_URL_PATH));

        $this->client->submit($form);

        self::assertResponseRedirects('/event?day=2', 303);
        self::assertSame('Europe/Paris', $this->kernel()->connection()->fetchOne('SELECT time_zone FROM phil_timezone_display_accounts WHERE account = ?', ['ada']));

        $page = $this->client->followRedirect();

        self::assertSame('Europe/Paris', $page->filter('#zone')->text());
        self::assertCount(0, $page->filter('form'));
        self::assertStringContainsString('for you', $page->filter('#starts time')->text());
    }

    public function testAnAccountThatDeclinesIsNotAskedAgain(): void
    {
        $this->signIn();
        $this->client->submit($this->client->request('GET', '/event')->selectButton('No, thank you')->form());

        self::assertResponseRedirects('/event', 303);
        self::assertCount(0, $this->client->followRedirect()->filter('form'));
    }

    public function testAForgedAnswerIsRefused(): void
    {
        $this->signIn();
        $this->client->request('POST', '/time-zone/offer', ['answer' => 'accept', 'time_zone' => 'Europe/Paris', '_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->kernel()->connection()->fetchOne('SELECT time_zone FROM phil_timezone_display_accounts'));
    }

    /**
     * Signs `ada` in on every request that follows, by HTTP Basic.
     */
    private function signIn(): void
    {
        $this->client->setServerParameters(['PHP_AUTH_USER' => 'ada', 'PHP_AUTH_PW' => 'x']);
    }

    private function kernel(): TestKernel
    {
        $kernel = $this->client->getKernel();
        $this->assertInstanceOf(TestKernel::class, $kernel);

        return $kernel;
    }
}
