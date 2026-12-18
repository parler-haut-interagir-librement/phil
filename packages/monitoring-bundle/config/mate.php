<?php

declare(strict_types=1);

use Phil\MonitoringBundle\Integration\Mate\MonitoringCapabilities;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;

// Loaded by Symfony AI Mate into its own container, through extra.ai-mate.includes of composer.json.
return static function (ContainerConfigurator $container): void {
    $container->services()
        ->set(MonitoringCapabilities::class)
        ->public()
        ->arg('$rootDir', param('mate.root_dir'));
};
