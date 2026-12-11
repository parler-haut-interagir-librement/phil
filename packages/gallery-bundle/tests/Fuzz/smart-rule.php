<?php

declare(strict_types=1);

/*
 * A stored smart rule, as an album keeps it in its JSON column, read strictly: any input is refused with
 * InvalidGallery alone, or read as a rule that writes itself back the same, and reads back from what it wrote.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\GalleryBundle\Domain\Exception\InvalidGallery;
use Phil\GalleryBundle\Domain\ValueObject\SmartRule;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $stored = json_decode($input, true);

    if (!is_array($stored)) {
        return;
    }

    try {
        $rule = SmartRule::fromArray($stored);
    } catch (InvalidGallery) {
        return;
    }

    $written = $rule->toArray();

    if (SmartRule::fromArray($written)->toArray() !== $written) {
        throw new LogicException('A smart rule does not read back what it wrote.');
    }

    if (count($rule->tags) > SmartRule::MAX_TERMS || count($rule->categories) > SmartRule::MAX_TERMS || (!$rule->namesTerms() && !$rule->takenFrom instanceof DateTimeImmutable && !$rule->takenUntil instanceof DateTimeImmutable)) {
        throw new LogicException('A smart rule kept breaks its bounds.');
    }
});
