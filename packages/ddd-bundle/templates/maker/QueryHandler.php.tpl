<?php

declare(strict_types=1);

namespace {{namespace}};

use {{messageClass}};
use Phil\DddBundle\Application\Attribute\AsQueryHandler;

/**
 * Answers {{message}}: reads a DTO through DBAL or a read repository, without loading an aggregate.
 * A service called directly; on the query bus only when `phil_ddd.query_bus` names one.
 */
#[AsQueryHandler]
final readonly class {{class}}
{
    public function __invoke({{message}} $query): null
    {
        return null;
    }
}
