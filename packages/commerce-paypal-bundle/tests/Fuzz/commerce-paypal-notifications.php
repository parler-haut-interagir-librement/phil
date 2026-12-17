<?php

declare(strict_types=1);

/*
 * The reading of webhook bodies nobody wrote, as PayPal's verification would have passed them: read as an event, then
 * interpreted. Each input gives a reading within its bounds or InvalidNotification — never another exception: an
 * ignored reading names no order, capture, intent nor amount, and makes a PaymentNotification::ignored(); an approval
 * names its order and its intent; a capture completed or a refund carries a positive amount, no other event does; a
 * refund names its order or its capture, every other event its order; and what a reading names makes a notification.
 *
 * The verification itself is PayPal's, over the network: the fuzzer reaches past it, as PayPalPaymentGateway::read()
 * does once PayPal answered SUCCESS.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalEvent;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalIds;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalNotifications;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalReading;
use Phil\Money\Money;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$check = static function (PayPalReading $reading): void {
    if ($reading->isIgnored()) {
        if (null !== $reading->order || null !== $reading->capture || null !== $reading->intent || $reading->amount instanceof Money) {
            throw new LogicException('An ignored notification was read with an order, a capture, an intent or an amount.');
        }

        // Throws InvalidValue, which the fuzzer reports, for an id or a type a notification cannot hold.
        PaymentNotification::ignored($reading->id, $reading->type);

        return;
    }

    if (null !== $reading->intent && (PaymentEvent::Processing !== $reading->event || null === $reading->order || !in_array($reading->intent, ['CAPTURE', 'AUTHORIZE'], true))) {
        throw new LogicException('An approval was read without its order or its intent.');
    }

    $carries = in_array($reading->event, [PaymentEvent::Captured, PaymentEvent::Refunded], true);

    if ($carries !== ($reading->amount instanceof Money && $reading->amount->isPositive())) {
        throw new LogicException('A positive amount was read for anything but a capture or a refund, or one of them without it.');
    }

    if ((null === $reading->order) === (null === $reading->capture) || (null !== $reading->capture && PaymentEvent::Refunded !== $reading->event)) {
        throw new LogicException('A reading names its order, or a refund its capture instead.');
    }

    if (null !== $reading->capture && !PayPalIds::is($reading->capture)) {
        throw new LogicException('A capture was read that is no PayPal id.');
    }

    // Throws InvalidValue for an order or an event a notification cannot hold.
    PaymentNotification::of($reading->id, $reading->order ?? 'CAPTURED-ORDER', $reading->event ?? PaymentEvent::Ignored, $reading->amount);
};

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($check): void {
    try {
        $check(PayPalNotifications::interpret(PayPalEvent::fromPayload($input)));
    } catch (InvalidNotification) {
    }
});
$config->setMaxLen(8192);
