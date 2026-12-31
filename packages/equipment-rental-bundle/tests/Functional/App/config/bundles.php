<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\EquipmentRentalBundle\PhilEquipmentRentalBundle;
use Phil\MoneyBundle\PhilMoneyBundle;
use Phil\StockroomBundle\PhilStockroomBundle;
use Phil\UxKitBundle\PhilUxKitBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    TwigComponentBundle::class => ['all' => true],
    PhilMoneyBundle::class => ['all' => true],
    PhilStockroomBundle::class => ['all' => true],
    PhilUxKitBundle::class => ['all' => true],
    PhilEquipmentRentalBundle::class => ['all' => true],
];
