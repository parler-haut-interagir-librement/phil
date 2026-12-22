<!-- phil-dev source-sha256=01398fc6d6c1d1006f067dafec769850ed992460756f1119e8f4c722953e6166 -->
# Installation

```sh
composer require phil/mcp-bundle
```

Avec Symfony Flex, la recette enregistre le bundle et écrit `config/packages/phil_mcp.yaml`, le serveur éteint. Sans
elle, enregistrez le bundle à côté de symfony/mcp-bundle dans `config/bundles.php` :

```php
Symfony\AI\McpBundle\McpBundle::class => ['all' => true],
Phil\McpBundle\PhilMcpBundle::class => ['all' => true],
```

## Le serveur MCP

symfony/mcp-bundle construit les serveurs ; le bundle ajoute les outils du site à chacun d'eux. Un serveur doit exposer
au moins une sorte d'élément, ce que `'*'` couvre même quand l'application n'en déclare aucun à elle :

```yaml
# config/packages/mcp.yaml
mcp:
    servers:
        site:
            registry: '*'
            transports:
                http: true
```

## Les jetons d'API

Un appel sur HTTP est authentifié par un jeton d'API de phil/api-keys-bundle, au travers de l'authentification
`access_token` de Symfony sur la route du serveur, `/mcp/<nom>` par défaut :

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

Les portées vont dans son catalogue, celle du serveur (`mcp` par défaut) et celle de chaque outil :

```yaml
# config/packages/phil_api_keys.yaml
phil_api_keys:
    scopes:
        mcp: { description: 'Lets an AI agent reach the site''s MCP server.' }
        events:read: { description: 'Lets an agent list the events.' }
```

Une requête qu'aucun jeton n'a authentifiée n'appelle rien. Un serveur lancé sur STDIO depuis la console n'a pas de
jeton : il n'appelle que ce que `local_scopes` lui accorde, c'est-à-dire rien par défaut.

## OAuth 2.1

Un agent qui découvre le serveur et obtient son propre jeton passe par OAuth 2.1, comme MCP le décrit : le pare-feu
valide alors les jetons d'un serveur d'autorisation. L'[Autorisation](authorization.md) le montre.

## La page des approbations

```yaml
# config/routes/phil_mcp.yaml
phil_mcp:
    resource: '@PhilMcpBundle/config/routes.php'
    prefix: /account/agents
```

Derrière le pare-feu où les membres se connectent, avec Twig, symfony/security-csrf et symfony/routing. Voir
[Règles](rules.md#approbations).

## L'allumer

```yaml
# config/packages/phil_mcp.yaml
phil_mcp:
    enabled: true
```

Le paquet demande PHP 8.5 ou plus récent, Symfony 8.2 avec symfony/lock, symfony/mcp-bundle 1.0 (bêta), mcp/sdk 0.9 et
phil/api-keys-bundle 0.3. symfony/console ajoute les commandes des approbations ; Twig, symfony/security-csrf et
symfony/routing la page ; phil/audit-bundle la piste.
