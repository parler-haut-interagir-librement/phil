<?php

declare(strict_types=1);

/*
 * One request of the races of the integration tests, in its own process and on its own connection: it prints `ready`,
 * waits for a line on its input, does what is asked, and prints what became of it.
 *
 *     php race.php <database URL> register <device> <serial>
 *     php race.php <database URL> change <serial> <times>
 */
use App\Wallet\DbalPassRegistry;
use Phil\WalletPasses\Tests\Integration\App\ExampleKernel;
use Phil\WalletPasses\Tests\Unit\Fixture\Authority;
use Symfony\Component\Clock\NativeClock;

$package = dirname(__DIR__, 2);
$autoload = array_find([$package.'/../../vendor/autoload.php', $package.'/vendor/autoload.php'], static fn (string $file): bool => is_file($file));
$arguments = array_values(array_filter((array) ($_SERVER['argv'] ?? []), is_string(...)));

if (null === $autoload || 5 !== count($arguments)) {
    fwrite(\STDERR, "Usage: php race.php <database URL> register|change <subject> <argument>\n");

    exit(2);
}

require $autoload;

[, $url, $action, $subject, $argument] = $arguments;
$registry = new DbalPassRegistry(ExampleKernel::connect($url), new NativeClock());
$registry->tokenKey(Authority::TYPE, $subject);

echo "ready\n";
fgets(\STDIN);

try {
    if ('register' === $action) {
        echo $registry->register($subject, bin2hex(random_bytes(8)), Authority::TYPE, $argument) ? 'new' : 'known';
    } else {
        for ($time = 0; $time < (int) $argument; ++$time) {
            $registry->markChanged(Authority::TYPE, $subject);
        }

        echo 'changed';
    }
} catch (Throwable $throwable) {
    echo $throwable::class.': '.$throwable->getMessage();
}
