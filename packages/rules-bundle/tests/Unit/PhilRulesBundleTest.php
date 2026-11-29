<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Unit;

use Closure;
use InvalidArgumentException;
use Phil\Rules\Type\ConditionTypes;
use Phil\RulesBundle\Application\Contract\FactProviderInterface;
use Phil\RulesBundle\Application\RuleBook;
use Phil\RulesBundle\Application\RuleScopes;
use Phil\RulesBundle\Application\ScopeFacts;
use Phil\RulesBundle\Attribute\AsConditionType;
use Phil\RulesBundle\Domain\Contract\NamedRuleRepositoryInterface;
use Phil\RulesBundle\Infrastructure\Console\DescribeTypesCommand;
use Phil\RulesBundle\Infrastructure\Console\LintRuleCommand;
use Phil\RulesBundle\Infrastructure\Console\ListRulesCommand;
use Phil\RulesBundle\Infrastructure\DependencyInjection\ConditionTypesPass;
use Phil\RulesBundle\Infrastructure\DependencyInjection\RulesServices;
use Phil\RulesBundle\Infrastructure\Doctrine\DoctrineNamedRuleRepository;
use Phil\RulesBundle\Infrastructure\Security\RuleVoter;
use Phil\RulesBundle\PhilRulesBundle;
use Phil\RulesBundle\Tests\Fixtures\CartTotal;
use Phil\RulesBundle\Tests\Fixtures\InMemoryNamedRules;
use Phil\RulesBundle\Tests\Fixtures\LessonCompleted;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilRulesBundle::class)]
#[CoversClass(RulesServices::class)]
#[CoversClass(ConditionTypesPass::class)]
#[CoversClass(AsConditionType::class)]
final class PhilRulesBundleTest extends TestCase
{
    public function testTheAlias(): void
    {
        self::assertSame('phil_rules', $this->extension()->getAlias());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertSame([], $container->getParameter(RulesServices::SCOPES_PARAMETER));
        self::assertTrue($container->getParameter(RulesServices::BUILT_IN_PARAMETER));
        self::assertSame([65536, 16, 256, 256], $container->getDefinition('phil_rules.limits')->getArguments());
        self::assertSame(256, $container->getDefinition(RuleBook::class)->getArgument(4));
        self::assertSame([['method' => 'reset']], $container->getDefinition(RuleBook::class)->getTag('kernel.reset'));
        self::assertTrue($container->getDefinition(RuleBook::class)->isPublic());
        self::assertTrue($container->getDefinition(RuleScopes::class)->isPublic());
        self::assertTrue($container->getDefinition(ScopeFacts::class)->isPublic());
        self::assertTrue($container->hasDefinition(DoctrineNamedRuleRepository::class));
        self::assertSame(DoctrineNamedRuleRepository::class, (string) $container->getAlias(NamedRuleRepositoryInterface::class));
        self::assertTrue($container->getAlias(NamedRuleRepositoryInterface::class)->isPublic());
        self::assertTrue($container->getDefinition(RuleVoter::class)->hasTag('security.voter'));
        self::assertSame([['command' => 'phil:rules:lint']], $container->getDefinition(LintRuleCommand::class)->getTag('console.command'));
        self::assertSame([['command' => 'phil:rules:types']], $container->getDefinition(DescribeTypesCommand::class)->getTag('console.command'));
        self::assertSame([['command' => 'phil:rules:list']], $container->getDefinition(ListRulesCommand::class)->getTag('console.command'));
    }

    public function testEachServiceReceivesItsCollaborators(): void
    {
        $container = $this->load([]);

        $providers = $container->getDefinition(ScopeFacts::class)->getArguments();
        self::assertCount(1, $providers);
        self::assertInstanceOf(TaggedIteratorArgument::class, $providers[0]);
        self::assertSame(RulesServices::FACT_PROVIDER_TAG, $providers[0]->getTag());

        self::assertEquals([new Reference('doctrine.orm.entity_manager')], $container->getDefinition(DoctrineNamedRuleRepository::class)->getArguments());
        self::assertEquals([new Reference(RuleBook::class), new Reference(ScopeFacts::class)], $container->getDefinition(RuleVoter::class)->getArguments());
        self::assertEquals([new Reference(RuleScopes::class)], $container->getDefinition(LintRuleCommand::class)->getArguments());
        self::assertEquals([new Reference(RuleScopes::class)], $container->getDefinition(DescribeTypesCommand::class)->getArguments());
        self::assertEquals([new Reference(NamedRuleRepositoryInterface::class), new Reference(RuleScopes::class)], $container->getDefinition(ListRulesCommand::class)->getArguments());
        self::assertEquals(new Reference('clock'), $container->getDefinition(RuleBook::class)->getArgument(2));
    }

    public function testTheOptionsReachTheServices(): void
    {
        $container = $this->load([[
            'scopes' => ['course.access', 'course.access', 'commerce.price'],
            'built_in' => false,
            'limits' => ['max_bytes' => 1024, 'max_depth' => 4, 'max_nodes' => 32, 'max_evaluations' => 64],
            'storage' => false,
            'rules_per_request' => 8,
        ]]);

        self::assertSame(['course.access', 'commerce.price'], $container->getParameter(RulesServices::SCOPES_PARAMETER));
        self::assertFalse($container->getParameter(RulesServices::BUILT_IN_PARAMETER));
        self::assertSame([1024, 4, 32, 64], $container->getDefinition('phil_rules.limits')->getArguments());
        self::assertSame(8, $container->getDefinition(RuleBook::class)->getArgument(4));
        self::assertFalse($container->hasDefinition(DoctrineNamedRuleRepository::class));
        self::assertFalse($container->hasAlias(NamedRuleRepositoryInterface::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalid(): iterable
    {
        yield 'an uppercase scope' => [['scopes' => ['Course']]];
        yield 'a scope with a slash' => [['scopes' => ['course/access']]];
        yield 'a scope of 65 bytes' => [['scopes' => [str_repeat('a', 65)]]];
        yield 'a scope that is not text' => [['scopes' => [12]]];
        yield 'no byte' => [['limits' => ['max_bytes' => 0]]];
        yield 'too many bytes' => [['limits' => ['max_bytes' => 1048577]]];
        yield 'no depth' => [['limits' => ['max_depth' => 0]]];
        yield 'too deep' => [['limits' => ['max_depth' => 65]]];
        yield 'no node' => [['limits' => ['max_nodes' => 0]]];
        yield 'too many nodes' => [['limits' => ['max_nodes' => 10001]]];
        yield 'no evaluation' => [['limits' => ['max_evaluations' => 0]]];
        yield 'too many evaluations' => [['limits' => ['max_evaluations' => 100001]]];
        yield 'no rule per request' => [['rules_per_request' => 0]];
        yield 'too many rules per request' => [['rules_per_request' => 100001]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalid')]
    public function testValuesOutOfBoundsAreRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
    }

    public function testTheLowestBoundsAreAccepted(): void
    {
        $container = $this->load([['limits' => ['max_bytes' => 1, 'max_depth' => 1, 'max_nodes' => 1, 'max_evaluations' => 1], 'rules_per_request' => 1]]);

        self::assertSame([1, 1, 1, 1], $container->getDefinition('phil_rules.limits')->getArguments());
        self::assertSame(1, $container->getDefinition(RuleBook::class)->getArgument(4));
    }

    public function testTheHighestBoundsAreAccepted(): void
    {
        $container = $this->load([['scopes' => [str_repeat('a', 64)], 'limits' => ['max_bytes' => 1048576, 'max_depth' => 64, 'max_nodes' => 10000, 'max_evaluations' => 100000], 'rules_per_request' => 100000]]);

        self::assertSame([1048576, 64, 10000, 100000], $container->getDefinition('phil_rules.limits')->getArguments());
    }

    public function testEachScopeGetsTheTypesTaggedForIt(): void
    {
        $container = $this->compiled(['scopes' => ['course.access', 'commerce.price']], static function (ContainerBuilder $container): void {
            $container->register(LessonCompleted::class, LessonCompleted::class)->addTag(RulesServices::CONDITION_TYPE_TAG, ['scope' => 'course.access']);
            $container->register(CartTotal::class, CartTotal::class)->addTag(RulesServices::CONDITION_TYPE_TAG, ['scope' => 'commerce.price'])->addTag(RulesServices::CONDITION_TYPE_TAG, ['scope' => 'course.access']);
        });
        $scopes = $container->get(RuleScopes::class);
        self::assertInstanceOf(RuleScopes::class, $scopes);

        self::assertSame(['commerce.price', 'course.access'], $scopes->names());
        self::assertTrue($scopes->types('course.access')->has('lesson.completed'));
        self::assertTrue($scopes->types('course.access')->has('cart.total'));
        self::assertTrue($scopes->types('course.access')->has('fact.equals'));
        self::assertFalse($scopes->types('commerce.price')->has('lesson.completed'));
        self::assertTrue($scopes->types('commerce.price')->has('cart.total'));
        self::assertSame(1024, $scopes->limits->maxBytes);
    }

    public function testATagWithoutScopeServesEveryScope(): void
    {
        $container = $this->compiled(['scopes' => ['course.access', 'commerce.price'], 'built_in' => false], static function (ContainerBuilder $container): void {
            $container->register(CartTotal::class, CartTotal::class)->addTag(RulesServices::CONDITION_TYPE_TAG)->addTag(RulesServices::CONDITION_TYPE_TAG, ['scope' => 'course.access']);
        });
        $scopes = $container->get(RuleScopes::class);
        self::assertInstanceOf(RuleScopes::class, $scopes);

        self::assertSame(['cart.total'], $scopes->types('course.access')->names());
        self::assertSame(['cart.total'], $scopes->types('commerce.price')->names());
    }

    public function testTheAttributeTagsForItsScopes(): void
    {
        $container = $this->compiled(['scopes' => ['course.access', 'commerce.price']], static function (ContainerBuilder $container): void {
            $container->register(LessonCompleted::class, LessonCompleted::class)->setAutoconfigured(true);
        });
        $scopes = $container->get(RuleScopes::class);
        self::assertInstanceOf(RuleScopes::class, $scopes);

        self::assertTrue($scopes->types('course.access')->has('lesson.completed'));
        self::assertFalse($scopes->types('commerce.price')->has('lesson.completed'));
    }

    public function testTheAttributeWithoutScopesTagsForEveryScope(): void
    {
        $container = new ContainerBuilder();
        $this->extension()->load([['scopes' => ['a', 'b']]], $container);
        $configurators = $container->getAttributeAutoconfigurators()[AsConditionType::class] ?? [];
        self::assertCount(1, $configurators);

        $definition = new ChildDefinition('');
        $configurators[0]($definition, new AsConditionType());
        self::assertSame([[]], $definition->getTag(RulesServices::CONDITION_TYPE_TAG));

        $definition = new ChildDefinition('');
        $configurators[0]($definition, new AsConditionType(['a', 'b']));
        self::assertSame([['scope' => 'a'], ['scope' => 'b']], $definition->getTag(RulesServices::CONDITION_TYPE_TAG));
    }

    public function testATagForAnUndeclaredScopeStopsTheCompilation(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The condition type "'.CartTotal::class.'" is tagged for the scope "course", which phil_rules.scopes does not declare.');

        $this->compiled(['scopes' => ['course.access']], static function (ContainerBuilder $container): void {
            $container->register(CartTotal::class, CartTotal::class)->addTag(RulesServices::CONDITION_TYPE_TAG, ['scope' => 'course']);
        });
    }

    public function testATagAfterAnUntargetedOneIsStillChecked(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('tagged for the scope "course"');

        $this->compiled(['scopes' => ['course.access']], static function (ContainerBuilder $container): void {
            $container->register(CartTotal::class, CartTotal::class)->addTag(RulesServices::CONDITION_TYPE_TAG)->addTag(RulesServices::CONDITION_TYPE_TAG, ['scope' => 'course']);
        });
    }

    public function testTheBuiltInFlagIsReadAsABoolean(): void
    {
        $container = $this->compiled(['scopes' => ['a']], static function (ContainerBuilder $container): void {
            $container->setParameter(RulesServices::BUILT_IN_PARAMETER, null);
        });
        $scopes = $container->get(RuleScopes::class);
        self::assertInstanceOf(RuleScopes::class, $scopes);

        self::assertFalse($scopes->types('a')->has('fact.equals'));
    }

    public function testATagWhoseScopeIsNotTextStopsTheCompilation(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('tagged for the scope "int"');

        $this->compiled(['scopes' => ['course.access']], static function (ContainerBuilder $container): void {
            $container->register(CartTotal::class, CartTotal::class)->addTag(RulesServices::CONDITION_TYPE_TAG, ['scope' => 3]);
        });
    }

    public function testThePassLeavesAContainerWithoutTheBundleAlone(): void
    {
        $container = new ContainerBuilder();
        new ConditionTypesPass()->process($container);

        self::assertFalse($container->hasParameter(RulesServices::SCOPES_PARAMETER));
        self::assertFalse($container->hasDefinition(RuleScopes::class));
    }

    public function testTheFactProvidersAreAutoconfigured(): void
    {
        $container = $this->load([]);

        self::assertArrayHasKey(FactProviderInterface::class, $container->getAutoconfiguredInstanceof());
        self::assertTrue($container->getAutoconfiguredInstanceof()[FactProviderInterface::class]->hasTag(RulesServices::FACT_PROVIDER_TAG));
    }

    public function testWithoutAStoreWhatReadsTheStoredRulesIsRemoved(): void
    {
        $container = $this->compiled(['scopes' => ['a'], 'storage' => false]);

        self::assertFalse($container->has(RuleBook::class));
        self::assertFalse($container->has(RuleVoter::class));
        self::assertFalse($container->has(ListRulesCommand::class));
        self::assertTrue($container->has(RuleScopes::class));
    }

    public function testTheDoctrineStoreIsKeptWithTheEntityManager(): void
    {
        $container = $this->load([['scopes' => ['a']]]);
        $container->register('doctrine.orm.entity_manager', stdClass::class);

        new PhilRulesBundle()->process($container);

        self::assertTrue($container->hasDefinition(DoctrineNamedRuleRepository::class));
        self::assertTrue($container->hasAlias(NamedRuleRepositoryInterface::class));
        self::assertTrue($container->hasDefinition(RuleBook::class));
    }

    public function testTheDoctrineStoreIsDroppedWithoutTheEntityManager(): void
    {
        $container = $this->load([['scopes' => ['a']]]);

        new PhilRulesBundle()->process($container);

        self::assertFalse($container->hasDefinition(DoctrineNamedRuleRepository::class));
        self::assertFalse($container->hasAlias(NamedRuleRepositoryInterface::class));
    }

    public function testWithoutDoctrineBundleTheDoctrineStoreIsRemoved(): void
    {
        $container = $this->compiled(['scopes' => ['a']]);

        self::assertFalse($container->has(DoctrineNamedRuleRepository::class));
        self::assertFalse($container->has(NamedRuleRepositoryInterface::class));
        self::assertFalse($container->has(RuleBook::class));
    }

    public function testAStoreOfTheApplicationIsKept(): void
    {
        $container = $this->compiled(['scopes' => ['a']], static function (ContainerBuilder $container): void {
            $container->register(InMemoryNamedRules::class, InMemoryNamedRules::class);
            $container->setAlias(NamedRuleRepositoryInterface::class, InMemoryNamedRules::class)->setPublic(true);
        });

        self::assertInstanceOf(InMemoryNamedRules::class, $container->get(NamedRuleRepositoryInterface::class));
        self::assertInstanceOf(RuleBook::class, $container->get(RuleBook::class));
    }

    public function testTheRegistryOfAScope(): void
    {
        self::assertSame(ConditionTypes::builtIn()->with(new CartTotal())->names(), RulesServices::conditionTypes(true, [new CartTotal()])->names());
        self::assertSame(['cart.total'], RulesServices::conditionTypes(false, [new CartTotal()])->names());
    }

    public function testTheDoctrineMappingIsPrepended(): void
    {
        $container = $this->prepended([]);

        self::assertSame([['orm' => ['mappings' => ['PhilRulesBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => \dirname(__DIR__, 2).'/src/Domain/Model',
            'prefix' => 'Phil\RulesBundle\Domain\Model',
        ]]]]], $container->getExtensionConfig('doctrine'));
    }

    public function testTheMappingIsPrependedWhateverTheOtherOptions(): void
    {
        self::assertCount(1, $this->prepended([['scopes' => ['a']]])->getExtensionConfig('doctrine'));
    }

    public function testNoMappingWithoutStorage(): void
    {
        self::assertSame([], $this->prepended([['scopes' => ['a']], ['storage' => false]])->getExtensionConfig('doctrine'));
    }

    public function testNoMappingWithoutDoctrine(): void
    {
        $container = new ContainerBuilder();
        $extension = $this->extension();
        $this->assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([], $container->getExtensionConfig('doctrine'));
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function prepended(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new class extends Extension {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return 'doctrine';
            }
        });

        foreach ($configs as $config) {
            $container->prependExtensionConfig('phil_rules', $config);
        }

        $extension = $this->extension();
        Assert::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        return $container;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function compiled(array $config, ?Closure $services = null): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register('clock', MockClock::class);
        $this->extension()->load([$config + ['limits' => ['max_bytes' => 1024]]], $container);

        if ($services instanceof Closure) {
            $services($container);
        }

        new PhilRulesBundle()->build($container);
        $container->compile(true);

        return $container;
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
        $extension = new PhilRulesBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
