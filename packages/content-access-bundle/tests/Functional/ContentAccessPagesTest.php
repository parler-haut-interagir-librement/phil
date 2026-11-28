<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Functional;

use Override;
use Phil\ContentAccessBundle\Application\ContentAccess;
use Phil\ContentAccessBundle\Application\RequestEntitlements;
use Phil\ContentAccessBundle\Infrastructure\DependencyInjection\ContentAccessServices;
use Phil\ContentAccessBundle\Infrastructure\Http\DecisionResponses;
use Phil\ContentAccessBundle\Infrastructure\Security\ContentAccessVoter;
use Phil\ContentAccessBundle\Infrastructure\Security\TokenViewers;
use Phil\ContentAccessBundle\Infrastructure\Twig\ContentAccessExtension;
use Phil\ContentAccessBundle\Integration\CommerceSubscription\SubscriptionEntitlements;
use Phil\ContentAccessBundle\Integration\CommerceSubscription\SubscriptionEntitlementsPass;
use Phil\ContentAccessBundle\PhilContentAccessBundle;
use Phil\ContentAccessBundle\Tests\Functional\App\GoldMembers;
use Phil\ContentAccessBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The bundle in an application: the viewer signed in, the grants of an autoconfigured source read once per request, the
 * facts of an autoconfigured provider, the voter, the Twig functions, the 404 of a hidden content and the cache headers.
 */
#[CoversClass(PhilContentAccessBundle::class)]
#[CoversClass(ContentAccessServices::class)]
#[CoversClass(ContentAccess::class)]
#[CoversClass(RequestEntitlements::class)]
#[CoversClass(TokenViewers::class)]
#[CoversClass(ContentAccessVoter::class)]
#[CoversClass(ContentAccessExtension::class)]
#[CoversClass(DecisionResponses::class)]
#[CoversClass(SubscriptionEntitlementsPass::class)]
final class ContentAccessPagesTest extends WebTestCase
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
    }

    public function testAPublicArticleIsReadByEveryoneAndCachedForEveryone(): void
    {
        $this->client->request('GET', '/articles/free');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('article[data-access="full"]');
        self::assertSelectorTextContains('article', 'Paid part');
        self::assertResponseHeaderSame('Cache-Control', 'public, s-maxage=3600');
        self::assertStringContainsString('{"isAccessibleForFree":true}', (string) $this->client->getResponse()->getContent());
    }

    public function testAHolderOfTheFeatureReadsTheWholeArticle(): void
    {
        $this->client->loginUser(new InMemoryUser('ada', 'x', ['ROLE_USER']));
        $this->client->request('GET', '/articles/gold');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('article[data-access="full"]');
        self::assertSelectorTextContains('article', 'Paid part');
        self::assertSelectorNotExists('aside');
        $this->assertNeverStored();
    }

    public function testAnotherMemberGetsThePreviewAndTheReservedPartIsNeverSent(): void
    {
        $this->client->loginUser(new InMemoryUser('bob', 'x', ['ROLE_USER']));
        $this->client->request('GET', '/articles/gold');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('article[data-access="preview"]');
        self::assertSelectorTextContains('aside', 'rule-failed');
        self::assertStringNotContainsString('Paid part', (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('"cssSelector":".reserved"', (string) $this->client->getResponse()->getContent());
    }

    public function testTheGrantsAreReadOncePerRequest(): void
    {
        $this->client->disableReboot();
        $this->client->loginUser(new InMemoryUser('ada', 'x', ['ROLE_USER']));
        $this->client->request('GET', '/articles/gold/download');
        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->goldMembers()->reads);

        $this->client->request('GET', '/articles/gold/download');
        self::assertSame(2, $this->goldMembers()->reads);
    }

    public function testTheVoterLetsTheReaderOfTheWholeContentDownload(): void
    {
        $this->client->loginUser(new InMemoryUser('bob', 'x', ['ROLE_USER']));
        $this->client->request('GET', '/articles/gold/download');

        self::assertResponseStatusCodeSame(403);
    }

    public function testTheProvidersFactsOpenTheLesson(): void
    {
        $this->client->loginUser(new InMemoryUser('ada', 'x', ['ROLE_USER']));
        $this->client->request('GET', '/articles/lesson');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('article[data-access="full"]');
    }

    public function testAHiddenContentIsAnsweredAsAMissingOne(): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient(['debug' => false]);
        $this->client->request('GET', '/articles/lesson');

        $hidden = $this->client->getResponse();
        $this->client->request('GET', '/articles/nothing');
        $missing = $this->client->getResponse();

        self::assertSame(404, $hidden->getStatusCode());
        self::assertSame($missing->getStatusCode(), $hidden->getStatusCode());
        self::assertSame($missing->getContent(), $hidden->getContent());

        $this->client->loginUser(new InMemoryUser('bob', 'x', ['ROLE_USER']));
        $this->client->request('GET', '/articles/lesson/download');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnAnonymousVisitorIsLockedOutOfAnArticleForMembers(): void
    {
        $this->client->request('GET', '/articles/early');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('article[data-access="locked"]');
        self::assertSelectorTextContains('aside', 'anonymous');
        $this->assertNeverStored();
    }

    public function testTheSubscriptionsAreNoSourceWithoutTheirBundle(): void
    {
        self::bootKernel();

        self::assertFalse(self::getContainer()->has(SubscriptionEntitlements::class));
    }

    private function assertNeverStored(): void
    {
        $headers = $this->client->getResponse()->headers;

        self::assertTrue($headers->hasCacheControlDirective('private'));
        self::assertTrue($headers->hasCacheControlDirective('no-store'));
        self::assertFalse($headers->hasCacheControlDirective('public'));
        self::assertFalse($headers->hasCacheControlDirective('s-maxage'));
    }

    private function goldMembers(): GoldMembers
    {
        $source = $this->client->getContainer()->get(GoldMembers::class);
        self::assertInstanceOf(GoldMembers::class, $source);

        return $source;
    }
}
