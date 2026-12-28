<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Unit;

use Phil\MentoringBundle\Application\Mentoring;
use Phil\MentoringBundle\Domain\Contract\MeetingRepositoryInterface;
use Phil\MentoringBundle\Domain\Contract\MentorshipRepositoryInterface;
use Phil\MentoringBundle\Domain\Contract\NoteRepositoryInterface;
use Phil\MentoringBundle\Domain\Contract\ProfileRepositoryInterface;
use Phil\MentoringBundle\Domain\Contract\ProgramRepositoryInterface;
use Phil\MentoringBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineMeetingRepository;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineMentorshipRepository;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineNoteRepository;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineProfileRepository;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineProgramRepository;
use Phil\MentoringBundle\Infrastructure\Privacy\MentoringPrivacy;
use Phil\MentoringBundle\PhilMentoringBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilMentoringBundle::class)]
final class PhilMentoringBundleTest extends TestCase
{
    public function testTheServicesAreRegistered(): void
    {
        $container = $this->load([['max_mentees' => 3, 'max_suggestions' => 7]]);

        self::assertSame('phil_mentoring', $this->extension()->getAlias());
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
        self::assertSame(['service_container', DoctrineProgramRepository::class, DoctrineProfileRepository::class, DoctrineMentorshipRepository::class, DoctrineMeetingRepository::class, DoctrineNoteRepository::class, BinaryKeysListener::class, MentoringPrivacy::class, Mentoring::class], array_keys($container->getDefinitions()));
        self::assertSame([
            ProgramRepositoryInterface::class => DoctrineProgramRepository::class,
            ProfileRepositoryInterface::class => DoctrineProfileRepository::class,
            MentorshipRepositoryInterface::class => DoctrineMentorshipRepository::class,
            MeetingRepositoryInterface::class => DoctrineMeetingRepository::class,
            NoteRepositoryInterface::class => DoctrineNoteRepository::class,
        ], PhilMentoringBundle::REPOSITORIES);

        foreach (PhilMentoringBundle::REPOSITORIES as $port => $adapter) {
            self::assertEquals([new Reference('doctrine.orm.entity_manager')], $container->getDefinition($adapter)->getArguments());
            self::assertSame($adapter, (string) $container->getAlias($port));
            self::assertTrue($container->getAlias($port)->isPublic());
        }

        self::assertEquals([
            new Reference(ProgramRepositoryInterface::class),
            new Reference(ProfileRepositoryInterface::class),
            new Reference(MentorshipRepositoryInterface::class),
            new Reference(MeetingRepositoryInterface::class),
            new Reference(NoteRepositoryInterface::class),
            new Reference('clock'),
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            3,
            7,
        ], $container->getDefinition(Mentoring::class)->getArguments());
        self::assertTrue($container->getDefinition(Mentoring::class)->isPublic());
    }

    public function testThePrivacyPartIsRegisteredWithItsTags(): void
    {
        $privacy = $this->load([])->getDefinition(MentoringPrivacy::class);

        self::assertEquals([new Reference(Mentoring::class)], $privacy->getArguments());
        self::assertSame(['phil_privacy.exporter' => [[]], 'phil_privacy.eraser' => [[]]], $privacy->getTags());
    }

    public function testTheDefaultsAndTheBounds(): void
    {
        self::assertSame([5, 10], \array_slice($this->load([])->getDefinition(Mentoring::class)->getArguments(), 7));
        self::assertSame([1, 1], \array_slice($this->load([['max_mentees' => 1, 'max_suggestions' => 1]])->getDefinition(Mentoring::class)->getArguments(), 7));
        self::assertSame([100, 50], \array_slice($this->load([['max_mentees' => 100, 'max_suggestions' => 50]])->getDefinition(Mentoring::class)->getArguments(), 7));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function badOptions(): iterable
    {
        yield 'no mentee' => [['max_mentees' => 0]];
        yield 'too many mentees' => [['max_mentees' => 101]];
        yield 'no suggestion' => [['max_suggestions' => 0]];
        yield 'too many suggestions' => [['max_suggestions' => 51]];
        yield 'an unknown option' => [['enabled' => true]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('badOptions')]
    public function testAnOptionOutOfBoundsIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
    }

    public function testTheEntitiesAreMappedWhenDoctrineIsThere(): void
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $without = new ContainerBuilder();
        $extension->prepend($without);
        self::assertSame([], $without->getExtensionConfig('doctrine'));

        $with = new ContainerBuilder();
        $with->registerExtension(new class implements ExtensionInterface {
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
        });
        $extension->prepend($with);

        self::assertSame([['orm' => ['mappings' => ['PhilMentoringBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => \dirname(__DIR__, 2).'/src/Domain/Model',
            'prefix' => 'Phil\MentoringBundle\Domain\Model',
        ]]]]], $with->getExtensionConfig('doctrine'));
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
        $extension = new PhilMentoringBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
