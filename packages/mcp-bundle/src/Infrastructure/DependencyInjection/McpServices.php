<?php

declare(strict_types=1);

namespace Phil\McpBundle\Infrastructure\DependencyInjection;

use Phil\ApiKeysBundle\Application\Contract\CurrentMember;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\McpBundle\Application\Approvals;
use Phil\McpBundle\Application\Contract\ApprovalLock;
use Phil\McpBundle\Application\Contract\ApprovalStore;
use Phil\McpBundle\Application\Contract\CallerResolver;
use Phil\McpBundle\Application\Contract\CallJournal;
use Phil\McpBundle\Application\Contract\CallLimiter;
use Phil\McpBundle\Application\Contract\SiteTool;
use Phil\McpBundle\Application\ToolCallGuard;
use Phil\McpBundle\Application\ToolCatalogue;
use Phil\McpBundle\Infrastructure\Audit\AuditCallJournal;
use Phil\McpBundle\Infrastructure\Cache\CacheApprovalStore;
use Phil\McpBundle\Infrastructure\Console\DecideApprovalCommand;
use Phil\McpBundle\Infrastructure\Console\ListApprovalsCommand;
use Phil\McpBundle\Infrastructure\Http\ApprovalsController;
use Phil\McpBundle\Infrastructure\Http\RequireAccessToken;
use Phil\McpBundle\Infrastructure\Lock\LockFactoryApprovalLock;
use Phil\McpBundle\Infrastructure\RateLimit\RateLimiterCallLimiter;
use Phil\McpBundle\Infrastructure\Sdk\SiteToolLoader;
use Phil\McpBundle\Infrastructure\Security\TokenCallerResolver;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * The services of the bundle, from its processed configuration.
 *
 * @phpstan-type Config array{enabled: bool, access_scope: string, allow_writes: bool, allow_lethal_trifecta: bool, approval_ttl: int<1, max>, rate_limit: array{limit: int, interval: string}, rate_limiter: ?string, cache: string, clock: string, lock_factory: string, require_access_token: bool, audit: array{enabled: bool, segment: string}, page: array{layout: string}, local_scopes: list<string>}
 */
final readonly class McpServices
{
    public const string ALIAS = 'phil_mcp';

    /** The tag of the tools; a service implementing `SiteTool` gets it by autoconfiguration. */
    public const string TOOL_TAG = 'phil_mcp.tool';

    /** The tag symfony/mcp-bundle gives the loaders of every server it builds. */
    public const string LOADER_TAG = 'mcp.loader';

    public const string LIMITER = self::ALIAS.'.rate_limiter';

    private function __construct()
    {
    }

    /**
     * @param Config    $config
     * @param bool|null $console whether `symfony/console` is installed; null to look
     * @param bool      $audit   whether phil/audit-bundle is installed and registered
     * @param bool|null $page    whether Twig, symfony/security-csrf and symfony/routing are installed; null to look
     */
    public static function register(ContainerBuilder $container, array $config, ?bool $console = null, bool $audit = false, ?bool $page = null): void
    {
        $container->registerForAutoconfiguration(SiteTool::class)->addTag(self::TOOL_TAG);
        $clock = new Reference($config['clock']);

        $container->register(ToolCatalogue::class, ToolCatalogue::class)
            ->setArguments([new TaggedIteratorArgument(self::TOOL_TAG), $config['allow_writes']]);

        if (null === $config['rate_limiter']) {
            $container->register(self::LIMITER, RateLimiterFactory::class)->setArguments([
                ['id' => self::ALIAS, 'policy' => 'sliding_window', 'limit' => $config['rate_limit']['limit'], 'interval' => $config['rate_limit']['interval']],
                new Definition(CacheStorage::class, [new Reference($config['cache'])]),
            ]);
        } else {
            $container->setAlias(self::LIMITER, $config['rate_limiter']);
        }

        $container->register(RateLimiterCallLimiter::class, RateLimiterCallLimiter::class)->setArguments([new Reference(self::LIMITER)]);
        $container->setAlias(CallLimiter::class, RateLimiterCallLimiter::class);

        $container->register(CacheApprovalStore::class, CacheApprovalStore::class)->setArguments([new Reference($config['cache']), $clock]);
        $container->setAlias(ApprovalStore::class, CacheApprovalStore::class);

        $container->register(TokenCallerResolver::class, TokenCallerResolver::class)
            ->setArguments([new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE), $config['local_scopes'], new Reference(CurrentMember::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)]);
        $container->setAlias(CallerResolver::class, TokenCallerResolver::class);

        $container->register(LockFactoryApprovalLock::class, LockFactoryApprovalLock::class)->setArguments([new Reference($config['lock_factory'])]);
        $container->setAlias(ApprovalLock::class, LockFactoryApprovalLock::class);

        $journal = null;

        if ($audit && $config['audit']['enabled']) {
            $container->register(AuditCallJournal::class, AuditCallJournal::class)->setArguments([new Reference(AuditTrail::class), $config['audit']['segment']]);
            $container->setAlias(CallJournal::class, AuditCallJournal::class);
            $journal = new Reference(CallJournal::class);
        }

        $container->register(Approvals::class, Approvals::class)
            ->setArguments([new Reference(ApprovalStore::class), new Reference(ApprovalLock::class), $clock, $config['approval_ttl'], $journal]);

        $container->register(ToolCallGuard::class, ToolCallGuard::class)
            ->setArguments([
                new Reference(CallLimiter::class),
                new Reference(Approvals::class),
                $config['enabled'],
                $config['access_scope'],
                $config['allow_writes'],
                $config['allow_lethal_trifecta'],
                new Reference('logger', ContainerInterface::IGNORE_ON_INVALID_REFERENCE),
                $journal,
            ])
            ->addTag('monolog.logger', ['channel' => 'mcp']);

        if ($config['require_access_token']) {
            $container->register(RequireAccessToken::class, RequireAccessToken::class)
                ->setArguments([new Reference('security.authorization_checker', ContainerInterface::NULL_ON_INVALID_REFERENCE), $config['access_scope']])
                ->addTag('kernel.event_listener', ['event' => KernelEvents::REQUEST, 'priority' => RequireAccessToken::PRIORITY]);
        }

        $container->register(SiteToolLoader::class, SiteToolLoader::class)
            ->setArguments([new Reference(ToolCatalogue::class), new Reference(ToolCallGuard::class), new Reference(CallerResolver::class), $config['enabled']])
            ->addTag(self::LOADER_TAG);

        if ($page ?? (class_exists(Environment::class) && interface_exists(CsrfTokenManagerInterface::class) && interface_exists(UrlGeneratorInterface::class))) {
            $container->register(ApprovalsController::class, ApprovalsController::class)
                ->setArguments([
                    new Reference(Approvals::class),
                    new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                    new Reference('security.csrf.token_manager'),
                    new Reference('twig'),
                    new Reference('router'),
                    $config['page']['layout'],
                    new Reference(CurrentMember::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
                ])
                ->addTag('controller.service_arguments')
                ->setPublic(true);
        }

        if ($console ?? class_exists(Command::class)) {
            foreach ([ListApprovalsCommand::class, DecideApprovalCommand::class] as $command) {
                $container->register($command, $command)->setArguments([new Reference(Approvals::class)])->addTag('console.command');
            }
        }
    }
}
