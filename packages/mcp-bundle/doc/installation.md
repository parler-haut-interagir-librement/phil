# Installation

```sh
composer require phil/mcp-bundle
```

With Symfony Flex, the recipe registers the bundle and writes `config/packages/phil_mcp.yaml`, the server off.
Without it, register the bundle beside symfony/mcp-bundle in `config/bundles.php`:

```php
Symfony\AI\McpBundle\McpBundle::class => ['all' => true],
Phil\McpBundle\PhilMcpBundle::class => ['all' => true],
```

## The MCP server

symfony/mcp-bundle builds the servers; the bundle adds the site's tools to every one of them. A server must expose at
least one kind of element, which `'*'` covers even when the application declares none of its own:

```yaml
# config/packages/mcp.yaml
mcp:
    servers:
        site:
            registry: '*'
            transports:
                http: true
```

## The API tokens

A call over HTTP is authenticated by an API token of phil/api-keys-bundle, through Symfony's `access_token`
authenticator on the route of the server, `/mcp/<name>` by default:

```yaml
# config/packages/security.yaml
security:
    firewalls:
        mcp:
            pattern: ^/mcp/
            stateless: true
            provider: app_users
            access_token:
                token_handler: phil_api_keys.token_handler
                token_extractors: [phil_api_keys.token_extractor]
```

The scopes go in its catalogue, the server's own (`mcp` by default) and each tool's:

```yaml
# config/packages/phil_api_keys.yaml
phil_api_keys:
    scopes:
        mcp: { description: 'Lets an AI agent reach the site''s MCP server.' }
        events:read: { description: 'Lets an agent list the events.' }
```

A request no token authenticated calls nothing. A server run over STDIO from the console has no token: it calls
only what `local_scopes` grants it, which is nothing by default.

## OAuth 2.1

An agent that discovers the server and gets its own token goes through OAuth 2.1, as MCP describes: the firewall then
validates the tokens of an authorization server instead. [Authorization](authorization.md) shows it.

## The page of the approvals

```yaml
# config/routes/phil_mcp.yaml
phil_mcp:
    resource: '@PhilMcpBundle/config/routes.php'
    prefix: /account/agents
```

Behind the firewall where the members sign in, with Twig, symfony/security-csrf and symfony/routing. See
[Rules](rules.md#approvals).

## Turning it on

```yaml
# config/packages/phil_mcp.yaml
phil_mcp:
    enabled: true
```

The package needs PHP 8.5 or later, Symfony 8.2 with symfony/lock, symfony/mcp-bundle 1.0 (beta), mcp/sdk 0.9 and
phil/api-keys-bundle 0.2. symfony/console adds the commands of the approvals; Twig, symfony/security-csrf and
symfony/routing the page; phil/audit-bundle the trail.
