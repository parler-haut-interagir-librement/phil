<?php

declare(strict_types=1);

use Phil\McpBundle\Infrastructure\Http\ApprovalsController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The page where the owner of the tokens approves the calls of their agents, imported by the application under the
 * prefix of its choice, behind the firewall where its members sign in — never the one of the MCP server, whose access
 * tokens the page refuses:
 *
 *     phil_mcp:
 *         resource: '@PhilMcpBundle/config/routes.php'
 *         prefix: /account/agents
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(ApprovalsController::LIST_ROUTE, '/approvals')
        ->controller([ApprovalsController::class, 'list'])
        ->methods(['GET']);
    $routes->add(ApprovalsController::DECIDE_ROUTE, '/approvals/{id}')
        ->controller([ApprovalsController::class, 'decide'])
        ->requirements(['id' => '[0-9a-f]{20}'])
        ->methods(['POST']);
};
