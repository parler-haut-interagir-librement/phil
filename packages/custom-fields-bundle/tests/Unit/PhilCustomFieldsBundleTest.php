<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Tests\Unit;

use Phil\CustomFields\JsonCodec;
use Phil\CustomFields\PermissionCheckerInterface;
use Phil\CustomFields\Validator;
use Phil\CustomFieldsBundle\Application\Contract\SchemaSourceInterface;
use Phil\CustomFieldsBundle\Application\Exposures;
use Phil\CustomFieldsBundle\Application\FieldValues;
use Phil\CustomFieldsBundle\Application\Schemas;
use Phil\CustomFieldsBundle\Infrastructure\Console\LintSchemasCommand;
use Phil\CustomFieldsBundle\Infrastructure\Form\CustomFieldsType;
use Phil\CustomFieldsBundle\Infrastructure\Schema\JsonFileSchemaSource;
use Phil\CustomFieldsBundle\Infrastructure\Security\SecurityPermissions;
use Phil\CustomFieldsBundle\Infrastructure\Twig\CustomFieldsExtension;
use Phil\CustomFieldsBundle\PhilCustomFieldsBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilCustomFieldsBundle::class)]
final class PhilCustomFieldsBundleTest extends TestCase
{
    public function testTheAlias(): void
    {
        self::assertSame('phil_custom_fields', $this->extension()->getAlias());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertSame([], $container->getDefinition(JsonFileSchemaSource::class)->getArgument(0));
        self::assertSame(JsonCodec::DEFAULT_MAX_BYTES, $container->getDefinition(JsonFileSchemaSource::class)->getArgument(2));
        self::assertSame([JsonCodec::DEFAULT_MAX_BYTES], $container->getDefinition(JsonCodec::class)->getArguments());
        self::assertSame([Validator::DEFAULT_MAX_RELATED], $container->getDefinition(Validator::class)->getArguments());
        self::assertSame('ROLE_ADMIN', $container->getDefinition(Exposures::class)->getArgument(1));
    }

    public function testTheServices(): void
    {
        $container = $this->load([[
            'schemas' => ['course' => ['fields' => '/srv/course.json', 'kits' => '/srv/course.kits.json'], 'learner' => ['fields' => '/srv/learner.json']],
            'staff_permission' => null,
            'max_definition_bytes' => 1000,
            'max_related' => 50,
        ]]);

        self::assertSame([['course' => ['fields' => '/srv/course.json', 'kits' => '/srv/course.kits.json'], 'learner' => ['fields' => '/srv/learner.json', 'kits' => null]], 1000], [$container->getDefinition(JsonFileSchemaSource::class)->getArgument(0), $container->getDefinition(JsonFileSchemaSource::class)->getArgument(2)]);
        self::assertSame(JsonCodec::class, $this->id($container->getDefinition(JsonFileSchemaSource::class)->getArgument(1)));
        self::assertTrue($container->getDefinition(JsonFileSchemaSource::class)->hasTag(PhilCustomFieldsBundle::SOURCE_TAG));
        self::assertSame([1000], $container->getDefinition(JsonCodec::class)->getArguments());
        self::assertSame([50], $container->getDefinition(Validator::class)->getArguments());

        $sources = $container->getDefinition(Schemas::class)->getArgument(0);
        self::assertInstanceOf(TaggedIteratorArgument::class, $sources);
        self::assertSame(PhilCustomFieldsBundle::SOURCE_TAG, $sources->getTag());
        self::assertSame([['method' => 'reset']], $container->getDefinition(Schemas::class)->getTag('kernel.reset'));
        self::assertSame([PhilCustomFieldsBundle::SOURCE_TAG => [[]]], $container->getAutoconfiguredInstanceof()[SchemaSourceInterface::class]->getTags());

        $security = $container->getDefinition(SecurityPermissions::class)->getArgument(0);
        self::assertInstanceOf(Reference::class, $security);
        self::assertSame(['security.authorization_checker', ContainerInterface::NULL_ON_INVALID_REFERENCE], [(string) $security, $security->getInvalidBehavior()]);
        self::assertSame(SecurityPermissions::class, (string) $container->getAlias(PermissionCheckerInterface::class));
        self::assertSame([PermissionCheckerInterface::class, null], [$this->id($container->getDefinition(Exposures::class)->getArgument(0)), $container->getDefinition(Exposures::class)->getArgument(1)]);
        self::assertSame([Validator::class, Exposures::class], array_map($this->id(...), $container->getDefinition(FieldValues::class)->getArguments()));

        $form = $container->getDefinition(CustomFieldsType::class);
        self::assertTrue($form->hasTag('form.type'));
        self::assertSame([Schemas::class, FieldValues::class, Exposures::class, 'translator'], array_map($this->id(...), $form->getArguments()));
        $translator = $form->getArgument(3);
        self::assertInstanceOf(Reference::class, $translator);
        self::assertSame(ContainerInterface::NULL_ON_INVALID_REFERENCE, $translator->getInvalidBehavior());

        $twig = $container->getDefinition(CustomFieldsExtension::class);
        self::assertSame([true, true], [$twig->hasTag('twig.attribute_extension'), $twig->hasTag('twig.runtime')]);
        self::assertSame([Schemas::class, FieldValues::class], array_map($this->id(...), $twig->getArguments()));

        $command = $container->getDefinition(LintSchemasCommand::class);
        self::assertTrue($command->hasTag('console.command'));
        self::assertSame([Schemas::class], array_map($this->id(...), $command->getArguments()));
    }

    public function testTheFormThemeIsGivenToTwig(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension($this->extension());
        $this->prepend($container);
        self::assertSame([], $container->getExtensionConfig('twig'));

        $twig = new class implements ExtensionInterface {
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
                return 'twig';
            }
        };
        $container->registerExtension($twig);
        $this->prepend($container);
        self::assertSame([['form_themes' => [PhilCustomFieldsBundle::FORM_THEME]]], $container->getExtensionConfig('twig'));
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refused')]
    public function testARefusedConfiguration(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([$config]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refused(): iterable
    {
        yield 'a schema name in capitals' => [['schemas' => ['Course' => ['fields' => '/srv/a.json']]], 'A schema name is lowercase letters'];
        yield 'a schema name from a digit' => [['schemas' => ['course' => ['fields' => '/a.json'], '1x' => ['fields' => '/srv/a.json']]], 'A schema name is lowercase letters'];
        yield 'a schema without its fields' => [['schemas' => ['course' => ['kits' => '/srv/a.json']]], 'fields'];
        yield 'empty fields' => [['schemas' => ['course' => ['fields' => '']]], 'fields'];
        yield 'a definition too small' => [['max_definition_bytes' => 63], 'max_definition_bytes'];
        yield 'a definition too large' => [['max_definition_bytes' => 64_000_001], 'max_definition_bytes'];
        yield 'no related record' => [['max_related' => 0], 'max_related'];
        yield 'too many related records' => [['max_related' => 1_000_001], 'max_related'];
    }

    public function testTheBoundsAreAccepted(): void
    {
        self::assertSame([64], $this->load([['max_definition_bytes' => 64, 'max_related' => 1]])->getDefinition(JsonCodec::class)->getArguments());
        self::assertSame([1_000_000], $this->load([['max_definition_bytes' => 64_000_000, 'max_related' => 1_000_000]])->getDefinition(Validator::class)->getArguments());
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

    private function id(mixed $reference): string
    {
        self::assertInstanceOf(Reference::class, $reference);

        return (string) $reference;
    }

    private function prepend(ContainerBuilder $container): void
    {
        $extension = $container->getExtension('phil_custom_fields');
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilCustomFieldsBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
