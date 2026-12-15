<?php

declare(strict_types=1);

namespace {{namespace}};

use Phil\DddBundle\Application\Bus\QueryHandler;

/**
 * Answers {{message}}: reads a DTO through DBAL or a read repository, without loading an aggregate.
 * A service called directly; on the query bus only when `phil_ddd.query_bus` names one.
 */
final readonly class {{class}} implements QueryHandler
{
    public function __invoke({{message}} $query): null
    {
        return null;
    }
}
