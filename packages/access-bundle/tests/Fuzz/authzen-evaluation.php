<?php

declare(strict_types=1);

/*
 * The AuthZEN evaluation, on JSON nobody wrote: whatever it reads, it gives a decision, true only for the one member
 * whose tuples allow it, or throws the bundle's InvalidAccess, and nothing else.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\AccessBundle\Application\AuthZenEvaluation;
use Phil\AccessBundle\Domain\Exception\InvalidAccess;
use Phil\AccessBundle\Domain\Status\Visibility;
use Phil\AccessBundle\Domain\ValueObject\MemberId;
use Phil\AccessBundle\Tests\Fixtures\Page;
use Phil\AccessBundle\Tests\Fixtures\Stage;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$stage = new Stage();
$stage->items->register(new Page('1'), MemberId::of('olga'), Visibility::Owner);
$evaluation = new AuthZenEvaluation($stage->access);

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($evaluation): void {
    $request = json_decode($input, true);

    if (!is_array($request)) {
        return;
    }

    try {
        $decision = $evaluation->evaluate($request);
    } catch (InvalidAccess) {
        return;
    }

    $allowed = 'olga' === $request['subject']['id'] && 'member' === $request['subject']['type']
        && '1' === $request['resource']['id'] && 'page' === $request['resource']['type'];

    if ($decision !== ['decision' => $allowed]) {
        throw new LogicException('A decision was given that the tuples do not hold.');
    }
});
$config->setMaxLen(400);
