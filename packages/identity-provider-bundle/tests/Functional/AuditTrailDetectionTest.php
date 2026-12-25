<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Functional;

use Doctrine\DBAL\Connection;
use Override;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\IdentityProviderBundle\Application\Modules;
use Phil\IdentityProviderBundle\Infrastructure\DependencyInjection\AuditTrailPass;
use Phil\IdentityProviderBundle\Infrastructure\DependencyInjection\IdentityProviderServices;
use Phil\IdentityProviderBundle\PhilIdentityProviderBundle;
use Phil\IdentityProviderBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * `audit: auto` and `activity.log: auto` in a kernel that registers phil/audit-bundle: the sign-ins reach its trail and
 * the activity page reads them back, whichever of the two bundles comes first.
 */
#[CoversClass(AuditTrailPass::class)]
#[CoversClass(IdentityProviderServices::class)]
#[CoversClass(PhilIdentityProviderBundle::class)]
final class AuditTrailDetectionTest extends FunctionalTestCase
{
    private const array AUTO = ['audit' => 'auto', 'activity' => ['log' => 'auto']];

    private static ?TestKernel $application = null;

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return self::$application ?? new TestKernel(identity: self::AUTO);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function orders(): iterable
    {
        yield 'audit-bundle first' => [true];
        yield 'audit-bundle last' => [false];
    }

    #[DataProvider('orders')]
    public function testASignInIsWrittenToTheTrailAndShownOnTheActivityPage(bool $auditFirst): void
    {
        $this->start(new TestKernel(identity: self::AUTO, audit: ['serializer' => 'test.audit_serializer'], auditFirst: $auditFirst));
        $this->account();
        // The registration is written once a response is sent: after this one, before the sign-in.
        $this->client->request('GET', '/login');
        $this->signIn();

        $rows = $this->service(Connection::class, 'doctrine.dbal.default_connection')
            ->fetchFirstColumn("SELECT action FROM phil_audit_row WHERE segment = 'identity'");
        self::assertContains('identity.session.opened', $rows);

        $items = $this->client->request('GET', '/account/activity')->filter('ol > li');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Signed in', $items->eq(0)->text());
    }

    /**
     * phil/audit-bundle registers no trail until its serializer is chosen: nothing is recorded, and there is no page.
     */
    public function testWithoutASerializerThereIsNoTrailAndNoPage(): void
    {
        $this->start(new TestKernel(identity: self::AUTO, audit: []));

        $this->assertNothingIsAudited();
    }

    public function testWithoutAuditBundleThereIsNoPage(): void
    {
        $this->start(new TestKernel(identity: self::AUTO));

        $this->assertNothingIsAudited();
    }

    private function start(TestKernel $application): void
    {
        self::ensureKernelShutdown();
        self::$application = $application;
        $this->setUp();
    }

    private function assertNothingIsAudited(): void
    {
        self::assertFalse(self::getContainer()->has(AuditTrail::class));
        self::assertFalse($this->service(Modules::class)->has(Modules::ACTIVITY));
        $this->account();
        $this->signIn();
        self::assertResponseRedirects('http://localhost/home');
        $this->client->request('GET', '/account/activity');
        self::assertResponseStatusCodeSame(404);
    }
}
