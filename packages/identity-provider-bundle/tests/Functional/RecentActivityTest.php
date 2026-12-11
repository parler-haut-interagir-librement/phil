<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Functional;

use Override;
use Phil\IdentityProviderBundle\Application\Activity\RecentActivity;
use Phil\IdentityProviderBundle\Infrastructure\Http\ActivityController;
use Phil\IdentityProviderBundle\Infrastructure\Routing\RouteLoader;
use Phil\IdentityProviderBundle\Tests\Functional\App\TestKernel;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\MemoryActivity;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The recent activity page, read from the application's own trail: a failed attempt, the sign-in with its device and
 * this session marked, a sensitive change, each in its group, the latest first; signing out closes the session, whose
 * device then comes from what its opening recorded; the account page links to it, and it asks who you are first, then
 * a recent proof.
 */
#[CoversClass(ActivityController::class)]
#[CoversClass(RecentActivity::class)]
#[CoversClass(RouteLoader::class)]
final class RecentActivityTest extends FunctionalTestCase
{
    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel(identity: ['audit' => 'test.activity', 'activity' => ['log' => 'test.activity']]);
    }

    public function testThePageShowsWhatTheAccountWentThrough(): void
    {
        $this->account();
        // The registration is written once the response is sent, as every answer to a registration is: after the
        // first request.
        $this->client->request('GET', '/login');
        $this->signIn(password: 'not the password');
        $this->signIn();

        $crawler = $this->client->request('GET', '/account');
        self::assertSame('/account/activity', $crawler->selectLink('Recent activity')->attr('href'));

        $crawler = $this->client->request('GET', '/account/activity');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        $items = $crawler->filter('ol > li');
        self::assertSame(['sign_in', 'sign_in', 'change'], $items->each(static fn (Crawler $item): string => (string) $item->attr('data-kind')));
        self::assertStringContainsString('Signed in', $items->eq(0)->text());
        self::assertStringContainsString('sign-in', $items->eq(0)->text());
        self::assertStringContainsString('— Browser', $items->eq(0)->text());
        self::assertStringContainsString('this session', $items->eq(0)->text());
        self::assertSame('true', $items->eq(0)->attr('aria-current'));
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', (string) $items->eq(0)->filter('time')->attr('datetime'));
        self::assertStringContainsString('Failed sign-in attempt', $items->eq(1)->text());
        self::assertNull($items->eq(1)->attr('aria-current'));
        self::assertStringContainsString('Account created', $items->eq(2)->text());
        self::assertStringContainsString('sensitive change', $items->eq(2)->text());
        self::assertSame('/account/sessions', $crawler->selectLink('Devices and sessions')->attr('href'));
    }

    public function testAClosedSessionKeepsTheDeviceItsOpeningRecorded(): void
    {
        $this->account();
        $this->client->setServerParameter('HTTP_USER_AGENT', 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0');
        $this->signIn();
        $this->client->request('GET', '/logout');
        $this->client->setServerParameter('HTTP_USER_AGENT', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36');
        $this->signIn();

        $items = $this->client->request('GET', '/account/activity')->filter('ol > li');

        self::assertStringContainsString('Signed out', $items->eq(2)->text());
        self::assertStringContainsString('— Firefox on Linux', $items->eq(2)->text());
        self::assertStringContainsString('— Firefox on Linux', $items->eq(4)->text());
        self::assertStringContainsString('— Chrome on Windows', $items->eq(1)->text());
    }

    public function testThePageAsksForARecentProof(): void
    {
        $this->account();
        $this->signIn();
        $this->service(MockClock::class, 'clock')->modify('+301 seconds');

        $this->client->request('GET', '/account/activity');

        self::assertResponseRedirects('/reauthenticate');
    }

    public function testAnAccountWithNothingToShowSaysSo(): void
    {
        $this->account();
        $this->service(MemoryActivity::class, 'test.activity')->reset();
        $this->signIn();
        $this->service(MemoryActivity::class, 'test.activity')->reset();

        $crawler = $this->client->request('GET', '/account/activity');

        self::assertCount(0, $crawler->filter('ol'));
        self::assertStringContainsString('Nothing happened on your account lately.', $this->content());
    }

    public function testThePageAsksWhoYouAre(): void
    {
        $this->client->request('GET', '/account/activity');

        self::assertResponseRedirects('/login');
    }
}
