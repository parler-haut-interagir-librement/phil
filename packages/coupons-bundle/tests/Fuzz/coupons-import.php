<?php

declare(strict_types=1);

/*
 * The import of a CSV file of codes, on files nobody wrote: it refuses one with InvalidCoupon only, never another
 * failure, and every coupon it accepts holds terms that read back as they were written.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\CouponsBundle\Application\Imports;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Domain\Terms;
use Phil\CouponsBundle\Infrastructure\Csv\CsvRows;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponStore;
use Symfony\Component\Clock\MockClock;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$store = new InMemoryCouponStore();
$store->addOffer(Offer::percentage('fuzz', 10));
$imports = new Imports($store, new MockClock('2026-12-11 10:00:00 UTC'));
$file = tempnam(sys_get_temp_dir(), 'coupons-import');

if (false === $file) {
    throw new RuntimeException('No temporary file.');
}

register_shutdown_function(static fn (): bool => @unlink($file));

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($imports, $file): void {
    file_put_contents($file, $input);

    try {
        $coupons = $imports->prepare('fuzz', CsvRows::read($file, ','));
    } catch (InvalidCoupon) {
        return;
    }

    foreach ($coupons as $coupon) {
        if ($coupon->terms->toArray() !== Terms::fromArray($coupon->terms->toArray())->toArray()) {
            throw new LogicException(sprintf('The terms of %s are not read back.', $coupon->code->value));
        }
    }
});
