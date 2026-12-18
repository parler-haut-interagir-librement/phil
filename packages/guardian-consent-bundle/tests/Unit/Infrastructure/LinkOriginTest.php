<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\GuardianConsent\ConfirmationToken;
use Phil\GuardianConsent\ConsentRequest;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\Guardian;
use Phil\GuardianConsent\GuardianId;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\NoticeVersion;
use Phil\GuardianConsentBundle\Application\FeatureCatalog;
use Phil\GuardianConsentBundle\Infrastructure\Mailer\LinkOrigin;
use Phil\GuardianConsentBundle\Infrastructure\Mailer\MailerNotifier;
use Phil\GuardianConsentBundle\PhilGuardianConsentBundle;
use Phil\GuardianConsentBundle\Tests\Unit\Support\FixedMembers;
use Phil\GuardianConsentBundle\Tests\Unit\Support\RecordingTransport;
use Phil\GuardianConsentBundle\Tests\Unit\Support\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RequestContext;

/**
 * The link of a confirmation asked for by a request that names another host — `attacker.example` —: on
 * `mailer.public_origin` whatever the `Host` header said, and the boot refused in the `prod` environment when neither
 * it nor `framework.trusted_hosts` is set.
 */
#[CoversClass(LinkOrigin::class)]
#[CoversClass(MailerNotifier::class)]
#[CoversClass(PhilGuardianConsentBundle::class)]
final class LinkOriginTest extends TestCase
{
    #[Override]
    protected function tearDown(): void
    {
        Request::setTrustedHosts([]);
    }

    public function testTheTokenGoesToTheOriginWhateverTheRequestNamed(): void
    {
        $urls = Web::urls();
        $urls->setContext(new RequestContext()->fromRequest(Request::create('http://attacker.example:8080/guardian-consent/request', 'POST')));

        $transport = new RecordingTransport();
        $token = ConfirmationToken::generate();
        $request = new ConsentRequest($token->requestId, new MemberId('member-1'), new Guardian(new GuardianId('guardian-1'), 'parent@example.org'), [new Feature('messages')], new NoticeVersion('2026-01'), new DateTimeImmutable('2026-06-01 10:00:00 UTC'), new DateTimeImmutable('2026-06-08 10:00:00 UTC'), 'hash');
        $notifier = new MailerNotifier($transport, Web::twig(), $urls, new FeatureCatalog(['messages' => 'Private messages']), new FixedMembers(), 'no-reply@example.org', new LinkOrigin('https://Example.org'));

        $notifier->sendConfirmation($request, $token);
        $notifier->sendHandoverNotice(new MemberId('member-1'));

        self::assertStringContainsString("\nhttps://example.org/guardian-consent/confirm/".$token->toString()."\n", (string) $transport->sent[0]->getTextBody());
        self::assertStringContainsString("\nhttps://example.org/guardian-consent/handover\n", (string) $transport->sent[1]->getTextBody());
        self::assertStringNotContainsString('attacker.example', (string) $transport->sent[0]->getHtmlBody());
    }

    public function testThePortAndTheBasePathAreKept(): void
    {
        $urls = Web::urls();
        $urls->setContext(new RequestContext('/app', host: 'attacker.example'));

        self::assertSame('https://example.org:8443/app/guardian-consent/handover', new LinkOrigin('https://example.org:8443')->link($urls, 'phil_guardian_consent_handover'));
        self::assertSame('http://example.org/app/guardian-consent/handover', new LinkOrigin('http://example.org/')->link($urls, 'phil_guardian_consent_handover'));
    }

    public function testWithoutOriginTheLinkIsTheRoutersOwn(): void
    {
        self::assertNull(new LinkOrigin()->origin);
        self::assertNull(new LinkOrigin('')->origin);
        self::assertSame('https://example.org/guardian-consent/handover', new LinkOrigin()->link(Web::urls(), 'phil_guardian_consent_handover'));
    }

    public function testLocalhostIsAcceptedOnlyInDebugMode(): void
    {
        self::assertSame('http://localhost:8000', new LinkOrigin('http://localhost:8000', true)->origin);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('"phil_guardian_consent.mailer.public_origin" is the canonical address of the site, such as https://example.org: ');

        new LinkOrigin('http://localhost:8000');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notOrigins(): iterable
    {
        yield 'a path' => ['https://example.org/app'];
        yield 'a query' => ['https://example.org/?a=b'];
        yield 'a fragment' => ['https://example.org/#top'];
    }

    #[DataProvider('notOrigins')]
    public function testAnAddressThatIsNoOriginIsRefused(string $origin): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('"phil_guardian_consent.mailer.public_origin" is an origin — a scheme, a host and a port — without path, query or fragment, such as https://example.org.');

        new LinkOrigin($origin);
    }

    public function testTheBootIsRefusedInProdWithoutOriginNorTrustedHosts(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('The links of the confirmations would take the host of the request: set "phil_guardian_consent.mailer.public_origin" to the canonical address of the site, or list the hosts it answers in framework.trusted_hosts.');

        $this->boot(null, 'prod');
    }

    public function testTheBootIsRefusedOnAnOriginThatIsNone(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->boot('https://example.org/app', 'dev');
    }

    public function testTheBootGoesOnWithAnOriginTrustedHostsOrOutsideProd(): void
    {
        $this->expectNotToPerformAssertions();

        $this->boot('https://example.org', 'prod');
        $this->boot('', 'dev');
        $this->boot('http://localhost', 'dev', true);

        Request::setTrustedHosts(['^example\.org$']);
        $this->boot(null, 'prod');

        // Without the parameter, the messages are the application's: nothing to check.
        $bundle = new PhilGuardianConsentBundle();
        $bundle->setContainer(new Container());
        $bundle->boot();
    }

    private function boot(?string $origin, string $environment, bool $debug = false): void
    {
        $container = new Container();
        $container->setParameter(LinkOrigin::PARAMETER, $origin);
        $container->setParameter('kernel.environment', $environment);
        $container->setParameter('kernel.debug', $debug);

        $bundle = new PhilGuardianConsentBundle();
        $bundle->setContainer($container);
        $bundle->boot();
    }
}
