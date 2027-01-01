<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Routing;

use Override;
use Phil\TenancyBundle\Application\Contract\TenantHosts;
use Phil\TenancyBundle\Application\Contract\TenantScope;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Psr\Container\ContainerInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RequestContextAwareInterface;

/**
 * Gives the links made in a tenant the host of that tenant, as `TenantHosts` names it. Only the host changes: the scheme
 * and the port stay those of the request, or of `framework.router.default_uri`.
 *
 * A tenant without a host gets the host from before the first tenant was entered, never the one of the tenant around it.
 * Without a router or a `TenantHosts`, the work runs as it is.
 */
final class RouterTenantScope implements TenantScope
{
    private ?string $hostBefore = null;

    /**
     * @param ContainerInterface $services holds `TenantHosts` and `router`, each optional; read only when a tenant is
     *                                     entered, since both may need the tenant context themselves
     */
    public function __construct(
        private readonly ContainerInterface $services,
    ) {
    }

    #[Override]
    public function run(TenantId $tenant, callable $work): mixed
    {
        $context = $this->routing();

        if (!$context instanceof RequestContext) {
            return $work();
        }

        $outermost = null === $this->hostBefore;

        try {
            return $context->runWith($work, host: $this->hostFor($tenant, $context));
        } finally {
            if ($outermost) {
                $this->hostBefore = null;
            }
        }
    }

    /**
     * Gives the links the host of a tenant until {@see self::close()}, for work that is not a callable, such as a command.
     */
    public function open(TenantId $tenant): void
    {
        $context = $this->routing();
        $context?->setHost($this->hostFor($tenant, $context));
    }

    public function close(): void
    {
        if (null !== $this->hostBefore && ($context = $this->routing()) instanceof RequestContext) {
            $context->setHost($this->hostBefore);
        }

        $this->hostBefore = null;
    }

    private function hostFor(TenantId $tenant, RequestContext $context): string
    {
        $this->hostBefore ??= $context->getHost();

        /** @var TenantHosts $hosts */
        $hosts = $this->services->get(TenantHosts::class);

        return $hosts->hostOf($tenant) ?? $this->hostBefore;
    }

    private function routing(): ?RequestContext
    {
        if (!$this->services->has(TenantHosts::class) || !$this->services->has('router')) {
            return null;
        }

        /** @var RequestContextAwareInterface $router */
        $router = $this->services->get('router');

        return $router->getContext();
    }
}
