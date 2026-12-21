<?php

declare(strict_types=1);

namespace Phil\DddBundle\Infrastructure\Maker;

use Override;
use Phil\DddBundle\Application\Maker\DddSkeleton;
use Symfony\Component\Console\Input\InputInterface;

/**
 * `make:ddd:query`: a query in the application layer of a context, and its handler, a service called directly or, when
 * `phil_ddd.query_bus` names one, on the query bus.
 *
 * ```console
 * $ bin/console make:ddd:query Catalog FindProduct
 * ```
 *
 * writes `App\Catalog\Application\Query\FindProductQuery` and `App\Catalog\Application\Handler\FindProductHandler`.
 */
final class MakeDddQuery extends AbstractDddMaker
{
    /**
     * @param bool $hasQueryBus whether `phil_ddd.query_bus` names a bus: without one, the command warns that nothing
     *                          carries the query to its handler
     */
    public function __construct(private readonly bool $hasQueryBus = false)
    {
    }

    #[Override]
    public static function getCommandName(): string
    {
        return 'make:ddd:query';
    }

    public static function getCommandDescription(): string
    {
        return 'Create a query of a bounded context, and its handler';
    }

    #[Override]
    protected function nameExample(): string
    {
        return 'FindProduct';
    }

    #[Override]
    protected function what(): string
    {
        return 'query, with or without its Query suffix';
    }

    #[Override]
    protected function files(DddSkeleton $skeleton, string $context, string $name): array
    {
        return $skeleton->query($context, $name);
    }

    #[Override]
    protected function next(DddSkeleton $skeleton, InputInterface $input): array
    {
        return [
            'Next: give the query its properties, and replace null by the type of its answer, in the query and in its handler.',
            $this->hasQueryBus
                ? 'Ask it through Phil\Ddd\Bus\QueryBus where the answer is needed.'
                : 'Inject the handler where the answer is needed, and call it; or name a query bus in phil_ddd.query_bus, and ask it.',
        ];
    }

    #[Override]
    protected function warning(): ?string
    {
        return $this->hasQueryBus ? null : 'No query bus is configured: phil_ddd.query_bus is empty, so nothing carries this query to its handler. The code that needs the answer calls the handler itself.';
    }
}
