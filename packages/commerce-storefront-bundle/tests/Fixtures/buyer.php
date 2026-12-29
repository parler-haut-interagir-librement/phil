<?php

declare(strict_types=1);

/*
 * One buyer of the stock race, in a process of its own: brings a cart to its review, says "ready", waits for a line on
 * its input, then places the order and prints how it ended. Arguments: the database's URL, then the SKUs, in the order
 * they are added to the cart.
 */

use Doctrine\ORM\EntityManagerInterface;
use Phil\CommerceBundle\Domain\Exception\OrderLocked;
use Phil\CommerceStorefrontBundle\Application\ActiveCart;
use Phil\CommerceStorefrontBundle\Application\Carts;
use Phil\CommerceStorefrontBundle\Application\CheckoutFlow;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestDelivery;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestKernel;

require dirname(__DIR__, 4).'/vendor/autoload.php';

[, $url] = $argv;
TestDelivery::$enabled = false;
$kernel = new TestKernel(TestKernel::STOCKED, false, $url);
$kernel->boot();

$container = $kernel->getContainer();
$carts = $container->get(Carts::class);
$flow = $container->get(CheckoutFlow::class);
$entityManager = $container->get('test.entity_manager');
assert($carts instanceof Carts && $flow instanceof CheckoutFlow && $entityManager instanceof EntityManagerInterface);

$token = null;

foreach (array_slice($argv, 2) as $sku) {
    $token = $carts->add($token, 'web', $sku, 1) ?? $token;
}

$active = $carts->current($token);
assert($active instanceof ActiveCart);
$flow->describe($active, EmailAddress::of('buyer@example.com'), ShippingAddress::of('Ada Lovelace', '1 Main Street', '', 'Montreal', 'QC', 'H2X 1Y4', 'CA'), false);
$active->order->choosePaymentMethod('offline');
$reviewed = $flow->fingerprint($active);

echo "ready\n";
fgets(\STDIN);

try {
    $flow->place($active, bin2hex(random_bytes(16)), 'offline', $reviewed);
    echo "placed\n";
} catch (OrderLocked) {
    echo $entityManager->isOpen() ? "refused\n" : "refused, closed\n";
} catch (Throwable $throwable) {
    echo $throwable::class.': '.$throwable->getMessage()."\n";
}
