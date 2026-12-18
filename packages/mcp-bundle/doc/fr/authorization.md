<!-- phil-dev source-sha256=a404059c0785eaa8f25e7cb9477f387ae0488e21c691ade52f35b3278fc04435 -->
# Autorisation

Le serveur MCP est un serveur de ressources OAuth 2.1, comme
l'[autorisation de MCP](https://modelcontextprotocol.io/specification/2025-11-25/basic/authorization) le demande d'un
serveur sur HTTP. Symfony 8.2 fait le protocole dans le pare-feu ; le bundle s'assure qu'aucun point d'accès de
symfony/mcp-bundle ne répond à une requête sans jeton d'accès qui accorde `access_scope`.

## Ce que l'agent traverse

1. L'agent appelle le serveur sans jeton. Le pare-feu répond 401 avec
   `WWW-Authenticate: Bearer resource_metadata="https://example.com/.well-known/oauth-protected-resource/mcp/site"`.
2. L'agent lit ce document, les métadonnées de ressource protégée du RFC 9728 : la ressource, les serveurs
   d'autorisation qui émettent ses jetons, les portées.
3. L'agent obtient un jeton du serveur d'autorisation : le code d'autorisation avec PKCE (`S256`), en nommant la
   ressource dans son paramètre `resource` (RFC 8707), pour que l'audience du jeton soit ce serveur et nul autre.
4. L'agent rappelle avec `Authorization: Bearer`. Le pare-feu vérifie la signature, l'émetteur, l'audience et la durée
   de vie ; un jeton d'une autre ressource est refusé, ce qui est le relais de jeton que MCP interdit.
5. Un jeton sans la portée `mcp` reçoit 403 avec `error="insufficient_scope", scope="mcp"`.

Ensuite chaque appel d'outil passe par les [règles](rules.md) du site, avec les portées du jeton.

## Le pare-feu

phil/identity-provider-bundle est un serveur d'autorisation qui convient : il ne prend que `S256` pour PKCE, et donne à
un jeton l'audience de la `resource` que son client a enregistrée. Tout émetteur de jetons d'accès JWT signés fait
aussi l'affaire.

```yaml
# config/packages/security.yaml
security:
    firewalls:
        mcp:
            pattern: ^/mcp/
            stateless: true
            access_token:
                token_handler:
                    oidc:
                        issuers: ['https://accounts.example.com']
                        algorithms: ['ES256']
                        discovery:
                            base_uri: 'https://accounts.example.com'
                            cache: { id: cache.app }
                resource_metadata:
                    resource: 'https://example.com/mcp/site'
                    scopes_supported: [mcp]
                    resource_name: 'Example MCP server'
    access_control:
        - { path: ^/mcp/, roles: 'OAUTH2_SCOPE(mcp)' }
```

```yaml
# config/routes/security.yaml: serves the metadata of RFC 9728
security:
    resource: security.route_loader
    type: service
```

Sans `audience` à lui, le gestionnaire `oidc` prend la `resource` comme l'audience qu'il accepte. La route des
métadonnées, `/.well-known/oauth-protected-resource/mcp/site`, doit rester hors de tout pare-feu qui demande un jeton.

Les jetons d'accès de phil/api-keys-bundle fonctionnent encore à côté d'OAuth : l'[Installation](installation.md)
montre ce pare-feu. Un pare-feu prend un seul `token_handler` ; un site qui veut les deux leur donne deux chemins.

## La part du bundle

- `RequireAccessToken` écoute chaque requête après le pare-feu. Sur une route `_mcp_endpoint_<server>`, il demande
  `OAUTH2_SCOPE(<access_scope>)`, l'attribut de Symfony pour une portée du jeton d'accès, et refuse sinon. Le pare-feu
  change le refus en la 401 ou la 403 plus haut. Un site qui oublie la ligne `access_control` est quand même couvert ;
  une requête préalable CORS passe. Sans la sécurité de Symfony, chaque requête reçoit 401.
- `TokenCallerResolver` nomme l'appelant d'un jeton OAuth `oauth:` suivi de son compte, avec les portées qui lui ont été
  accordées. Une session ouverte par un formulaire n'est pas un appelant : un agent a besoin d'un jeton d'accès.

`require_access_token: false` retire l'écouteur, pour un serveur dont les outils ne lisent que des données publiques.
Les règles de chaque appel restent.
