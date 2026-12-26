<?php

declare(strict_types=1);

/*
 * The console of an application, for the test of the Mate tool: phil:secrets-rotation:status on three rings with keys,
 * whose materials, in hexadecimal, it writes to `materials` in the directory it runs in, for the test to look for them.
 */

use Phil\SecretsRotationBundle\Infrastructure\Console\StatusCommand;
use Phil\SecretsRotationBundle\Tests\Fixtures\Rings;
use Symfony\Component\Console\Application;

foreach ([__DIR__.'/../../vendor/autoload.php', __DIR__.'/../../../../vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require $autoload;

        break;
    }
}

$rings = new Rings();
$rings->rotator->initialize('cookies');
$rings->rotator->initialize('payments');
$rings->rotator->compromise('payments');
$materials = [];

foreach (['cookies', 'payments'] as $secret) {
    foreach ($rings->store->load($secret)?->keys() ?? [] as $key) {
        $materials[] = bin2hex($key->material());
    }
}

file_put_contents(getcwd().'/materials', implode("\n", $materials));
$application = new Application();
$application->addCommand(new StatusCommand($rings->rotator, $rings->inventory));
$application->setAutoExit(false);
exit($application->run());
