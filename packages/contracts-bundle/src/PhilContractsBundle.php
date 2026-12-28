<?php

declare(strict_types=1);

namespace Phil\ContractsBundle;

use Override;
use Phil\ContractsBundle\Application\ConfiguredTemplates;
use Phil\ContractsBundle\Application\Contracts;
use Phil\ContractsBundle\Application\FollowUp;
use Phil\ContractsBundle\Domain\Contract\ContractRepository;
use Phil\ContractsBundle\Domain\Template\TemplateCatalog;
use Phil\ContractsBundle\Infrastructure\Console\FollowUpCommand;
use Phil\ContractsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ContractsBundle\Infrastructure\Doctrine\DoctrineContractRepository;
use Phil\ContractsBundle\Infrastructure\Privacy\ContractPrivacy;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Contracts drafted from versioned templates, sent to their signers in order or all at once, signed by a link with
 * the hash of the document they saw, journalled, reminded, expired, terminated and renewed, each with a certificate of
 * completion.
 *
 * With DoctrineBundle, contracts, signers and journals are mapped and stored.
 *
 * ```yaml
 * phil_contracts:
 *     templates:
 *         service-agreement:
 *             version: 2
 *             title: Service agreement
 *             signers: [client, provider]
 *             term_months: 12
 *             body: |
 *                 {{ client }} hires {{ provider }} for {{ fee }} a month.
 * ```
 */
final class PhilContractsBundle extends AbstractBundle
{
    /** The tag of phil/privacy-bundle, named here since the bundle does not depend on it. */
    private const string PRIVACY_EXPORTER_TAG = 'phil_privacy.exporter';

    #[Override]
    protected string $extensionAlias = 'phil_contracts';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->integerNode('signing_days')->info('How many days the signers have to sign, from sending, unless a template says otherwise.')->defaultValue(30)->min(1)->max(366)->end()
                ->arrayNode('reminders')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('every_days')->info('How many days after their last link a signer who has not signed is sent a new one.')->defaultValue(7)->min(1)->max(366)->end()
                        ->integerNode('ending_days')->info('How many days before its end a contract in force is told it ends.')->defaultValue(30)->min(1)->max(366)->end()
                        ->integerNode('batch')->info('How many contracts or signers each step of one run handles at most.')->defaultValue(500)->min(1)->max(10000)->end()
                    ->end()
                ->end()
                ->arrayNode('templates')
                    ->info('The contract templates, by code: the current version of each.')
                    ->useAttributeAsKey('code')
                    ->arrayPrototype()
                        ->children()
                            ->integerNode('version')->info('Raised at each change of the text: a contract keeps the version it was drafted from.')->defaultValue(1)->min(1)->end()
                            ->scalarNode('title')->isRequired()->cannotBeEmpty()->end()
                            ->enumNode('format')->info('How a field is escaped into the body.')->values(['text', 'markdown', 'html'])->defaultValue('text')->end()
                            ->scalarNode('body')->info('The text, with its fields written {{ name }}.')->isRequired()->cannotBeEmpty()->end()
                            ->arrayNode('signers')
                                ->info('The roles that sign, in the order a sequential contract asks them.')
                                ->isRequired()
                                ->requiresAtLeastOneElement()
                                ->scalarPrototype()->cannotBeEmpty()->end()
                            ->end()
                            ->enumNode('order')->values(['sequential', 'parallel'])->defaultValue('sequential')->end()
                            ->integerNode('signing_days')->info('How many days the signers have to sign; signing_days of the bundle when null.')->defaultNull()->min(1)->max(366)->end()
                            ->integerNode('term_months')->info('How many months the contract lasts once signed; no end when null.')->defaultNull()->min(1)->max(120)->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$this->hasBundle($builder, 'DoctrineBundle')) {
            return;
        }

        $container->extension('doctrine', ['orm' => ['mappings' => ['PhilContractsBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => __DIR__.'/Domain/Model',
            'prefix' => 'Phil\ContractsBundle\Domain\Model',
        ]]]]);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{signing_days: int, reminders: array{every_days: int, ending_days: int, batch: int}, templates: array<string, array{version: int, title: string, format: string, body: string, signers: list<string>, order: string, signing_days: int|null, term_months: int|null}>} $config */
        ConfiguredTemplates::catalog($config['templates'], $config['signing_days']);

        // Every service reads the contracts stored by Doctrine. An application storing them otherwise declares the
        // services itself, with its own ContractRepository.
        if (!$this->hasBundle($builder, 'DoctrineBundle')) {
            return;
        }

        $services = $container->services();
        $services->set(TemplateCatalog::class)->factory(ConfiguredTemplates::catalog(...))->args([$config['templates'], $config['signing_days']])->public();
        $services->set(DoctrineContractRepository::class)->args([service('doctrine.orm.entity_manager')]);
        $services->alias(ContractRepository::class, DoctrineContractRepository::class)->public();
        $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
        $services->set(Contracts::class)
            ->args([service(ContractRepository::class), service(TemplateCatalog::class), service('event_dispatcher')->nullOnInvalid()])
            ->public();
        $services->set(FollowUp::class)
            ->args([
                service(ContractRepository::class),
                service(Contracts::class),
                service('event_dispatcher'),
                $config['reminders']['every_days'],
                $config['reminders']['ending_days'],
                $config['reminders']['batch'],
            ])
            ->public();

        if (class_exists(Command::class)) {
            $services->set(FollowUpCommand::class)
                ->args([service(FollowUp::class), service('clock'), service('doctrine.orm.entity_manager')])
                ->tag('console.command');
        }

        if (interface_exists(PersonalDataExporter::class) && $this->hasBundle($builder, 'PhilPrivacyBundle')) {
            $services->set(ContractPrivacy::class)
                ->args([service(ContractRepository::class)])
                ->tag(self::PRIVACY_EXPORTER_TAG);
        }
    }

    private function hasBundle(ContainerBuilder $builder, string $bundle): bool
    {
        // Through the bag rather than `getParameter()`, which static analysis types from the container of
        // whatever application analyses the bundle, not from the kernel that loads it.
        $bundles = $builder->getParameterBag()->all()['kernel.bundles'] ?? null;

        return \is_array($bundles) && isset($bundles[$bundle]);
    }
}
