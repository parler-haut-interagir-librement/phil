<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\CuratedLists\AnyMemberPolicy;
use Phil\CuratedLists\Contract\ContributionPolicyInterface;
use Phil\CuratedLists\Contract\CuratedListsStoreInterface;
use Phil\CuratedLists\Contract\ItemPresenterInterface;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\CuratorsOnlyPolicy;
use Phil\CuratedLists\Dbal\DbalCuratedListsStore;
use Phil\CuratedLists\Export\MarkdownExport;
use Phil\CuratedLists\Export\OpmlExport;
use Phil\CuratedLists\InMemoryCuratedListsStore;
use Phil\CuratedListsBundle\Application\Contract\CurrentMemberInterface;
use Phil\CuratedListsBundle\Application\ListAdditions;
use Phil\CuratedListsBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\CuratedListsBundle\Infrastructure\Doctrine\CuratedListsSchemaListener;
use Phil\CuratedListsBundle\Infrastructure\Http\AddToListController;
use Phil\CuratedListsBundle\Infrastructure\Http\EntryController;
use Phil\CuratedListsBundle\Infrastructure\Http\ExportController;
use Phil\CuratedListsBundle\Infrastructure\Http\ListController;
use Phil\CuratedListsBundle\Infrastructure\Http\ListsController;
use Phil\CuratedListsBundle\Infrastructure\Http\ListsOfItemController;
use Phil\CuratedListsBundle\Infrastructure\Http\Pages;
use Phil\CuratedListsBundle\Infrastructure\Policy\TrustPrivilegePolicy;
use Phil\CuratedListsBundle\Infrastructure\Privacy\CuratedListsPrivacy;
use Phil\CuratedListsBundle\Infrastructure\Security\CurrentMember;
use Phil\CuratedListsBundle\Infrastructure\Twig\CuratedListsExtension;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\TrustLevels\TrustLevels;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Translation\Translator;
use Twig\Attribute\AsTwigFunction;

/**
 * The curated lists of phil/curated-lists in a Symfony application: the `CuratedLists` service, its store in the four
 * Doctrine DBAL tables of the library added to the schema the ORM generates, the rule an open list's contributions are
 * checked against — curators only, any member, or a privilege of phil/trust-levels —, the Markdown and OPML exports on
 * the application's presenter, the members' pages, and the export and the erasure of phil/privacy-bundle.
 *
 * ```yaml
 * phil_curated_lists:
 *     store: doctrine                # or "memory" for tests
 *     contribution:
 *         policy: trust_privilege
 *         privilege: contribute_to_lists
 *     item_presenter: App\Lists\ItemPresenter
 * ```
 */
final class PhilCuratedListsBundle extends AbstractBundle
{
    public const string POLICY_CURATORS_ONLY = 'curators_only';

    public const string POLICY_ANY_MEMBER = 'any_member';

    public const string POLICY_TRUST_PRIVILEGE = 'trust_privilege';

    /** The library's own check: the tables' names, suffixed, stay within PostgreSQL's 63 bytes. */
    private const string TABLE = '/^[a-z_][a-z0-9_]{0,39}$/D';

    #[Override]
    protected string $extensionAlias = 'phil_curated_lists';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new RequirementsPass());
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->validate()
                ->ifTrue(static fn (array $config): bool => self::lacksPrivilege($config))
                ->thenInvalid('The contribution policy "trust_privilege" names the privilege of phil/trust-levels that opens the open lists: set "phil_curated_lists.contribution.privilege".')
            ->end()
            ->validate()
                ->ifTrue(static fn (array $config): bool => self::lacksPresenter($config))
                ->thenInvalid('The pages show the items of a list through the application: set "phil_curated_lists.item_presenter".')
            ->end()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->enumNode('store')
                    ->info('Where the lists and their entries are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('table')
                    ->info('The table of the lists; the others take its name followed by "_collaborator", "_entry" and "_owner".')
                    ->defaultValue(DbalCuratedListsStore::TABLE)
                    ->validate()->ifTrue(static fn (mixed $table): bool => !\is_string($table) || 1 !== preg_match(self::TABLE, $table))->thenInvalid('A table name is up to 40 lowercase letters, digits or "_", not starting with a digit; %s is not.')->end()
                ->end()
                ->arrayNode('contribution')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->enumNode('policy')
                            ->info('Who adds to an open list besides its curators: "curators_only" (nobody), "any_member", or "trust_privilege" (the members whose trust level opens the privilege below).')
                            ->values([self::POLICY_CURATORS_ONLY, self::POLICY_ANY_MEMBER, self::POLICY_TRUST_PRIVILEGE])
                            ->defaultValue(self::POLICY_CURATORS_ONLY)
                        ->end()
                        ->scalarNode('privilege')
                            ->info('The privilege of phil/trust-levels that opens the open lists, for the policy "trust_privilege".')
                            ->defaultNull()
                            ->validate()->ifTrue(static fn (mixed $privilege): bool => null !== $privilege && (!\is_string($privilege) || '' === trim($privilege)))->thenInvalid('A privilege is a name of the trust ladder; %s is not.')->end()
                        ->end()
                        ->scalarNode('service')
                            ->info('A service of the application, a ContributionPolicyInterface, that replaces the policy above.')
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('item_presenter')
                    ->info('The service that shows an item in an export and on the pages, an ItemPresenterInterface; with it the bundle registers MarkdownExport and OpmlExport.')
                    ->defaultNull()
                ->end()
                ->arrayNode('pages')
                    ->info("The members' pages, which need the item presenter, SecurityBundle, TwigBundle, the translator and the routes of the bundle imported.")
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('layout')
                            ->info('The template the pages extend, filling its blocks "title" and "main".')
                            ->cannotBeEmpty()
                            ->defaultValue('@PhilCuratedLists/layout.html.twig')
                        ->end()
                        ->scalarNode('current_member')
                            ->info('The service, a CurrentMemberInterface, that names the signed-in member; when null, the user identifier of the security token.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('directory')
                            ->info('The service, a MemberDirectoryInterface, that gives the names and the profiles of the members; when null, the pages show their identifiers.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('member_finder')
                            ->info('The service, a MemberFinderInterface, that finds the collaborator an owner names; when null, the owner types an identifier.')
                            ->defaultNull()
                        ->end()
                        ->booleanNode('indexed')
                            ->info('Whether search engines may index the pages of the public lists.')
                            ->defaultFalse()
                        ->end()
                        ->integerNode('per_page')
                            ->info('How many entries of a list, or lists of an item, a page shows.')
                            ->min(1)
                            ->max(200)
                            ->defaultValue(50)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('privacy')
                    ->info('Answers the export and the erasure of phil/privacy-bundle, when installed, for the Doctrine store.')
                    ->canBeDisabled()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, store: string, connection: string, table: string, contribution: array{policy: string, privilege: ?string, service: ?string}, item_presenter: ?string, pages: array{enabled: bool, layout: string, current_member: ?string, directory: ?string, member_finder: ?string, indexed: bool, per_page: int}, privacy: array{enabled: bool}} $config */
        $builder->setParameter('phil_curated_lists.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();
        $services->set('phil_curated_lists.clock', Clock::class)->factory(Clock::get(...));

        $this->store($config['store'], $config['connection'], $config['table'], $container);
        $this->policy($config['contribution'], $container);

        $services->set(CuratedLists::class)
            ->args([
                new Reference(CuratedListsStoreInterface::class),
                new Reference('phil_curated_lists.clock'),
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                new Reference(ContributionPolicyInterface::class),
            ])
            ->public();

        if (null !== $config['item_presenter']) {
            $services->alias(ItemPresenterInterface::class, $config['item_presenter']);
            $services->set(MarkdownExport::class)->args([new Reference(ItemPresenterInterface::class)])->public();
            $services->set(OpmlExport::class)->args([new Reference(ItemPresenterInterface::class)])->public();
        }

        if (class_exists(AsTwigFunction::class)) {
            $services->set(CuratedListsExtension::class)
                ->args([new Reference(CuratedLists::class)])
                ->tag('twig.attribute_extension')
                ->tag('twig.runtime');
        }

        if ($config['pages']['enabled']) {
            $contribution = $config['contribution'];
            $this->pages($config['pages'], null !== $contribution['service'] || self::POLICY_CURATORS_ONLY !== $contribution['policy'], $container);
        }

        if ($config['privacy']['enabled'] && 'doctrine' === $config['store'] && interface_exists(PersonalDataEraser::class)) {
            $services->set(CuratedListsPrivacy::class)
                ->args([new Reference(CuratedLists::class), $config['table']])
                ->tag('phil_privacy.exporter')
                ->tag('phil_privacy.eraser');
        }
    }

    /**
     * @param array{enabled: bool, layout: string, current_member: ?string, directory: ?string, member_finder: ?string, indexed: bool, per_page: int} $pages
     * @param bool                                                                                                                                    $open  whether a policy lets someone add to the open lists
     */
    private function pages(array $pages, bool $open, ContainerConfigurator $container): void
    {
        if (!class_exists(Request::class) || !class_exists(NotFoundHttpException::class) || !interface_exists(UrlGeneratorInterface::class) || !interface_exists(CsrfTokenManagerInterface::class) || !interface_exists(TokenStorageInterface::class) || !class_exists(AsTwigFunction::class) || !class_exists(Translator::class)) {
            throw new LogicException('The pages of phil/curated-lists-bundle need symfony/http-kernel, symfony/routing, symfony/security-bundle, symfony/security-csrf, symfony/translation and symfony/twig-bundle: install them, or turn "phil_curated_lists.pages" off.');
        }

        $services = $container->services();

        if (null === $pages['current_member']) {
            $services->set(CurrentMember::class)->args([new Reference('security.token_storage')]);
        }

        $services->alias(CurrentMemberInterface::class, $pages['current_member'] ?? CurrentMember::class);
        $lists = new Reference(CuratedLists::class);
        $shared = new Reference(Pages::class);

        $services->set(Pages::class)
            ->args([
                $lists,
                new Reference(CurrentMemberInterface::class),
                new Reference(ItemPresenterInterface::class),
                new Reference('security.csrf.token_manager'),
                new Reference('twig'),
                new Reference('router'),
                $pages['layout'],
                $pages['indexed'],
                null === $pages['directory'] ? null : new Reference($pages['directory']),
            ]);
        $services->set(ListAdditions::class)->args([$lists]);

        $controllers = [
            ListsController::class => [$lists, $shared, $open],
            ListController::class => [$lists, $shared, $open, $pages['per_page'], null === $pages['member_finder'] ? null : new Reference($pages['member_finder'])],
            EntryController::class => [$lists, $shared, $pages['per_page']],
            AddToListController::class => [$lists, new Reference(ListAdditions::class), $shared, $open],
            ListsOfItemController::class => [$lists, $shared, $pages['per_page']],
            ExportController::class => [$shared, new Reference(MarkdownExport::class), new Reference(OpmlExport::class)],
        ];

        foreach ($controllers as $controller => $arguments) {
            $services->set($controller)->args($arguments)->tag('controller.service_arguments')->public();
        }
    }

    private function store(string $store, string $connection, string $table, ContainerConfigurator $container): void
    {
        $services = $container->services();

        if ('memory' === $store) {
            $services->set(InMemoryCuratedListsStore::class);
            $services->alias(CuratedListsStoreInterface::class, InMemoryCuratedListsStore::class)->public();

            return;
        }

        $reference = new Reference(\sprintf('doctrine.dbal.%s_connection', $connection));
        $services->set(DbalCuratedListsStore::class)->args([$reference, $table]);
        $services->alias(CuratedListsStoreInterface::class, DbalCuratedListsStore::class)->public();

        if (class_exists(GenerateSchemaEventArgs::class)) {
            $services->set(CuratedListsSchemaListener::class)
                ->args([$reference, new Reference(DbalCuratedListsStore::class)])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $connection]);
        }
    }

    /**
     * @param array{policy: string, privilege: ?string, service: ?string} $contribution
     */
    private function policy(array $contribution, ContainerConfigurator $container): void
    {
        $services = $container->services();

        if (null !== $contribution['service']) {
            $services->alias(ContributionPolicyInterface::class, $contribution['service']);

            return;
        }

        $class = match ($contribution['policy']) {
            self::POLICY_ANY_MEMBER => AnyMemberPolicy::class,
            self::POLICY_TRUST_PRIVILEGE => TrustPrivilegePolicy::class,
            default => CuratorsOnlyPolicy::class,
        };

        $definition = $services->set($class);

        if (TrustPrivilegePolicy::class === $class) {
            $definition->args([new Reference(TrustLevels::class), $contribution['privilege']])->tag(RequirementsPass::TRUST_TAG);
        }

        $services->alias(ContributionPolicyInterface::class, $class);
    }

    /**
     * Whether the processed configuration asks for trust levels without naming the privilege that opens the lists.
     *
     * @param array<array-key, mixed> $config
     */
    private static function lacksPrivilege(array $config): bool
    {
        $contribution = \is_array($config['contribution'] ?? null) ? $config['contribution'] : [];

        return self::POLICY_TRUST_PRIVILEGE === ($contribution['policy'] ?? null) && null === ($contribution['privilege'] ?? null);
    }

    /**
     * Whether the processed configuration turns the pages on without saying how an item is shown.
     *
     * @param array<array-key, mixed> $config
     */
    private static function lacksPresenter(array $config): bool
    {
        return \is_array($config['pages'] ?? null) && true === ($config['pages']['enabled'] ?? null) && null === ($config['item_presenter'] ?? null);
    }
}
