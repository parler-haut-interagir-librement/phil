<?php

namespace App\Ordering;

use Phil\DddBundle\Application\Bus\CommandHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

final readonly class PlaceOrderHandler implements CommandHandler
{
    public function __construct(private Orders $orders)
    {
    }

    #[AsMessageHandler]
    public function __invoke(PlaceOrder $command): void
    {
    }
}

?>
