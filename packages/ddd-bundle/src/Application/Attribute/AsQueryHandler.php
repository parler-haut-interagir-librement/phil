<?php

declare(strict_types=1);

namespace Phil\DddBundle\Application\Attribute;

use Attribute;
use Phil\Ddd\Bus\Query;

/**
 * Registers the class, or the method, as a handler of the query bus (`phil_ddd.query_bus`), which the bundle imposes:
 * no option names a bus, so a query never runs in the transaction of the command bus. Without a query bus, it adds no
 * tag: the handler is then a service called directly.
 *
 * A query handler returns the result of its query. The options are those of Messenger's `#[AsMessageHandler]`; a class
 * that carries both attributes is refused when the container is built.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class AsQueryHandler
{
    /**
     * @param class-string<Query<mixed>>|null $handles       the query answered, when the type of the argument cannot tell it
     * @param string|null                     $method        the method that answers it, on a class only; `__invoke` otherwise
     * @param int|null                        $priority      the order among the handlers of one query, the highest first
     * @param string|null                     $fromTransport the only transport this handler receives the query from
     */
    public function __construct(
        public ?string $handles = null,
        public ?string $method = null,
        public ?int $priority = null,
        public ?string $fromTransport = null,
    ) {
    }
}
