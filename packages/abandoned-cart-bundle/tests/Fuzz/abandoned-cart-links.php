<?php

declare(strict_types=1);

/*
 * What a visitor or a form hands the library, as any string: an address to watch a cart for, the language of the
 * customer, and the tokens of the two links of a reminder. An address is read or refused with InvalidAbandonedCart,
 * nothing else; one read is 254 octets at most, its domain in lowercase, and reads back to itself. A language is read
 * or refused the same way; one read is a locale of letters, digits and underscores, and reads back to itself. A token other than the one the reminder carried neither
 * reopens the cart nor withdraws a consent, and never throws.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\AbandonedCartBundle\Application\AbandonedCarts;
use Phil\AbandonedCartBundle\Application\Port\ReminderSender;
use Phil\AbandonedCartBundle\Application\ReminderConsents;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentSource;
use Phil\AbandonedCartBundle\Domain\CustomerLanguage;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\Exception\InvalidAbandonedCart;
use Phil\AbandonedCartBundle\Domain\Reminder;
use Phil\AbandonedCartBundle\Domain\SenderIdentity;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryConsentLedger;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryWatchedCarts;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\Money\Currency;
use Phil\Money\Money;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$at = new DateTimeImmutable('2026-12-08T12:00:00Z');
$cart = Order::open('C-1', Currency::of('CAD'));
$price = Money::of(1_000, Currency::of('CAD'));
$cart->add(Sellable::of(SellableReference::of('product', 'dice'), 'Dice', $price, 'goods'), 1, $price);
$orders = new readonly class($cart) implements OrderRepository {
    public function __construct(private Order $cart)
    {
    }

    public function find(string $number): ?Order
    {
        return $number === $this->cart->number ? $this->cart : null;
    }

    public function add(Order $order): void
    {
    }
};
$sender = new class implements ReminderSender {
    public ?Reminder $reminder = null;

    public function send(Reminder $reminder): void
    {
        $this->reminder = $reminder;
    }
};
$consents = new ReminderConsents(new InMemoryConsentLedger());
$address = EmailAddress::fromString('ann@example.org');
$consents->give($address, ConsentSource::Checkout, 'Remind me of my cart.', $at->modify('-1 day'));
$carts = new AbandonedCarts(new InMemoryWatchedCarts(), $orders, $consents, $sender, new SenderIdentity('Shop', 'Address', 'Contact'), new LockFactory(new InMemoryStore()));
$carts->watch($cart, $address->value, $at->modify('-12 hours'));
$carts->sweep($at);

if (!$sender->reminder instanceof Reminder) {
    throw new LogicException('The cart of the fuzz target is not reminded of.');
}

$reminder = $sender->reminder;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($carts, $consents, $address, $reminder, $at): void {
    try {
        $read = EmailAddress::fromString($input);

        $domain = strrpos($read->value, '@');

        if (strlen($read->value) > EmailAddress::MAX_LENGTH || false === $domain || substr($read->value, $domain) !== strtolower(substr($read->value, $domain))) {
            throw new LogicException('An address read is too long, or its domain is not in lowercase.');
        }

        if (EmailAddress::fromString($read->value)->value !== $read->value) {
            throw new LogicException('An address read does not read back to itself.');
        }
    } catch (InvalidAbandonedCart) {
    }

    try {
        $language = CustomerLanguage::fromString($input)->value;

        if (1 !== preg_match('/^[a-z]{2,3}(_[A-Z][a-z]{3})?(_[A-Z]{2}|_[0-9]{3})?$/D', $language) || CustomerLanguage::fromString($language)->value !== $language) {
            throw new LogicException('A language read is not a locale, or does not read back to itself.');
        }
    } catch (InvalidAbandonedCart) {
    }

    if ($input === $reminder->reopenToken || $input === $reminder->unsubscribeToken) {
        return;
    }

    if (null !== $carts->reopen($input, $at) || $carts->unsubscribe($input, $at) || !$consents->allows($address)) {
        throw new LogicException('A token the reminder did not carry reopened the cart or withdrew the consent.');
    }
});
