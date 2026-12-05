<?php

declare(strict_types=1);

/*
 * The reading of notifications nobody wrote: a Stripe-Signature header and a body, verified, then read as an event and
 * interpreted. Each input gives a reading within its bounds or InvalidNotification — never another exception: a
 * notification read is about an object of the kind its type says, names its PaymentIntent when it is a refund or a
 * dispute, and carries a positive amount exactly when it is a refund; an ignored one names neither a PaymentIntent nor
 * an amount, and always makes a PaymentNotification::ignored(), whatever its type.
 *
 * The input is split at its first line break: the header before it, the body after it. The body is also read unsigned,
 * as StripeNotifications::interpret() reads an event once verified, so that the fuzzer reaches past the signature.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeEvent;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeNotifications;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeReading;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\WebhookSignature;
use Phil\Money\Money;
use Symfony\Component\Clock\MockClock;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$signature = new WebhookSignature(['whsec_FuzzSigningSecretOfTheEndpoint'], new MockClock('@1795176000'));

$check = static function (StripeReading $reading): void {
    if (1 !== preg_match('/^[a-z]{1,10}_[A-Za-z0-9_]{1,240}$/D', $reading->id)) {
        throw new LogicException('A notification was read with an id out of its bounds.');
    }

    if ($reading->isIgnored()) {
        if (null !== $reading->paymentIntent || $reading->amount instanceof Money) {
            throw new LogicException('An ignored notification was read with a PaymentIntent or an amount.');
        }

        // Throws InvalidValue, which the fuzzer reports, for an id or a type a notification cannot hold.
        PaymentNotification::ignored($reading->id, $reading->type);

        return;
    }

    if ((PaymentEvent::Refunded === $reading->event) !== ($reading->amount instanceof Money && $reading->amount->isPositive())) {
        throw new LogicException('A positive amount was read for anything but a refund, or a refund without one.');
    }

    $kind = $reading->object->string('object');

    if (in_array($reading->event, [PaymentEvent::Refunded, PaymentEvent::DisputeOpened, PaymentEvent::DisputeWon, PaymentEvent::DisputeLost], true) && null === $reading->paymentIntent) {
        throw new LogicException('A refund or a dispute was read without its PaymentIntent.');
    }

    if (!in_array($kind, ['payment_intent', 'checkout.session', 'refund', 'dispute'], true)) {
        throw new LogicException('An event was read about an object of another kind.');
    }
};

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($signature, $check): void {
    [$header, $body] = explode("\n", $input, 2) + [1 => ''];

    try {
        $signature->verify($body, [WebhookSignature::HEADER => [$header]]);

        throw new LogicException('A signature verified without the secret.');
    } catch (InvalidNotification) {
    }

    try {
        $check(StripeNotifications::interpret(StripeEvent::fromPayload($body)));
    } catch (InvalidNotification) {
    }
});
$config->setMaxLen(8192);
