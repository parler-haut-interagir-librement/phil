<?php

namespace App\Ordering;

use Phil\DddBundle\Application\Bus\CommandHandler;

abstract class PlaceOrderHandler implements CommandHandler
{
    public function __invoke(PlaceOrder $command): void
    {
    }
}

?>
