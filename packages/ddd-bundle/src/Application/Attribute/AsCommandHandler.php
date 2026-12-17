<?php

declare(strict_types=1);

namespace Phil\DddBundle\Application\Attribute;

use Attribute;
use Phil\Ddd\Bus\Command;

/**
 * Registers the class, or the method, as a handler of the command bus (`phil_ddd.command_bus`), which the bundle
 * imposes: no option names a bus, so a command cannot reach a bus without its transaction.
 *
 * A command handler returns `void`. The options are those of Messenger's `#[AsMessageHandler]`; a class that carries
 * both attributes is refused when the container is built.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class AsCommandHandler
{
    /**
     * @param class-string<Command>|null $handles       the command handled, when the type of the argument cannot tell it
     * @param string|null                $method        the method that handles it, on a class only; `__invoke` otherwise
     * @param int|null                   $priority      the order among the handlers of one command, the highest first
     * @param string|null                $fromTransport the only transport this handler receives the command from
     */
    public function __construct(
        public ?string $handles = null,
        public ?string $method = null,
        public ?int $priority = null,
        public ?string $fromTransport = null,
    ) {
    }
}
