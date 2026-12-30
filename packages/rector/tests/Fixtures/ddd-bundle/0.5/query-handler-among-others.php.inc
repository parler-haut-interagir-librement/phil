<?php

namespace App\Ordering;

use Phil\DddBundle\Application\Bus\QueryHandler;

#[Lazy]
final readonly class PlaceOrderHandler implements First, QueryHandler, Second
{
    public function __invoke(PlaceOrder $command): void
    {
    }
}

?>
-----
<?php

namespace App\Ordering;

use Phil\DddBundle\Application\Bus\QueryHandler;

#[Lazy]
#[\Phil\DddBundle\Application\Attribute\AsQueryHandler]
final readonly class PlaceOrderHandler implements First, Second
{
    public function __invoke(PlaceOrder $command): void
    {
    }
}

?>
