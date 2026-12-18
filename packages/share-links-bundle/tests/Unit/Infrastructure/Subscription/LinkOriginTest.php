<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Infrastructure\Subscription;

use Override;
use Phil\ShareLinksBundle\Application\Subscription\Subscription;
use Phil\ShareLinksBundle\Infrastructure\Subscription\LinkOrigin;
use Phil\ShareLinksBundle\Infrastructure\Subscription\SubscriptionMailer;
use Phil\ShareLinksBundle\PhilShareLinksBundle;
use Phil\ShareLinksBundle\Tests\Unit\Fixture\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RequestContext;

/**
 * The emails of a subscription asked for by a request that names another host — `attacker.example` —: their links on
 * `subscriptions.public_origin` whatever the `Host` header said, and the boot refused in the `prod` environment when
 * neither it nor `framework.trusted_hosts` is set.
 */
#[CoversClass(LinkOrigin::class)]
#[CoversClass(SubscriptionMailer::class)]
#[CoversClass(PhilShareLinksBundle::class)]
final class LinkOriginTest extends TestCase
{
    private const string TOKEN = 'abcdefghijklmnopqrstuvwxyz0123456789ABCDEFG';

    #[Override]
    protected function tearDown(): void
    {
        Request::setTrustedHosts([]);
    }

    public function testTheTokenAndTheSharedPageGoToTheOriginWhateverTheRequestNamed(): void
    {
        $web = new Web(new LinkOrigin('https://Docs.example'));
        $web->urls->setContext(new RequestContext()->fromRequest(Request::create('http://attacker.example:8080/s/press-kit', 'POST')));

        $issued = $web->links->create('l-1', 'Beta testers', Web::handbook(), 'owner', $web->clock->now());

        $web->subscriptions->subscribe($issued->link, $issued->token, 'reader@example.com', 'en');
        $token = $web->mailer->lastToken();
        self::assertStringContainsString('https://docs.example/s/subscription/'.$token."\n", (string) $web->mailer->sent[0]->getTextBody());

        $subscription = $web->subscriptions->find($token);
        self::assertInstanceOf(Subscription::class, $subscription);
        $web->subscriptions->confirm($subscription);
        $web->mailer->forget();
        $web->subscriptions->changed(Web::handbook(), 'Chapter 2 rewritten.');

        $text = (string) $web->mailer->sent[0]->getTextBody();
        self::assertStringContainsString('https://docs.example/s/'.$issued->token."\n", $text);
        self::assertStringContainsString('https://docs.example/s/subscription/'.$web->mailer->lastToken().'/stop', $text);
        self::assertStringNotContainsString('attacker.example', $text);
    }

    public function testThePortAndTheBasePathAreKept(): void
    {
        $web = new Web();
        $web->urls->setContext(new RequestContext('/app', host: 'attacker.example'));

        self::assertSame('https://docs.example:8443/app/s/subscription/'.self::TOKEN, new LinkOrigin('https://docs.example:8443')->link($web->urls, 'phil_share_links_subscription_confirm', ['token' => self::TOKEN]));
        self::assertSame('http://docs.example/app/s/subscription/'.self::TOKEN, new LinkOrigin('http://docs.example/')->link($web->urls, 'phil_share_links_subscription_confirm', ['token' => self::TOKEN]));
    }

    public function testWithoutOriginTheLinkIsTheRoutersOwn(): void
    {
        self::assertNull(new LinkOrigin()->origin);
        self::assertNull(new LinkOrigin('')->origin);
        self::assertSame('https://docs.example/s/subscription/'.self::TOKEN, new LinkOrigin()->link(new Web()->urls, 'phil_share_links_subscription_confirm', ['token' => self::TOKEN]));
    }

    public function testLocalhostIsAcceptedOnlyInDebugMode(): void
    {
        self::assertSame('http://localhost:8000', new LinkOrigin('http://localhost:8000', true)->origin);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('"phil_share_links.subscriptions.public_origin" is the canonical address of the site, such as https://example.com: ');

        new LinkOrigin('http://localhost:8000');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notOrigins(): iterable
    {
        yield 'a path' => ['https://example.com/app'];
        yield 'a query' => ['https://example.com/?a=b'];
        yield 'a fragment' => ['https://example.com/#top'];
    }

    #[DataProvider('notOrigins')]
    public function testAnAddressThatIsNoOriginIsRefused(string $origin): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('"phil_share_links.subscriptions.public_origin" is an origin — a scheme, a host and a port — without path, query or fragment, such as https://example.com.');

        new LinkOrigin($origin);
    }

    public function testTheBootIsRefusedInProdWithoutOriginNorTrustedHosts(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('The links of the subscriptions would take the host of the request: set "phil_share_links.subscriptions.public_origin" to the canonical address of the site, or list the hosts it answers in framework.trusted_hosts.');

        $this->boot(null, 'prod');
    }

    public function testTheBootIsRefusedOnAnOriginThatIsNone(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->boot('https://example.com/app', 'dev');
    }

    public function testTheBootGoesOnWithAnOriginTrustedHostsOrOutsideProd(): void
    {
        $this->expectNotToPerformAssertions();

        $this->boot('https://example.com', 'prod');
        $this->boot('', 'dev');
        $this->boot('http://localhost', 'dev', true);

        Request::setTrustedHosts(['^example\.com$']);
        $this->boot(null, 'prod');

        // Without the parameter, no reader subscribes: nothing to check.
        $bundle = new PhilShareLinksBundle();
        $bundle->setContainer(new Container());
        $bundle->boot();
    }

    private function boot(?string $origin, string $environment, bool $debug = false): void
    {
        $container = new Container();
        $container->setParameter(LinkOrigin::PARAMETER, $origin);
        $container->setParameter('kernel.environment', $environment);
        $container->setParameter('kernel.debug', $debug);

        $bundle = new PhilShareLinksBundle();
        $bundle->setContainer($container);
        $bundle->boot();
    }
}
