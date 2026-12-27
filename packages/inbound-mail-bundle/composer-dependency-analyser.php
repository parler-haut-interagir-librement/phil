<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The package's declared dependencies, checked against the package installed on its own.
 *
 * - The Webhook component, the RemoteEvent component it hands its events to, and HttpFoundation, whose request it
 *   parses, and phil/safe-http, which reads its body to the ceiling, are optional: the parsers and
 *   `InboundMailConsumer` are registered only when the application has `symfony/webhook`.
 * - The HTTP client contracts and openssl serve `SesRequestParser` alone, registered with `webhook.ses`.
 * - phil/helpdesk-bundle and the phil/conversation-bundle it stands on serve `HelpdeskReplies` alone, registered with
 *   `helpdesk`.
 * - symfony/event-dispatcher names no class of `src/`: the events go to the container's `event_dispatcher`, which the
 *   kernel registers only when the component is required.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->ignoreErrorsOnPackages(['phil/conversation-bundle', 'phil/helpdesk-bundle', 'phil/safe-http', 'symfony/http-client-contracts', 'symfony/http-foundation', 'symfony/remote-event', 'symfony/webhook'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnPackages(['symfony/event-dispatcher'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    ->ignoreErrorsOnExtension('ext-openssl', [ErrorType::SHADOW_DEPENDENCY]);
