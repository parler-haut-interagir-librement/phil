<?php

namespace App\Ordering;

use Phil\DddBundle\Application\Bus\CommandHandler;
use Phil\DddBundle\Application\Bus\QueryHandler;

final readonly class PlaceOrderHandler implements CommandHandler, QueryHandler
{
    public function __invoke(PlaceOrder $command): void
    {
    }
}

?>
-----
<?php

namespace App\Ordering;

use Phil\DddBundle\Application\Bus\CommandHandler;
use Phil\DddBundle\Application\Bus\QueryHandler;

#[\Phil\DddBundle\Application\Attribute\AsCommandHandler]
#[\Phil\DddBundle\Application\Attribute\AsQueryHandler]
final readonly class PlaceOrderHandler
{
    public function __invoke(PlaceOrder $command): void
    {
    }
}

?>
