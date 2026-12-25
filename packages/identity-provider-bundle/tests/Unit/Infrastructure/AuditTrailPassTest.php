<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Infrastructure;

use Phil\AuditBundle\Application\AuditLog;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\IdentityProviderBundle\Application\Activity\RecentActivity;
use Phil\IdentityProviderBundle\Application\Contract\AuditRecorder;
use Phil\IdentityProviderBundle\Application\Modules;
use Phil\IdentityProviderBundle\Infrastructure\Audit\AuditBundleActivityLog;
use Phil\IdentityProviderBundle\Infrastructure\Audit\AuditBundleRecorder;
use Phil\IdentityProviderBundle\Infrastructure\Audit\NullAuditRecorder;
use Phil\IdentityProviderBundle\Infrastructure\DependencyInjection\AuditTrailPass;
use Phil\IdentityProviderBundle\Infrastructure\DependencyInjection\KitSubdirectoryPass;
use Phil\IdentityProviderBundle\Infrastructure\Http\ActivityController;
use Phil\IdentityProviderBundle\PhilIdentityProviderBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(AuditTrailPass::class)]
#[CoversClass(PhilIdentityProviderBundle::class)]
final class AuditTrailPassTest extends TestCase
{
    private const array ACTIVITY = [ActivityController::class, RecentActivity::class, AuditBundleActivityLog::class];

    /**
     * @return iterable<string, array{list<class-string>, class-string<AuditRecorder>, bool}>
     */
    public static function auditBundles(): iterable
    {
        yield 'a trail and its log' => [[AuditTrail::class, AuditLog::class], AuditBundleRecorder::class, true];
        yield 'a trail alone' => [[AuditTrail::class], AuditBundleRecorder::class, false];
        yield 'a log alone' => [[AuditLog::class], NullAuditRecorder::class, false];
        yield 'neither' => [[], NullAuditRecorder::class, false];
    }

    /**
     * @param list<class-string>          $registered
     * @param class-string<AuditRecorder> $recorder
     */
    #[DataProvider('auditBundles')]
    public function testWhatAutoWiredStaysOnlyWithATrailAndALog(array $registered, string $recorder, bool $page): void
    {
        $container = $this->wired();

        foreach ($registered as $id) {
            $container->register($id, $id);
        }

        new AuditTrailPass()->process($container);

        $definition = $container->getDefinition(AuditRecorder::class);
        self::assertSame($recorder, $definition->getClass());
        self::assertCount(AuditBundleRecorder::class === $recorder ? 1 : 0, $definition->getArguments());

        foreach (self::ACTIVITY as $id) {
            self::assertSame($page, $container->hasDefinition($id), $id);
        }

        self::assertSame(
            $page ? [Modules::ACCOUNTS, Modules::ACTIVITY, Modules::SESSIONS] : [Modules::ACCOUNTS, Modules::SESSIONS],
            $container->getDefinition(Modules::class)->getArgument(0),
        );
        self::assertCount(NullAuditRecorder::class === $recorder ? 1 : 0, $container->getCompiler()->getLog());
    }

    public function testTheLogOfTheCompilerNamesTheOptionToSet(): void
    {
        $container = $this->wired();
        new AuditTrailPass()->process($container);

        self::assertSame(
            [AuditTrailPass::class.': phil/audit-bundle is registered without an AuditTrail: set "phil_audit.serializer" for the events of the accounts to be recorded.'],
            $container->getCompiler()->getLog(),
        );
    }

    public function testTheRecorderAndTheLogOfTheApplicationAreLeftAlone(): void
    {
        $container = new ContainerBuilder();
        $container->setAlias(AuditRecorder::class, 'app.audit');
        $container->register(RecentActivity::class, RecentActivity::class)->setArguments([new Reference('app.activity')]);
        new AuditTrailPass()->process($container);

        self::assertSame('app.audit', (string) $container->getAlias(AuditRecorder::class));
        self::assertTrue($container->hasDefinition(RecentActivity::class));
        self::assertSame([], $container->getCompiler()->getLog());
    }

    /**
     * Ahead of the passes of FrameworkBundle, at 0, which would keep the arguments of a controller taken away after them.
     */
    public function testTheBundleRunsThePassBeforeTheControllersAreCollected(): void
    {
        $container = new ContainerBuilder();
        $later = new KitSubdirectoryPass();
        $earlier = new KitSubdirectoryPass();
        $container->addCompilerPass($later, priority: 31);
        new PhilIdentityProviderBundle()->build($container);
        $container->addCompilerPass($earlier, priority: 33);

        $passes = array_values(array_filter(
            $container->getCompilerPassConfig()->getBeforeOptimizationPasses(),
            static fn (CompilerPassInterface $pass): bool => $pass === $later || $pass === $earlier || $pass instanceof AuditTrailPass,
        ));
        self::assertCount(3, $passes);
        self::assertSame($earlier, $passes[0]);
        self::assertInstanceOf(AuditTrailPass::class, $passes[1]);
        self::assertSame($later, $passes[2]);
    }

    private function wired(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register(AuditRecorder::class, AuditBundleRecorder::class)->setArguments([new Reference(AuditTrail::class)]);
        $container->register(Modules::class, Modules::class)->setArguments([[Modules::ACCOUNTS, Modules::ACTIVITY, Modules::SESSIONS]]);

        foreach (self::ACTIVITY as $id) {
            $container->register($id, $id);
        }

        return $container;
    }
}
