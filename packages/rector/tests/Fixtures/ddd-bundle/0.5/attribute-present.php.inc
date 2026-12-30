<?php

namespace App\Ordering;

use Phil\DddBundle\Application\Attribute\AsCommandHandler;
use Phil\DddBundle\Application\Bus\CommandHandler;

#[AsCommandHandler(priority: 5)]
final readonly class PlaceOrderHandler implements CommandHandler
{
    public function __invoke(PlaceOrder $command): void
    {
    }
}

?>
-----
<?php

namespace App\Ordering;

use Phil\DddBundle\Application\Attribute\AsCommandHandler;
use Phil\DddBundle\Application\Bus\CommandHandler;

#[AsCommandHandler(priority: 5)]
final readonly class PlaceOrderHandler
{
    public function __invoke(PlaceOrder $command): void
    {
    }
}

?>
