<?php

declare(strict_types=1);

/*
 * One person of the concurrency test, in a process of their own: it loads the autoloader it is given, waits for the
 * instant everyone starts at, then joins the poll on a connection of its own. Its exit code says what happened: 0
 * joined, 3 refused by a full poll, 1 anything else.
 *
 *     php joiner.php <autoload.php> <database URL> <poll> <places> <start, microseconds>
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Phil\SchedulingPollBundle\Application\Exception\AnswerRefused;
use Phil\SchedulingPollBundle\Tests\Unit\Fixture\Fixtures;

$arguments = is_array($_SERVER['argv'] ?? null) ? array_map(static fn (mixed $argument): string => is_string($argument) ? $argument : '', $_SERVER['argv']) : [];
[, $autoload, $url, $poll, $places, $start] = $arguments + array_fill(0, 6, '');

require $autoload;

try {
    $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    $test = Fixtures::doctrine(Fixtures::entityManagerOn($connection, schema: false), maxRespondents: max(1, (int) $places));
    $connection->executeQuery('SELECT 1');

    while (hrtime(true) / 1000 < (int) $start) {
        usleep(100);
    }

    $test->polls->join($poll, 'Bob');

    exit(0);
} catch (AnswerRefused $answerRefused) {
    fwrite(\STDERR, $answerRefused->getMessage()."\n");

    exit($answerRefused->getMessage() === AnswerRefused::full((int) $places)->getMessage() ? 3 : 1);
} catch (Throwable $throwable) {
    fwrite(\STDERR, $throwable::class.': '.$throwable->getMessage()."\n");

    exit(1);
}
