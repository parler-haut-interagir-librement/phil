<?php

declare(strict_types=1);

namespace Phil\IdeasBundle;

use LogicException;
use Override;
use Phil\IdeasBundle\Application\Consultations;
use Phil\IdeasBundle\Application\Contract\BoardRulesInterface;
use Phil\IdeasBundle\Application\Contract\ConsultationPollsInterface;
use Phil\IdeasBundle\Application\Contract\IdeasPolicyInterface;
use Phil\IdeasBundle\Application\IdeaBox;
use Phil\IdeasBundle\Application\IdeaPages;
use Phil\IdeasBundle\Application\Ideas;
use Phil\IdeasBundle\Application\IdeasMaintenance;
use Phil\IdeasBundle\Application\Merges;
use Phil\IdeasBundle\Application\Statuses;
use Phil\IdeasBundle\Application\Supports;
use Phil\IdeasBundle\Domain\Contract\IdeaRepositoryInterface;
use Phil\IdeasBundle\Infrastructure\Console\MaintainCommand;
use Phil\IdeasBundle\Infrastructure\Defaults\ConfiguredBoardRules;
use Phil\IdeasBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\IdeasBundle\Infrastructure\Doctrine\DoctrineIdeaRepository;
use Phil\IdeasBundle\Infrastructure\Memory\InMemoryIdeaRepository;
use Phil\IdeasBundle\Infrastructure\Policy\OpenIdeasPolicy;
use Phil\IdeasBundle\Integration\Poll\PollBundleConsultations;
use Phil\IdeasBundle\Integration\Privacy\IdeasPrivacy;
use Phil\PollBundle\Application\Polls;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\Ranking\Ranker;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * An idea box in a Symfony application: ideas by board, supports with an optional budget, public statuses whose
 * reason becomes the official response, a response threshold, merged duplicates, the Hot key of phil/ranking, the
 * roadmap, consultations by phil/poll-bundle when they are turned on, and the command `phil:ideas:maintain`.
 *
 * ```yaml
 * phil_ideas:
 *     moderators: [product-team]
 *     support_budget: 10
 *     response_threshold: 100
 *     consultations:
 *         enabled: true
 * ```
 */
final class PhilIdeasBundle extends AbstractBundle
{
    /** The tags phil/privacy-bundle gathers its exporters and erasers by. */
    public const string EXPORTER_TAG = 'phil_privacy.exporter';

    public const string ERASER_TAG = 'phil_privacy.eraser';

    #[Override]
    protected string $extensionAlias = 'phil_ideas';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $children = $definition->rootNode()->children();
        $children
            ->booleanNode('enabled')
                ->info("Registers the bundle's services.")
                ->defaultTrue()
            ->end()
            ->enumNode('store')
                ->info('Where the ideas are kept: "doctrine", or "memory" for tests.')
                ->values(['doctrine', 'memory'])
                ->defaultValue('doctrine')
            ->end()
            ->scalarNode('entity_manager')
                ->info('The Doctrine entity manager of the tables.')
                ->cannotBeEmpty()
                ->defaultValue('default')
            ->end()
            ->scalarNode('policy')
                ->info('The service, an IdeasPolicyInterface, that decides who submits, supports and moderates; when null, every member submits and supports, and the moderators below moderate.')
                ->defaultNull()
            ->end()
            ->arrayNode('moderators')
                ->info('The members who moderate every board when no policy is named.')
                ->scalarPrototype()->cannotBeEmpty()->end()
            ->end()
            ->arrayNode('board_moderators')
                ->info('The members who moderate a board, by board key, when no policy is named.')
                ->useAttributeAsKey('board')
                ->arrayPrototype()
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
            ->end()
            ->scalarNode('ranker')
                ->info('The service, a Phil\Ranking\Ranker, that computes the Hot key; one with the default policy when null.')
                ->defaultNull()
            ->end()
            ->scalarNode('board_rules')
                ->info('The service, a BoardRulesInterface, that gives the budget and the threshold of each board; when null, the numbers below.')
                ->defaultNull()
            ->end();
        $this->numbers($children);
        $children
            ->arrayNode('boards')
                ->info('The numbers of some boards, by board key, in place of those above.')
                ->useAttributeAsKey('board')
                ->arrayPrototype()
                    ->children()
                        ->integerNode('support_budget')
                            ->info('The supports a member may have active on the board; null for no limit.')
                            ->min(1)
                            ->max(BoardRulesInterface::MAX_BUDGET)
                        ->end()
                        ->integerNode('response_threshold')
                            ->info('The supports after which an idea of the board awaits a response; null for none.')
                            ->min(1)
                            ->max(BoardRulesInterface::MAX_THRESHOLD)
                        ->end()
                    ->end()
                ->end()
            ->end()
            ->arrayNode('consultations')
                ->info('Consultations: a choice among ideas by a poll.')
                ->canBeEnabled()
                ->children()
                    ->scalarNode('service')
                        ->info('The service, a ConsultationPollsInterface, that runs the polls; the adapter of phil/poll-bundle when null.')
                        ->defaultNull()
                    ->end()
                    ->scalarNode('member_kind')
                        ->info('The kind of resource the members are to phil/poll-bundle.')
                        ->cannotBeEmpty()
                        ->defaultValue('user')
                    ->end()
                ->end()
            ->end()
            ->scalarNode('stand_in')
                ->info('The member the ideas, updates and consultations of an erased account are given to.')
                ->cannotBeEmpty()
                ->defaultValue(IdeasMaintenance::STAND_IN)
            ->end()
        ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilIdeasBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\IdeasBundle\Domain\Model',
            ]]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, store: string, entity_manager: string, policy: ?string, moderators: list<string>, board_moderators: array<string, list<string>>, ranker: ?string, board_rules: ?string, support_budget: ?int, response_threshold: ?int, boards: array<string, array{support_budget?: ?int, response_threshold?: ?int}>, consultations: array{enabled: bool, service: ?string, member_kind: string}, stand_in: string} $config */
        $builder->setParameter('phil_ideas.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryIdeaRepository::class);
            $services->alias(IdeaRepositoryInterface::class, InMemoryIdeaRepository::class)->public();
        } else {
            $services->set(DoctrineIdeaRepository::class)->args([new Reference(\sprintf('doctrine.orm.%s_entity_manager', $config['entity_manager']))]);
            $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
            $services->alias(IdeaRepositoryInterface::class, DoctrineIdeaRepository::class)->public();
        }

        if (null === $config['policy']) {
            $services->set(OpenIdeasPolicy::class)->args([$config['moderators'], $config['board_moderators']]);
            $services->alias(IdeasPolicyInterface::class, OpenIdeasPolicy::class)->public();
        } else {
            $services->alias(IdeasPolicyInterface::class, $config['policy'])->public();
        }

        if (null === $config['board_rules']) {
            $services->set(ConfiguredBoardRules::class)->args([$config['support_budget'], $config['response_threshold'], $config['boards']]);
            $services->alias(BoardRulesInterface::class, ConfiguredBoardRules::class)->public();
        } else {
            $services->alias(BoardRulesInterface::class, $config['board_rules'])->public();
        }

        if (null === $config['ranker']) {
            $services->set('phil_ideas.ranker', Ranker::class);
        } else {
            $services->alias('phil_ideas.ranker', $config['ranker']);
        }

        $box = new Reference(IdeaBox::class);
        $clock = new Reference('phil_ideas.clock');
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        $services->set('phil_ideas.clock', Clock::class)->factory(Clock::get(...));
        $services->set(IdeaBox::class)->args([
            new Reference(IdeaRepositoryInterface::class),
            new Reference(IdeasPolicyInterface::class),
            new Reference(BoardRulesInterface::class),
            new Reference('phil_ideas.ranker'),
        ]);
        $services->set(Ideas::class)->args([$box, $clock, $events])->public();
        $services->set(Supports::class)->args([$box, $clock, $events])->public();
        $services->set(Statuses::class)->args([$box, $clock, $events])->public();
        $services->set(Merges::class)->args([$box, $clock, $events])->public();
        $services->set(IdeaPages::class)->args([$box])->public();
        $services->set(IdeasMaintenance::class)->args([$box, $clock, $events, $config['stand_in']])->public();

        if (interface_exists(PersonalDataEraser::class)) {
            $services->set(IdeasPrivacy::class)->args([new Reference(IdeasMaintenance::class)])->tag(self::EXPORTER_TAG)->tag(self::ERASER_TAG);
        }

        $consultations = $this->consultations($config['consultations'], $container);

        if (class_exists(Command::class)) {
            $services->set(MaintainCommand::class)
                ->args([new Reference(IdeasMaintenance::class), $consultations])
                ->tag('console.command', ['command' => MaintainCommand::NAME, 'description' => MaintainCommand::DESCRIPTION]);
        }
    }

    private function numbers(NodeBuilder $children): void
    {
        $children
            ->integerNode('support_budget')
                ->info('The supports a member may have active on a board at once, 1 to 1000; null for no limit.')
                ->defaultNull()
                ->min(1)
                ->max(BoardRulesInterface::MAX_BUDGET)
            ->end()
            ->integerNode('response_threshold')
                ->info('The supports after which an idea awaits an official response, 1 to 1,000,000; null for none.')
                ->defaultNull()
                ->min(1)
                ->max(BoardRulesInterface::MAX_THRESHOLD)
            ->end();
    }

    /**
     * Registers the consultations when they are on, and returns the reference of their service, or null.
     *
     * @param array{enabled: bool, service: ?string, member_kind: string} $consultations
     */
    private function consultations(array $consultations, ContainerConfigurator $container): ?Reference
    {
        if (!$consultations['enabled']) {
            return null;
        }

        $services = $container->services();

        if (null !== $consultations['service']) {
            $services->alias(ConsultationPollsInterface::class, $consultations['service'])->public();
        } elseif (class_exists(Polls::class)) {
            $services->set(PollBundleConsultations::class)->args([new Reference(Polls::class), $consultations['member_kind']]);
            $services->alias(ConsultationPollsInterface::class, PollBundleConsultations::class)->public();
        } else {
            throw new LogicException('phil_ideas.consultations needs phil/poll-bundle, or a service named in phil_ideas.consultations.service: composer require phil/poll-bundle.');
        }

        $services->set(Consultations::class)
            ->args([new Reference(IdeaBox::class), new Reference(ConsultationPollsInterface::class), new Reference('phil_ideas.clock'), new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->public();

        return new Reference(Consultations::class);
    }
}
