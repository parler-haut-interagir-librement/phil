<?php

declare(strict_types=1);

/*
 * Any bytes read as a visitor's answer, a bracket key or a stored signal: refused with InvalidAgeSignal, or read back
 * exactly as it was written, and decided by a gate without another error.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\AgeGate\AgeBracket;
use Phil\AgeGate\AgeBrackets;
use Phil\AgeGate\AgeDecision;
use Phil\AgeGate\AgeGate;
use Phil\AgeGate\AgeSignal;
use Phil\AgeGate\AssuranceMethod;
use Phil\AgeGate\Exception\InvalidAgeSignal;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$brackets = new AgeBrackets(13, 14, 16, 18);
$gate = new AgeGate(16, $brackets);

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($brackets, $gate): void {
    try {
        $chosen = $brackets->choose($input);
        if (!in_array($chosen, $brackets->brackets, true) || $chosen->key() !== $input) {
            throw new LogicException('An answer gave a bracket that is not offered.');
        }
        if (AgeDecision::Undetermined === $gate->decide(new AgeSignal($chosen, AssuranceMethod::SelfDeclaration, new DateTimeImmutable()))) {
            throw new LogicException('A bracket offered left the gate undetermined.');
        }
    } catch (InvalidAgeSignal) {
    }

    try {
        if (AgeBracket::fromKey($input)->key() !== $input) {
            throw new LogicException('A bracket key does not write back as it was read.');
        }
    } catch (InvalidAgeSignal) {
    }

    try {
        $data = json_decode($input, true, 4, \JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return;
    }

    try {
        $signal = AgeSignal::fromArray($data);
    } catch (InvalidAgeSignal) {
        return;
    }

    if ($signal->toArray() !== $data) {
        throw new LogicException('A stored signal does not write back as it was read.');
    }
    $gate->decide($signal);
});
