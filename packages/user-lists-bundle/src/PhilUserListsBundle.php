<?php

declare(strict_types=1);

namespace Phil\UserListsBundle;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\DataTableExport\Csv\CsvWriter;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\UserBlocks\UserBlocks;
use Phil\UserLists\Contract\MembershipPolicyInterface;
use Phil\UserLists\Contract\UserListsStoreInterface;
use Phil\UserLists\Dbal\DbalUserListsStore;
use Phil\UserLists\InMemoryUserListsStore;
use Phil\UserLists\UserLists;
use Phil\UserListsBundle\Application\AllMembershipRules;
use Phil\UserListsBundle\Application\Contract\CurrentMemberInterface;
use Phil\UserListsBundle\Application\Contract\FollowedMembersInterface;
use Phil\UserListsBundle\Application\FollowedPolicy;
use Phil\UserListsBundle\Application\ListChoices;
use Phil\UserListsBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\UserListsBundle\Infrastructure\Doctrine\ListPresence;
use Phil\UserListsBundle\Infrastructure\Doctrine\UserListsSchemaListener;
use Phil\UserListsBundle\Infrastructure\Http\AddToListsController;
use Phil\UserListsBundle\Infrastructure\Http\ExportController;
use Phil\UserListsBundle\Infrastructure\Http\ListController;
use Phil\UserListsBundle\Infrastructure\Http\ListFeedController;
use Phil\UserListsBundle\Infrastructure\Http\ListsController;
use Phil\UserListsBundle\Infrastructure\Http\Pages;
use Phil\UserListsBundle\Infrastructure\Policy\NotBlockedPolicy;
use Phil\UserListsBundle\Infrastructure\Privacy\UserListsPrivacy;
use Phil\UserListsBundle\Infrastructure\Security\CurrentMember;
use Phil\UserListsBundle\Infrastructure\Twig\UserListsExtension;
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
 * The members' lists of phil/user-lists in a Symfony application: the `UserLists` service, its store in the three
 * Doctrine DBAL tables of the library added to the schema the ORM generates, the rules a new member is checked against —
 * not blocked, by phil/user-blocks, or followed by the owner — or the application's own, and the export and the erasure
 * of phil/privacy-bundle.
 *
 * ```yaml
 * phil_user_lists:
 *     store: doctrine                # or "memory" for tests
 *     membership:
 *         rules: [not_blocked]
 * ```
 */
final class PhilUserListsBundle extends AbstractBundle
{
    /** `not_blocked` when phil/user-blocks-bundle is there, nothing otherwise: what applies until the application sets rules. */
    public const string RULE_DEFAULT = 'default';

    public const string RULE_NOT_BLOCKED = 'not_blocked';

    public const string RULE_FOLLOWED = 'followed';

    /** The library's own check: the tables' names, suffixed, stay within PostgreSQL's 63 bytes. */
    private const string TABLE = '/^[a-z_][a-z0-9_]{0,39}$/D';

    #[Override]
    protected string $extensionAlias = 'phil_user_lists';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new RequirementsPass());
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->enumNode('store')
                    ->info('Where the lists and their members are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('table')
                    ->info('The table of the lists; the members\' and the owners\' take its name followed by "_member" and "_owner".')
                    ->defaultValue(DbalUserListsStore::TABLE)
                    ->validate()->ifTrue(static fn (mixed $table): bool => !\is_string($table) || 1 !== preg_match(self::TABLE, $table))->thenInvalid('A table name is up to 40 lowercase letters, digits or "_", not starting with a digit; %s is not.')->end()
                ->end()
                ->arrayNode('membership')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('rules')
                            ->info('What a member put on a list must pass, every one: "default" ("not_blocked" when phil/user-blocks-bundle is there), "not_blocked", "followed" (reads "followed_members"). Anyone when empty.')
                            ->enumPrototype()->values([self::RULE_DEFAULT, self::RULE_NOT_BLOCKED, self::RULE_FOLLOWED])->end()
                            ->defaultValue([self::RULE_DEFAULT])
                        ->end()
                        ->scalarNode('followed_members')
                            ->info('The service of the application, a FollowedMembersInterface, that the rule "followed" reads.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('policy')
                            ->info('A service of the application, a MembershipPolicyInterface, that replaces the rules above.')
                            ->defaultNull()
                        ->end()
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (mixed $membership): bool => \is_array($membership) && null === $membership['policy'] && null === $membership['followed_members'] && \is_array($membership['rules']) && \in_array(self::RULE_FOLLOWED, $membership['rules'], true))
                        ->thenInvalid('The rule "followed" reads a service: name it in "followed_members", a FollowedMembersInterface.')
                    ->end()
                ->end()
                ->arrayNode('pages')
                    ->info("The members' pages, which need SecurityBundle, TwigBundle, the translator and the routes of the bundle imported.")
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('layout')
                            ->info('The template the pages extend, filling its blocks "title" and "main".')
                            ->cannotBeEmpty()
                            ->defaultValue('@PhilUserLists/layout.html.twig')
                        ->end()
                        ->scalarNode('current_member')
                            ->info('The service, a CurrentMemberInterface, that names the signed-in member; when null, the user identifier of the security token.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('directory')
                            ->info('The service, a MemberDirectoryInterface, that gives the names and the profiles of the members; when null, the pages show their identifiers.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('feed')
                            ->info('The service, a ListFeedInterface, that reads what the members of a list published; when null, a list has no feed.')
                            ->defaultNull()
                        ->end()
                        ->integerNode('per_page')
                            ->info('How many members, or items of a feed, a page shows.')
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
        /** @var array{enabled: bool, store: string, connection: string, table: string, membership: array{rules: list<string>, followed_members: ?string, policy: ?string}, pages: array{enabled: bool, layout: string, current_member: ?string, directory: ?string, feed: ?string, per_page: int}, privacy: array{enabled: bool}} $config */
        $builder->setParameter('phil_user_lists.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();
        $services->set('phil_user_lists.clock', Clock::class)->factory(Clock::get(...));

        $this->store($config['store'], $config['connection'], $config['table'], $container);

        $services->set(UserLists::class)
            ->args([
                new Reference(UserListsStoreInterface::class),
                new Reference('phil_user_lists.clock'),
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                $this->policy($config['membership'], $container),
            ])
            ->public();

        if (class_exists(AsTwigFunction::class)) {
            $services->set(UserListsExtension::class)
                ->args([new Reference(UserLists::class)])
                ->tag('twig.attribute_extension')
                ->tag('twig.runtime');
        }

        if ($config['pages']['enabled']) {
            $this->pages($config['pages'], $container);
        }

        if ($config['privacy']['enabled'] && 'doctrine' === $config['store'] && interface_exists(PersonalDataEraser::class)) {
            $services->set(ListPresence::class)
                ->args([new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection'])), $config['table']]);
            $services->set(UserListsPrivacy::class)
                ->args([new Reference(UserLists::class), $config['table'], new Reference(ListPresence::class)])
                ->tag('phil_privacy.exporter')
                ->tag('phil_privacy.eraser');
        }
    }

    /**
     * @param array{enabled: bool, layout: string, current_member: ?string, directory: ?string, feed: ?string, per_page: int} $pages
     */
    private function pages(array $pages, ContainerConfigurator $container): void
    {
        if (!class_exists(Request::class) || !class_exists(NotFoundHttpException::class) || !interface_exists(UrlGeneratorInterface::class) || !interface_exists(CsrfTokenManagerInterface::class) || !interface_exists(TokenStorageInterface::class) || !class_exists(AsTwigFunction::class) || !class_exists(Translator::class)) {
            throw new LogicException('The pages of phil/user-lists-bundle need symfony/http-kernel, symfony/routing, symfony/security-bundle, symfony/security-csrf, symfony/translation and symfony/twig-bundle: install them, or turn "phil_user_lists.pages" off.');
        }

        $services = $container->services();

        if (null === $pages['current_member']) {
            $services->set(CurrentMember::class)->args([new Reference('security.token_storage')]);
        }

        $services->alias(CurrentMemberInterface::class, $pages['current_member'] ?? CurrentMember::class);
        $lists = new Reference(UserLists::class);
        $shared = new Reference(Pages::class);
        $feed = null === $pages['feed'] ? null : new Reference($pages['feed']);
        $csv = null;

        if (class_exists(CsvWriter::class)) {
            $services->set('phil_user_lists.csv_writer', CsvWriter::class);
            $csv = new Reference('phil_user_lists.csv_writer');
        }

        $services->set(Pages::class)
            ->args([
                $lists,
                new Reference(CurrentMemberInterface::class),
                new Reference('security.csrf.token_manager'),
                new Reference('twig'),
                new Reference('router'),
                $pages['layout'],
                null === $pages['directory'] ? null : new Reference($pages['directory']),
            ]);
        $services->set(ListChoices::class)->args([$lists]);

        $controllers = [
            ListsController::class => [$lists, $shared, $feed instanceof Reference],
            ListController::class => [$lists, $shared, $feed instanceof Reference, $csv instanceof Reference, $pages['per_page']],
            AddToListsController::class => [$lists, new Reference(ListChoices::class), $shared],
            ListFeedController::class => [$lists, $shared, $pages['per_page'], $feed],
            ExportController::class => [$lists, $shared, $csv],
        ];

        foreach ($controllers as $controller => $arguments) {
            $services->set($controller)->args($arguments)->tag('controller.service_arguments')->public();
        }
    }

    private function store(string $store, string $connection, string $table, ContainerConfigurator $container): void
    {
        $services = $container->services();

        if ('memory' === $store) {
            $services->set(InMemoryUserListsStore::class);
            $services->alias(UserListsStoreInterface::class, InMemoryUserListsStore::class)->public();

            return;
        }

        $reference = new Reference(\sprintf('doctrine.dbal.%s_connection', $connection));
        $services->set(DbalUserListsStore::class)->args([$reference, $table]);
        $services->alias(UserListsStoreInterface::class, DbalUserListsStore::class)->public();

        if (class_exists(GenerateSchemaEventArgs::class)) {
            $services->set(UserListsSchemaListener::class)
                ->args([$reference, new Reference(DbalUserListsStore::class)])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $connection]);
        }
    }

    /**
     * The policy the library reads before each new member, or null for its own: anyone.
     *
     * @param array{rules: list<string>, followed_members: ?string, policy: ?string} $membership
     */
    private function policy(array $membership, ContainerConfigurator $container): ?Reference
    {
        $services = $container->services();

        if (null !== $membership['policy']) {
            $services->alias(MembershipPolicyInterface::class, $membership['policy']);

            return new Reference(MembershipPolicyInterface::class);
        }

        if ([] === $membership['rules']) {
            return null;
        }

        $policies = [];
        $named = \in_array(self::RULE_NOT_BLOCKED, $membership['rules'], true);

        // Each rule names the service it reads, for RequirementsPass; the default one leaves when its bundle is missing.
        if ($named || \in_array(self::RULE_DEFAULT, $membership['rules'], true)) {
            $services->set(NotBlockedPolicy::class)
                ->args([new Reference(UserBlocks::class)])
                ->tag(RequirementsPass::RULE_TAG, ['rule' => self::RULE_NOT_BLOCKED, 'service' => UserBlocks::class, 'package' => 'phil/user-blocks-bundle', 'optional' => !$named]);
            $policies[] = new Reference(NotBlockedPolicy::class);
        }

        if (null !== $membership['followed_members'] && \in_array(self::RULE_FOLLOWED, $membership['rules'], true)) {
            $services->alias(FollowedMembersInterface::class, $membership['followed_members']);
            $services->set(FollowedPolicy::class)->args([new Reference(FollowedMembersInterface::class)]);
            $policies[] = new Reference(FollowedPolicy::class);
        }

        $services->set(AllMembershipRules::class)->args($policies);
        $services->alias(MembershipPolicyInterface::class, AllMembershipRules::class);

        return new Reference(MembershipPolicyInterface::class);
    }
}
