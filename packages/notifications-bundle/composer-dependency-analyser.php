<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The bundle's declared dependencies, checked against the bundle installed on its own.
 *
 * The optional integrations are used by the production code but only required in development and suggested: the
 * bundle registers each only when it is installed — Messenger for the bus, Mercure for live toasts, Routing for the
 * endpoints' URLs, Scheduler, Console, Mailer and the Twig bridge for the schedule, the purge command and the digest,
 * the Twig components and Twig for the page of the digest's signed link, the ORM for the schema listener,
 * minishlink/web-push with Symfony HttpClient and Asset for Web Push, phil/idempotency, phil/circuit-breaker and
 * symfony/rate-limiter for the window of duplicates, the circuits and the rate limit of a delivery,
 * phil/standard-webhooks-bundle for the endpoint of a network, the bridges of Slack and Discord for the options that
 * keep a chat message from calling anyone, phil/privacy-bundle for the export and the erasure, and phil/sms-bundle
 * with phil/phone for the withdrawn consents to the texts.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages([
        'doctrine/orm',
        'minishlink/web-push',
        'phil/circuit-breaker',
        'phil/idempotency',
        'phil/phone',
        'phil/privacy-bundle',
        'phil/sms-bundle',
        'phil/standard-webhooks-bundle',
        'symfony/asset',
        'symfony/console',
        'symfony/discord-notifier',
        'symfony/http-client',
        'symfony/http-client-contracts',
        'symfony/mailer',
        'symfony/mercure',
        'symfony/messenger',
        'symfony/mime',
        'symfony/rate-limiter',
        'symfony/routing',
        'symfony/scheduler',
        'symfony/slack-notifier',
        'symfony/twig-bridge',
        'symfony/ux-twig-component',
        'twig/twig',
    ], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnExtensions(['ext-openssl'], [ErrorType::DEV_DEPENDENCY_IN_PROD]);
