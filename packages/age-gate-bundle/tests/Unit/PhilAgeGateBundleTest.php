<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Tests\Unit;

use Phil\AgeGate\AgeBrackets;
use Phil\AgeGate\AgeDeclarations;
use Phil\AgeGate\AgeSignalStore;
use Phil\AgeGateBundle\Application\AgeCheck;
use Phil\AgeGateBundle\Infrastructure\DependencyInjection\AgeGateServices;
use Phil\AgeGateBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\AgeGateBundle\Infrastructure\Http\DeclarationController;
use Phil\AgeGateBundle\Infrastructure\Http\DeclarationGuard;
use Phil\AgeGateBundle\Infrastructure\Security\AgeGateVoter;
use Phil\AgeGateBundle\Infrastructure\Session\SessionAgeSignalStore;
use Phil\AgeGateBundle\Infrastructure\Twig\AgeGateExtension;
use Phil\AgeGateBundle\Infrastructure\Twig\AgeGateFormExtension;
use Phil\AgeGateBundle\PhilAgeGateBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilAgeGateBundle::class)]
#[CoversClass(AgeGateServices::class)]
#[CoversClass(RequirementsPass::class)]
final class PhilAgeGateBundleTest extends TestCase
{
    private const array TWIG = ['TwigBundle' => TwigBundle::class];

    public function testTheAlias(): void
    {
        self::assertSame('phil_age_gate', $this->extension()->getAlias());
    }

    public function testTheBuildAddsTheRequirements(): void
    {
        $container = new ContainerBuilder();
        new PhilAgeGateBundle()->build($container);

        self::assertCount(1, array_filter($container->getCompilerPassConfig()->getPasses(), static fn (object $pass): bool => $pass instanceof RequirementsPass));
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);
        $check = new Reference(AgeCheck::class);

        self::assertSame([14, 18], $container->getDefinition(AgeBrackets::class)->getArguments());
        self::assertEquals([new Reference('request_stack')], $container->getDefinition(SessionAgeSignalStore::class)->getArguments());
        self::assertSame(SessionAgeSignalStore::class, (string) $container->getAlias(AgeSignalStore::class));
        self::assertEquals([new Reference(AgeBrackets::class), new Reference(AgeSignalStore::class), new Definition(Clock::class)], $container->getDefinition(AgeDeclarations::class)->getArguments());
        self::assertTrue($container->getDefinition(AgeDeclarations::class)->isPublic());
        self::assertEquals([new Reference(AgeBrackets::class), new Reference(AgeDeclarations::class)], $container->getDefinition(AgeCheck::class)->getArguments());
        self::assertTrue($container->getDefinition(AgeCheck::class)->isPublic());
        self::assertEquals([$check], $container->getDefinition(AgeGateVoter::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(AgeGateVoter::class)->getTag('security.voter'));
        self::assertEquals([new Reference('security.csrf.token_manager')], $container->getDefinition(DeclarationGuard::class)->getArguments());
        self::assertEquals([$check, new Reference(DeclarationGuard::class)], $container->getDefinition(DeclarationController::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(DeclarationController::class)->getTag('controller.service_arguments'));
        self::assertTrue($container->getDefinition(DeclarationController::class)->isPublic());
        self::assertFalse($container->hasDefinition(AgeGateExtension::class), 'The functions need Twig.');
        self::assertFalse($container->hasDefinition(AgeGateFormExtension::class));
    }

    public function testTheTwigFunctionsWhenTwigIsThere(): void
    {
        foreach ([$this->load([], self::TWIG), $this->withTwigExtension()] as $container) {
            $check = new Reference(AgeCheck::class);

            self::assertEquals([$check], $container->getDefinition(AgeGateExtension::class)->getArguments());
            self::assertSame([[]], $container->getDefinition(AgeGateExtension::class)->getTag('twig.attribute_extension'));
            self::assertSame([[]], $container->getDefinition(AgeGateExtension::class)->getTag('twig.runtime'));
            self::assertEquals([$check, new Reference(DeclarationGuard::class), new Reference('router'), new Reference('request_stack')], $container->getDefinition(AgeGateFormExtension::class)->getArguments());
            self::assertSame([[]], $container->getDefinition(AgeGateFormExtension::class)->getTag('twig.attribute_extension'));
            self::assertSame([[]], $container->getDefinition(AgeGateFormExtension::class)->getTag('twig.runtime'));
        }
    }

    public function testWithoutTheFormNeitherItsFunctionNorItsAnswer(): void
    {
        $container = $this->load([['form' => false]], self::TWIG);

        self::assertTrue($container->hasDefinition(AgeGateExtension::class));
        self::assertTrue($container->hasDefinition(AgeGateVoter::class));
        self::assertFalse($container->hasDefinition(AgeGateFormExtension::class));
        self::assertFalse($container->hasDefinition(DeclarationController::class));
        self::assertFalse($container->hasDefinition(DeclarationGuard::class));
    }

    public function testTheSitesThresholds(): void
    {
        self::assertSame([13, 14, 16, 18], $this->load([['thresholds' => [13, 14, 16, 18]]])->getDefinition(AgeBrackets::class)->getArguments());
    }

    public function testTheApplicationsOwnStore(): void
    {
        $container = $this->load([['store' => 'app.age_signals']]);

        self::assertSame('app.age_signals', (string) $container->getAlias(AgeSignalStore::class));
        self::assertFalse($container->hasDefinition(SessionAgeSignalStore::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refusedConfigurations(): iterable
    {
        yield 'decreasing thresholds' => [['thresholds' => [18, 14]], 'The thresholds are increasing ages from 1 to 150, such as [14, 18]; [18,14] is not.'];
        yield 'a threshold of 0' => [['thresholds' => [0, 18]], 'is not.'];
        yield 'a threshold over 150' => [['thresholds' => [18, 151]], 'is not.'];
        yield 'no threshold' => [['thresholds' => []], '[] is not.'];
        yield 'named thresholds' => [['thresholds' => ['consent' => 14, 'majority' => 18]], '{"consent":14,"majority":18} is not.'];
        yield 'a threshold as text' => [['thresholds' => ['14']], 'Expected "int"'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refusedConfigurations')]
    public function testAConfigurationTheBundleCannotUseIsRefused(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([$config]);
    }

    public function testTheFormNeedsTheCsrfProtection(): void
    {
        $container = $this->load([]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('phil/age-gate-bundle checks its age form with Symfony\'s CSRF protection, but "framework.csrf_protection" is false. Set it to true, or set "phil_age_gate.form" to false.');

        new RequirementsPass()->process($container);
    }

    public function testTheRequirementsAreMetWithTheCsrfProtectionOrWithoutTheForm(): void
    {
        $container = $this->load([]);
        $container->register('security.csrf.token_manager', stdClass::class);
        new RequirementsPass()->process($container);

        $withoutForm = $this->load([['form' => false]]);
        new RequirementsPass()->process($withoutForm);

        self::assertTrue($container->has('security.csrf.token_manager'));
        self::assertFalse($withoutForm->hasDefinition(DeclarationGuard::class));
    }

    /**
     * @param list<array<string, mixed>>  $configs
     * @param array<string, class-string> $bundles
     */
    private function load(array $configs, array $bundles = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        $this->extension()->load($configs, $container);

        return $container;
    }

    /**
     * A container that knows Twig by its extension, as the full container does, and has no list of bundles.
     */
    private function withTwigExtension(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new class extends Extension {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return 'twig';
            }
        });
        $this->extension()->load([], $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilAgeGateBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
