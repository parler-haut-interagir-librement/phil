<?php

declare(strict_types=1);

/*
 * The signed prefix of a content address on bytes nobody wrote: the check answers whatever it holds, nothing is thrown,
 * and no prefix is allowed but one this site signed, for its course, that has not expired.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\CoursesBundle\Application\ContentSignatures;
use Phil\CoursesBundle\Domain\ValueObject\CourseId;
use Symfony\Component\Clock\MockClock;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$signatures = new ContentSignatures(new MockClock('2026-11-13 10:00:00 UTC'), 'a fuzzing secret');
$course = '01a22254-3c30-786c-b162-dcd410db0fc2';
$signed = $signatures->prefix(CourseId::of($course), '01a22254-3c31-72fc-9211-202859a187ce');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($signatures, $course, $signed): void {
    if ($signatures->allows($input, $course) && $input !== $signed) {
        throw new LogicException('A prefix this site did not sign is allowed.');
    }

    if ($signatures->allows($input, $course.'0')) {
        throw new LogicException('A prefix is allowed for another course.');
    }
});
$config->setMaxLen(256);
