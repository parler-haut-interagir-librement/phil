<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Unit;

use DateTimeImmutable;
use Phil\CommerceSubscriptionBundle\Application\FeatureAccess;
use Phil\ContentAccess\AccessDecider;
use Phil\ContentAccess\Condition\AccessConditions;
use Phil\ContentAccess\Entitlement\ChainEntitlements;
use Phil\ContentAccess\Entitlement\Entitlements;
use Phil\ContentAccess\Entitlement\Grant;
use Phil\ContentAccess\Entitlement\InMemoryEntitlements;
use Phil\ContentAccess\Json\AccessPolicyReader;
use Phil\ContentAccess\Json\AccessPolicyWriter;
use Phil\ContentAccess\PreviewCut;
use Phil\ContentAccessBundle\Application\ContentAccess;
use Phil\ContentAccessBundle\Application\Contract\ContentFacts;
use Phil\ContentAccessBundle\Application\Contract\ViewerProvider;
use Phil\ContentAccessBundle\Application\RequestEntitlements;
use Phil\ContentAccessBundle\Infrastructure\Console\LintPolicyCommand;
use Phil\ContentAccessBundle\Infrastructure\DependencyInjection\ContentAccessServices;
use Phil\ContentAccessBundle\Infrastructure\Http\DecisionResponses;
use Phil\ContentAccessBundle\Infrastructure\Security\ContentAccessVoter;
use Phil\ContentAccessBundle\Infrastructure\Security\TokenViewers;
use Phil\ContentAccessBundle\Infrastructure\Twig\ContentAccessExtension;
use Phil\ContentAccessBundle\Integration\CommerceSubscription\SubscriptionEntitlements;
use Phil\ContentAccessBundle\Integration\CommerceSubscription\SubscriptionEntitlementsPass;
use Phil\ContentAccessBundle\PhilContentAccessBundle;
use Phil\ContentAccessBundle\Tests\Fixtures\LessonDone;
use Phil\Rules\Type\ConditionType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilContentAccessBundle::class)]
#[CoversClass(ContentAccessServices::class)]
final class PhilContentAccessBundleTest extends TestCase
{
    public function testTheAlias(): void
    {
        self::assertSame('phil_content_access', $this->extension()->getAlias());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertSame([PreviewCut::DEFAULT_TYPE], $container->getDefinition(PreviewCut::class)->getArguments());
        self::assertSame(65536, $container->getDefinition(AccessPolicyReader::class)->getArgument(1));
        self::assertSame(256, $container->getDefinition(RequestEntitlements::class)->getArgument(1));
        self::assertSame('.reserved', $container->getDefinition(ContentAccess::class)->getArgument(5));
        self::assertTrue($container->hasDefinition(SubscriptionEntitlements::class));
    }

    public function testTheOptionsReachTheServices(): void
    {
        $container = $this->load([['cut_type' => 'paywall', 'reserved_selector' => '#paid', 'max_policy_bytes' => 2048, 'grants_per_request' => 10, 'subscriptions' => false]]);

        self::assertSame(['paywall'], $container->getDefinition(PreviewCut::class)->getArguments());
        self::assertSame(2048, $container->getDefinition(AccessPolicyReader::class)->getArgument(1));
        self::assertSame(2048, $container->getDefinition(LintPolicyCommand::class)->getArgument(2));
        self::assertSame(10, $container->getDefinition(RequestEntitlements::class)->getArgument(1));
        self::assertSame('#paid', $container->getDefinition(ContentAccess::class)->getArgument(5));
        self::assertFalse($container->hasDefinition(SubscriptionEntitlements::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalid(): iterable
    {
        yield 'a cut type starting with a digit' => [['cut_type' => '1cut']];
        yield 'a cut type with a space' => [['cut_type' => 'access cut']];
        yield 'a cut type with a trailing newline' => [['cut_type' => "cut\n"]];
        yield 'a cut type too long' => [['cut_type' => str_repeat('a', 65)]];
        yield 'a cut type that is not a string' => [['cut_type' => 12]];
        yield 'an empty cut type' => [['cut_type' => '']];
        yield 'a selector with a tag' => [['reserved_selector' => '.a<b']];
        yield 'a selector with a control character' => [['reserved_selector' => ".a\nb"]];
        yield 'a selector too long' => [['reserved_selector' => str_repeat('a', 256)]];
        yield 'a selector that is not a string' => [['reserved_selector' => 12]];
        yield 'an empty selector' => [['reserved_selector' => '']];
        yield 'a policy limit too small' => [['max_policy_bytes' => 1023]];
        yield 'a policy limit too large' => [['max_policy_bytes' => 1048577]];
        yield 'no grants kept' => [['grants_per_request' => 0]];
        yield 'too many grants kept' => [['grants_per_request' => 100001]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalid')]
    public function testAnInvalidOptionIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
    }

    public function testTheLimitsAreAccepted(): void
    {
        $container = $this->load([['cut_type' => 'a'.str_repeat('b', 63), 'reserved_selector' => str_repeat('a', 255), 'max_policy_bytes' => 1024, 'grants_per_request' => 1]]);
        self::assertSame(1024, $container->getDefinition(AccessPolicyReader::class)->getArgument(1));

        $container = $this->load([['max_policy_bytes' => 1048576, 'grants_per_request' => 100000]]);
        self::assertSame(100000, $container->getDefinition(RequestEntitlements::class)->getArgument(1));
    }

    public function testTheServicesAndTheirWiring(): void
    {
        $container = $this->load([]);

        foreach ([AccessPolicyReader::class, AccessPolicyWriter::class, RequestEntitlements::class, AccessDecider::class, ContentAccess::class, DecisionResponses::class] as $public) {
            self::assertTrue($container->getDefinition($public)->isPublic(), $public);
        }

        self::assertTrue($container->getAlias(ViewerProvider::class)->isPublic());
        self::assertSame(TokenViewers::class, (string) $container->getAlias(ViewerProvider::class));
        self::assertSame([['method' => 'reset']], $container->getDefinition(RequestEntitlements::class)->getTag('kernel.reset'));
        self::assertTrue($container->getDefinition(ContentAccessVoter::class)->hasTag('security.voter'));
        self::assertTrue($container->getDefinition(ContentAccessExtension::class)->hasTag('twig.attribute_extension'));
        self::assertTrue($container->getDefinition(ContentAccessExtension::class)->hasTag('twig.runtime'));
        self::assertSame([['command' => 'phil:content-access:lint-policy']], $container->getDefinition(LintPolicyCommand::class)->getTag('console.command'));
        self::assertTrue($container->getDefinition(SubscriptionEntitlements::class)->hasTag(ContentAccessServices::ENTITLEMENTS_TAG));

        $viewers = [];

        foreach ($container->getDefinition(TokenViewers::class)->getArguments() as $reference) {
            self::assertInstanceOf(Reference::class, $reference);
            self::assertSame(ContainerInterface::IGNORE_ON_INVALID_REFERENCE, $reference->getInvalidBehavior());
            $viewers[] = (string) $reference;
        }

        self::assertSame(['security.token_storage', 'request_stack', 'security.role_hierarchy'], $viewers);

        self::assertEquals([new Reference(ContentAccess::class), new Reference(TokenViewers::class)], $container->getDefinition(ContentAccessVoter::class)->getArguments());
        self::assertEquals([new Reference(ContentAccess::class)], $container->getDefinition(ContentAccessExtension::class)->getArguments());
        self::assertEquals([new Reference(FeatureAccess::class), new Reference('clock')], $container->getDefinition(SubscriptionEntitlements::class)->getArguments());

        $facts = $container->getDefinition(ContentAccess::class)->getArgument(4);
        self::assertInstanceOf(TaggedIteratorArgument::class, $facts);
        self::assertSame(ContentAccessServices::FACTS_TAG, $facts->getTag());
        $clock = $container->getDefinition(AccessDecider::class)->getArgument(1);
        self::assertInstanceOf(Reference::class, $clock);
        self::assertSame('clock', (string) $clock);
    }

    public function testTheApplicationsSourcesAndProvidersAreTaggedByAutoconfiguration(): void
    {
        $instanceof = $this->load([])->getAutoconfiguredInstanceof();

        self::assertSame([ContentAccessServices::ENTITLEMENTS_TAG => [[]]], $instanceof[Entitlements::class]->getTags());
        self::assertSame([ContentAccessServices::FACTS_TAG => [[]]], $instanceof[ContentFacts::class]->getTags());
        self::assertArrayNotHasKey(ConditionType::class, $instanceof);
    }

    public function testTheContainerCompilesAndJoinsTheTaggedServices(): void
    {
        $container = $this->load([['subscriptions' => false]]);
        $container->register('clock', MockClock::class)->setArguments(['2026-11-28 10:00:00 UTC']);
        $container->register('app.grants', InMemoryEntitlements::class)
            ->setArguments([['ada' => [new Definition(Grant::class, ['tier:gold', new Definition(DateTimeImmutable::class, ['2026-01-01 UTC'])])]]])
            ->addTag(ContentAccessServices::ENTITLEMENTS_TAG);
        $container->register('app.lesson_done', LessonDone::class)->addTag(ContentAccessServices::CONDITION_TYPE_TAG);
        $container->compile(true);

        $grants = $container->get(RequestEntitlements::class);
        self::assertInstanceOf(RequestEntitlements::class, $grants);
        self::assertSame('tier:gold', $grants->grantsOf('ada')[0]->feature);

        $reader = $container->get(AccessPolicyReader::class);
        self::assertInstanceOf(AccessPolicyReader::class, $reader);
        $policy = $reader->fromJson('{"version": 1, "audience": "restricted", "rule": {"version": 1, "condition": {"all": [{"type": "lesson.done", "operands": {"fact": "x"}}, {"type": "access.member"}]}}}');
        self::assertNotNull($policy->rule);
    }

    public function testTheFactoriesBuildTheRegistryAndTheChain(): void
    {
        $types = ContentAccessServices::conditionTypes(['a' => new LessonDone()]);

        // The generic comparisons, the application's types, then those of access.
        self::assertSame(['fact.equals', 'fact.in', 'fact.contains', 'fact.compare', 'fact.present', 'date.compare', 'lesson.done', 'access.member', 'access.role', 'access.feature', 'access.institution'], $types->names());
        self::assertSame(AccessConditions::types()->names(), array_values(array_diff($types->names(), ['lesson.done'])));

        // Tagged services come with keys that may repeat: none is lost.
        $repeated = static function (): iterable {
            yield 'tag' => new LessonDone('lesson.done');
            yield 'tag' => new LessonDone('lesson.started');
        };
        self::assertContains('lesson.done', ContentAccessServices::conditionTypes($repeated())->names());
        self::assertContains('lesson.started', ContentAccessServices::conditionTypes($repeated())->names());

        $chain = ContentAccessServices::entitlements(['first' => new InMemoryEntitlements()->with('ada', new Grant('a', new DateTimeImmutable('2026-01-01 UTC'))), 'second' => new InMemoryEntitlements()->with('ada', new Grant('b', new DateTimeImmutable('2026-01-01 UTC')))]);
        self::assertInstanceOf(ChainEntitlements::class, $chain);

        $same = static function (): iterable {
            yield 'tag' => new InMemoryEntitlements()->with('ada', new Grant('a', new DateTimeImmutable('2026-01-01 UTC')));
            yield 'tag' => new InMemoryEntitlements()->with('ada', new Grant('b', new DateTimeImmutable('2026-01-01 UTC')));
        };
        self::assertSame(['a', 'b'], array_map(static fn (Grant $grant): string => $grant->feature, ContentAccessServices::entitlements($same())->grantsOf('ada')));
        self::assertSame(['a', 'b'], array_map(static fn (Grant $grant): string => $grant->feature, $chain->grantsOf('ada')));
    }

    public function testTheBuildAddsThePassOfTheSubscriptions(): void
    {
        $container = new ContainerBuilder();
        new PhilContentAccessBundle()->build($container);

        $passes = array_filter($container->getCompilerPassConfig()->getPasses(), static fn (object $pass): bool => $pass instanceof SubscriptionEntitlementsPass);
        self::assertCount(1, $passes);
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilContentAccessBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
