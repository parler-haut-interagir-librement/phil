<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Unit;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\ContractsBundle\Application\Contracts;
use Phil\ContractsBundle\Application\FollowUp;
use Phil\ContractsBundle\Domain\Contract\ContractRepository;
use Phil\ContractsBundle\Domain\Exception\ContractRefused;
use Phil\ContractsBundle\Domain\Template\TemplateCatalog;
use Phil\ContractsBundle\Infrastructure\Console\FollowUpCommand;
use Phil\ContractsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ContractsBundle\Infrastructure\Doctrine\DoctrineContractRepository;
use Phil\ContractsBundle\Infrastructure\Privacy\ContractPrivacy;
use Phil\ContractsBundle\PhilContractsBundle;
use Phil\PrivacyBundle\PhilPrivacyBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilContractsBundle::class)]
final class PhilContractsBundleTest extends TestCase
{
    private const array WITH_DOCTRINE = ['DoctrineBundle' => DoctrineBundle::class];

    private const array NDA = ['title' => 'NDA', 'body' => '{{ a }} keeps it.', 'signers' => ['client', 'provider']];

    public function testTheAlias(): void
    {
        self::assertSame('phil_contracts', $this->extension()->getAlias());
    }

    public function testWithoutDoctrineNothingIsRegistered(): void
    {
        $container = $this->load([['templates' => ['nda' => self::NDA]]], []);

        self::assertFalse($container->hasDefinition(Contracts::class));
        self::assertFalse($container->hasDefinition(TemplateCatalog::class));
    }

    public function testWithDoctrineTheServicesAreRegistered(): void
    {
        $container = $this->load([['signing_days' => 10, 'reminders' => ['every_days' => 3, 'ending_days' => 60, 'batch' => 50], 'templates' => ['nda' => self::NDA]]]);

        foreach ([TemplateCatalog::class, Contracts::class, FollowUp::class] as $public) {
            self::assertTrue($container->getDefinition($public)->isPublic(), $public);
        }

        self::assertSame(DoctrineContractRepository::class, (string) $container->getAlias(ContractRepository::class));
        self::assertTrue($container->getAlias(ContractRepository::class)->isPublic());
        self::assertEquals([new Reference('doctrine.orm.entity_manager')], $container->getDefinition(DoctrineContractRepository::class)->getArguments());
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
        $catalog = $container->getDefinition(TemplateCatalog::class)->getArguments();
        self::assertIsArray($catalog[0]);
        self::assertSame(['nda'], array_keys($catalog[0]));
        self::assertSame(10, $catalog[1]);
        self::assertEquals(
            [new Reference(ContractRepository::class), new Reference(TemplateCatalog::class), new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE)],
            $container->getDefinition(Contracts::class)->getArguments(),
        );
        self::assertEquals(
            [new Reference(ContractRepository::class), new Reference(Contracts::class), new Reference('event_dispatcher'), 3, 60, 50],
            $container->getDefinition(FollowUp::class)->getArguments(),
        );
        self::assertTrue($container->getDefinition(FollowUpCommand::class)->hasTag('console.command'));
        self::assertEquals([new Reference(FollowUp::class), new Reference('clock'), new Reference('doctrine.orm.entity_manager')], $container->getDefinition(FollowUpCommand::class)->getArguments());
        self::assertFalse($container->hasDefinition(ContractPrivacy::class));
        self::assertInstanceOf(TemplateCatalog::class, $container->get(TemplateCatalog::class));
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertSame([[], 30], $container->getDefinition(TemplateCatalog::class)->getArguments());
        self::assertSame([7, 30, 500], \array_slice($container->getDefinition(FollowUp::class)->getArguments(), 3));
    }

    public function testATemplatesDefaults(): void
    {
        $templates = $this->load([['templates' => ['nda' => self::NDA]]])->getDefinition(TemplateCatalog::class)->getArgument(0);
        self::assertIsArray($templates);
        $template = $templates['nda'];

        self::assertSame(['title' => 'NDA', 'body' => '{{ a }} keeps it.', 'signers' => ['client', 'provider'], 'version' => 1, 'format' => 'text', 'order' => 'sequential', 'signing_days' => null, 'term_months' => null], $template);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function boundaries(): iterable
    {
        yield 'a day to sign' => [['signing_days' => 1]];
        yield 'a leap year to sign' => [['signing_days' => 366]];
        yield 'a reminder every day' => [['reminders' => ['every_days' => 1]]];
        yield 'a reminder every leap year' => [['reminders' => ['every_days' => 366]]];
        yield 'an ending told the day before' => [['reminders' => ['ending_days' => 1]]];
        yield 'an ending told a leap year before' => [['reminders' => ['ending_days' => 366]]];
        yield 'one at a time' => [['reminders' => ['batch' => 1]]];
        yield 'ten thousand at a time' => [['reminders' => ['batch' => 10000]]];
        yield 'a text template signed in order' => [['templates' => ['nda' => [...self::NDA, 'format' => 'text', 'order' => 'sequential']]]];
        yield 'an HTML template signed at once' => [['templates' => ['nda' => [...self::NDA, 'format' => 'html', 'order' => 'parallel']]]];
        yield 'a Markdown template' => [['templates' => ['nda' => [...self::NDA, 'format' => 'markdown']]]];
        yield 'a template of a day to sign and a month' => [['templates' => ['nda' => [...self::NDA, 'signing_days' => 1, 'term_months' => 1]]]];
        yield 'a template of a leap year to sign and ten years' => [['templates' => ['nda' => [...self::NDA, 'signing_days' => 366, 'term_months' => 120, 'version' => 1]]]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('boundaries')]
    public function testTheBoundariesAreAccepted(array $config): void
    {
        self::assertTrue($this->load([$config])->hasDefinition(Contracts::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function beyondTheBoundaries(): iterable
    {
        yield 'no day to sign' => [['signing_days' => 0]];
        yield 'over a leap year to sign' => [['signing_days' => 367]];
        yield 'a reminder every no day' => [['reminders' => ['every_days' => 0]]];
        yield 'a reminder beyond a leap year' => [['reminders' => ['every_days' => 367]]];
        yield 'an ending told on the day' => [['reminders' => ['ending_days' => 0]]];
        yield 'an ending told beyond a leap year' => [['reminders' => ['ending_days' => 367]]];
        yield 'none at a time' => [['reminders' => ['batch' => 0]]];
        yield 'beyond ten thousand at a time' => [['reminders' => ['batch' => 10001]]];
        yield 'a version 0' => [['templates' => ['nda' => [...self::NDA, 'version' => 0]]]];
        yield 'no title' => [['templates' => ['nda' => ['body' => 'b', 'signers' => ['a']]]]];
        yield 'an empty title' => [['templates' => ['nda' => [...self::NDA, 'title' => '']]]];
        yield 'no body' => [['templates' => ['nda' => ['title' => 't', 'signers' => ['a']]]]];
        yield 'an empty body' => [['templates' => ['nda' => [...self::NDA, 'body' => '']]]];
        yield 'no signers' => [['templates' => ['nda' => ['title' => 't', 'body' => 'b']]]];
        yield 'an empty list of signers' => [['templates' => ['nda' => [...self::NDA, 'signers' => []]]]];
        yield 'an empty signer' => [['templates' => ['nda' => [...self::NDA, 'signers' => ['']]]]];
        yield 'an unknown format' => [['templates' => ['nda' => [...self::NDA, 'format' => 'pdf']]]];
        yield 'an unknown order' => [['templates' => ['nda' => [...self::NDA, 'order' => 'random']]]];
        yield 'a template of no day to sign' => [['templates' => ['nda' => [...self::NDA, 'signing_days' => 0]]]];
        yield 'a template of over a leap year to sign' => [['templates' => ['nda' => [...self::NDA, 'signing_days' => 367]]]];
        yield 'a term of no month' => [['templates' => ['nda' => [...self::NDA, 'term_months' => 0]]]];
        yield 'a term over ten years' => [['templates' => ['nda' => [...self::NDA, 'term_months' => 121]]]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('beyondTheBoundaries')]
    public function testBeyondTheBoundariesTheConfigurationIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
    }

    public function testAWrongTemplateFailsWhenTheContainerIsBuilt(): void
    {
        $this->expectException(ContractRefused::class);
        $this->expectExceptionMessageIsOrContains('The contract template "NDA" is invalid: its code is 1 to 64');

        $this->load([['templates' => ['NDA' => self::NDA]]], []);
    }

    public function testWithThePrivacyBundleTheContractsAreExported(): void
    {
        $container = $this->load([], [...self::WITH_DOCTRINE, 'PhilPrivacyBundle' => PhilPrivacyBundle::class]);

        self::assertTrue($container->getDefinition(ContractPrivacy::class)->hasTag('phil_privacy.exporter'));
        self::assertEquals([new Reference(ContractRepository::class)], $container->getDefinition(ContractPrivacy::class)->getArguments());
    }

    public function testDoctrineMapsTheDomainModels(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', self::WITH_DOCTRINE);
        $container->registerExtension($this->doctrine());

        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        /** @var list<array{orm: array{mappings: array<string, array{type: string, is_bundle: bool, dir: string, prefix: string}>}}> $config */
        $config = $container->getExtensionConfig('doctrine');
        $mapping = $config[0]['orm']['mappings']['PhilContractsBundle'];

        self::assertSame(['attribute', false, 'Phil\ContractsBundle\Domain\Model'], [$mapping['type'], $mapping['is_bundle'], $mapping['prefix']]);
        self::assertDirectoryExists($mapping['dir']);
        self::assertStringEndsWith('/src/Domain/Model', $mapping['dir']);
    }

    public function testWithoutDoctrineNothingIsMapped(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', []);
        $container->registerExtension($this->doctrine());

        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([], $container->getExtensionConfig('doctrine'));
    }

    public function testWithoutKernelBundlesNothingIsRegistered(): void
    {
        $container = new ContainerBuilder();
        $this->extension()->load([], $container);

        self::assertFalse($container->hasDefinition(Contracts::class));
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param array<string, string>      $bundles
     */
    private function load(array $configs, array $bundles = self::WITH_DOCTRINE): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilContractsBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }

    private function doctrine(): ExtensionInterface
    {
        return new class implements ExtensionInterface {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getNamespace(): string
            {
                return '';
            }

            public function getXsdValidationBasePath(): false
            {
                return false;
            }

            public function getAlias(): string
            {
                return 'doctrine';
            }
        };
    }
}
