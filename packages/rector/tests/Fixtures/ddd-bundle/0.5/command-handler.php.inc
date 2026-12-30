<?php

namespace App\Ordering;

use Phil\DddBundle\Application\Bus\CommandHandler;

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

use Phil\DddBundle\Application\Bus\CommandHandler;

#[\Phil\DddBundle\Application\Attribute\AsCommandHandler]
final readonly class PlaceOrderHandler
{
    public function __invoke(PlaceOrder $command): void
    {
    }
}

?>
