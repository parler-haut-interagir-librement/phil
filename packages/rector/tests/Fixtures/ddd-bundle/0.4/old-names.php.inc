<?php

namespace App\Ordering;

use Phil\DddBundle\Application\Bus\CommandHandler;
use Phil\DddBundle\Domain\Exception\InvalidValue;

final readonly class PlaceOrderHandler implements CommandHandler
{
    public function __invoke(PlaceOrder $command): void
    {
    }
}

?>
