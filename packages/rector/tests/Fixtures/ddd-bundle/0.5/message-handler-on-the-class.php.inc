<?php

namespace App\Ordering;

use Phil\DddBundle\Application\Bus\CommandHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(priority: 5)]
final readonly class PlaceOrderHandler implements CommandHandler
{
    public function __invoke(PlaceOrder $command): void
    {
    }
}

?>
