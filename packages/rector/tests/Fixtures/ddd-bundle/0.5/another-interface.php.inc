<?php

namespace App\Ordering;

interface CommandHandler
{
}

final readonly class PlaceOrderHandler implements CommandHandler
{
    public function __invoke(PlaceOrder $command): void
    {
    }
}

?>
