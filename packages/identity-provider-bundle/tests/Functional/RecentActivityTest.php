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
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The recent activity page, read from the application's own trail: a failed attempt, the sign-in with its device and
 * this session marked, a sensitive change, each in its group, the latest first; the account page links to it, and it
 * asks who you are first.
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
