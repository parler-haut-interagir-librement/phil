<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Console;

use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Routing\RouterTenantScope;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Input\InputOption;

/**
 * Gives every command a `--tenant` option, and runs the command in that tenant: `bin/console app:report
 * --tenant=retail`. A command line belongs to an operator, not to an account, so the tenant is not checked
 * against reachable tenants. The links the command makes name the host of the tenant. Without the option the command runs in no tenant. A command that declares its own
 * `--tenant` keeps it.
 */
final readonly class TenantOption
{
    public const string NAME = 'tenant';

    public function __construct(
        private TenantContext $context,
        private ?RouterTenantScope $scope = null,
    ) {
    }

    public function onCommand(ConsoleCommandEvent $event): void
    {
        $command = $event->getCommand();

        if (!$command instanceof Command || $command->getDefinition()->hasOption(self::NAME)) {
            return;
        }

        // Added to the command's own definition and to the one merged with the application's.
        $command->addOption(self::NAME, null, InputOption::VALUE_REQUIRED, 'The tenant the command acts in');

        $input = $event->getInput();
        $input->bind($command->getDefinition());

        $tenant = $input->getOption(self::NAME);

        if (\is_string($tenant)) {
            $tenant = TenantId::fromString($tenant);
            $this->context->enter($tenant);
            $this->scope?->open($tenant);
        }
    }

    public function onTerminate(): void
    {
        $this->scope?->close();

        if ($this->context->current() instanceof TenantId) {
            $this->context->leave();
        }
    }
}
