<?php

declare(strict_types=1);

/*
 * One racer of ServerTestCase: connects to the server, waits until the starting file exists, does its action, and
 * prints what came of it: "done", the answer, the refusal, or the class of the exception.
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\PodcastBundle\Domain\ValueObject\EpisodeDetails;
use Phil\PodcastBundle\Tests\Unit\Fixture\World;
use Phil\TimedText\TranscriptFormat;

// The monorepo's, or that of the package installed alone.
foreach ([dirname(__DIR__, 4).'/vendor/autoload.php', dirname(__DIR__, 2).'/vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require $autoload;

        break;
    }
}

$arguments = is_array($_SERVER['argv'] ?? null) ? array_map(static fn (mixed $argument): string => is_string($argument) ? $argument : '', array_values($_SERVER['argv'])) : [];
[, $url, $action, $target, $name, $barrier] = [...$arguments, '', '', '', '', '', ''];
$connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
$connection->getServerVersion();
$world = new World($connection, create: false);
$count = static fn (): string => var_export($world->log->count($target, '2027-03-20', $name), true);
$deadline = microtime(true) + 10.0;

while (!file_exists($barrier) && microtime(true) < $deadline) {
    usleep(500);
}

try {
    $done = match ($action) {
        'count' => $count(),
        'count-inside' => $connection->transactional(static function () use ($world, $count, $target): string {
            $world->log->count(strrev($target), '2027-03-20', 'racer-'.getmypid());

            return $count();
        }),
        'create' => $world->podcasts->create($target, World::show()),
        'add' => $world->episodes->add($target, $name, new EpisodeDetails('One')),
        'issue' => $world->feeds->issue($target, $name),
        'transcript' => $world->texts->saveTranscript($target, $name, "WEBVTT\n\n00:00.000 --> 00:01.000\nHello\n", TranscriptFormat::WebVtt),
        'remove' => $world->episodes->remove($target),
        default => throw new LogicException('No such action.'),
    };
    echo is_string($done) ? $done : 'done', "\n";
} catch (InputRefused $refused) {
    echo $refused->refusal->value, "\n";
} catch (Exception $exception) {
    echo new ReflectionClass($exception)->getShortName(), "\n";
}
