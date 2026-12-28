<?php

declare(strict_types=1);

namespace Phil\MentoringBundle;

use Override;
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
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Mentoring programs, the profiles declared in them and the mentorships that pair a mentor with a mentee: all in
 * Doctrine, and the `Mentoring` service that suggests, proposes, follows and closes them.
 *
 * ```yaml
 * phil_mentoring:
 *     max_mentees: 5
 *     max_suggestions: 10
 * ```
 */
final class PhilMentoringBundle extends AbstractBundle
{
    /** The tags phil/privacy-bundle gathers its exporters and erasers by. */
    public const string EXPORTER_TAG = 'phil_privacy.exporter';

    public const string ERASER_TAG = 'phil_privacy.eraser';

    /** Each Doctrine adapter, by the port it is the default of. */
    public const array REPOSITORIES = [
        ProgramRepositoryInterface::class => DoctrineProgramRepository::class,
        ProfileRepositoryInterface::class => DoctrineProfileRepository::class,
        MentorshipRepositoryInterface::class => DoctrineMentorshipRepository::class,
        MeetingRepositoryInterface::class => DoctrineMeetingRepository::class,
        NoteRepositoryInterface::class => DoctrineNoteRepository::class,
    ];

    #[Override]
    protected string $extensionAlias = 'phil_mentoring';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->integerNode('max_mentees')
                    ->info('The most mentorships a mentor holds at once: from 1 to 100.')
                    ->defaultValue(5)
                    ->min(1)
                    ->max(100)
                ->end()
                ->integerNode('max_suggestions')
                    ->info('The most mentors one suggestion returns: from 1 to 50.')
                    ->defaultValue(10)
                    ->min(1)
                    ->max(50)
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilMentoringBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\MentoringBundle\Domain\Model',
            ]]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{max_mentees: int, max_suggestions: int} $config */
        $services = $container->services();

        // Each adapter is the default of its port; the service reads the ports, so that an application that aliases
        // one to its own adapter is heard.
        foreach (self::REPOSITORIES as $port => $adapter) {
            $services->set($adapter)->args([new Reference('doctrine.orm.entity_manager')]);
            $services->alias($port, $adapter)->public();
        }

        $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);

        if (interface_exists(PersonalDataEraser::class)) {
            $services->set(MentoringPrivacy::class)->args([new Reference(Mentoring::class)])->tag(self::EXPORTER_TAG)->tag(self::ERASER_TAG);
        }

        $services->set(Mentoring::class)
            ->args([
                new Reference(ProgramRepositoryInterface::class),
                new Reference(ProfileRepositoryInterface::class),
                new Reference(MentorshipRepositoryInterface::class),
                new Reference(MeetingRepositoryInterface::class),
                new Reference(NoteRepositoryInterface::class),
                new Reference('clock'),
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                $config['max_mentees'],
                $config['max_suggestions'],
            ])
            ->public();
    }
}
