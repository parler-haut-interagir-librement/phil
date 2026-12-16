<?php

declare(strict_types=1);

/*
 * A submission built from any bytes, split on newlines into its facts, and assessed by every built-in signal: it is
 * refused with InvalidSubmission, or assessed into a score of 0 to 100 whose findings never hold the email address or
 * the IP address.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\FraudSignals\CountrySource;
use Phil\FraudSignals\Digester;
use Phil\FraudSignals\DomainList;
use Phil\FraudSignals\Exception\InvalidSubmission;
use Phil\FraudSignals\FraudAssessor;
use Phil\FraudSignals\InMemoryCounterStore;
use Phil\FraudSignals\IpRangeList;
use Phil\FraudSignals\Policy;
use Phil\FraudSignals\Signal\CardAttempts;
use Phil\FraudSignals\Signal\CountryMismatch;
use Phil\FraudSignals\Signal\ListedEmailDomain;
use Phil\FraudSignals\Signal\ListedIp;
use Phil\FraudSignals\Signal\Velocity;
use Phil\FraudSignals\Submission;
use Phil\FraudSignals\VelocityKey;
use Symfony\Component\Clock\MockClock;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$digester = new Digester(str_repeat('k', 32));
$store = new InMemoryCounterStore(new MockClock('2026-12-04 10:00:00'), 1000);
$signals = [
    new CountryMismatch(CountrySource::Billing, CountrySource::Shipping, 20),
    new CountryMismatch(CountrySource::Ip, CountrySource::Declared, 20),
    new CardAttempts(3, 30),
    new ListedIp('tor', IpRangeList::fromText("198.51.100.0/24\n2001:db8::/32"), 15),
    new ListedEmailDomain('disposable', DomainList::fromText('example.test'), 25),
];

foreach (VelocityKey::cases() as $key) {
    $signals[] = new Velocity($key, $digester, $store, 1, 60, 20);
}

$assessor = new FraudAssessor($signals, Policy::of(observing: ['ip.tor']));

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($assessor): void {
    [$email, $ip, $billing, $shipping, $declared, $ipCountry, $address, $attempts] = array_pad(explode("\n", $input, 8), 8, '');

    try {
        $submission = Submission::order(
            email: $email,
            ip: $ip,
            declaredCountry: $declared,
            billingCountry: $billing,
            shippingCountry: $shipping,
            ipCountry: $ipCountry,
            shippingAddress: $address,
            paymentFingerprint: $email,
            cardAttempts: '' === $attempts ? 0 : (int) $attempts,
        );
    } catch (InvalidSubmission) {
        return;
    }

    $assessment = $assessor->assess($submission);

    if ($assessment->score < 0 || $assessment->score > $assessment->observedScore || $assessment->observedScore > 100) {
        throw new LogicException('A score is out of its bounds.');
    }

    foreach ($assessment->findings as $finding) {
        foreach ([$submission->email, $submission->ip] as $fact) {
            if (null !== $fact && strlen($fact) > 3 && str_contains($finding->message.json_encode($finding->parameters), $fact)) {
                throw new LogicException('A finding holds a fact of the submission.');
            }
        }
    }
});
