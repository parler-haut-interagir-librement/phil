<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Infrastructure\DependencyInjection;

use Phil\PrivacyBundle\Application\Contract\AnonymizationRegister;
use Phil\PrivacyBundle\Application\Handler\RemindAnonymizationReassessmentsHandler;
use Phil\PrivacyBundle\Application\Message\RemindAnonymizationReassessments;
use Phil\PrivacyBundle\Infrastructure\Console\AnonymizationCommand;
use Phil\PrivacyBundle\Infrastructure\Console\AnonymizationsCommand;
use Phil\PrivacyBundle\Infrastructure\Database\DbalAnonymizationRegister;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The register of anonymizations, turned on in the configuration: its store, its two commands and the handler of the
 * reminder. `PrivacyServicesPass` fails the build when its store or the clock is missing.
 *
 * @phpstan-type RegisterConfig array{enabled: bool, store: string|null, reassess_every: string, reminder_frequency: string}
 */
final class AnonymizationRegisterServices
{
    private function __construct()
    {
    }

    /**
     * @param RegisterConfig $config
     */
    public static function load(array $config, ServicesConfigurator $services, Reference $connection): void
    {
        if (!$config['enabled']) {
            return;
        }

        RightsServices::duration('anonymization_register.reassess_every', $config['reassess_every']);

        $services->set(DbalAnonymizationRegister::class)->args([$connection]);
        $services->alias(AnonymizationRegister::class, $config['store'] ?? DbalAnonymizationRegister::class)->public();
        $services->set(RemindAnonymizationReassessmentsHandler::class)
            ->args([new Reference(AnonymizationRegister::class), new Reference('clock'), new Reference('logger')])
            ->tag('messenger.message_handler', ['handles' => RemindAnonymizationReassessments::class]);

        if (class_exists(Command::class)) {
            $services->set(AnonymizationCommand::class)->args([new Reference(AnonymizationRegister::class), new Reference('clock'), $config['reassess_every']])->tag('console.command');
            $services->set(AnonymizationsCommand::class)->args([new Reference(AnonymizationRegister::class), new Reference('clock')])->tag('console.command');
        }
    }
}
