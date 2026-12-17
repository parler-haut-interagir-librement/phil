# Authorization

The MCP server is an OAuth 2.1 resource server, as the
[authorization of MCP](https://modelcontextprotocol.io/specification/2025-11-25/basic/authorization) asks of a server
over HTTP. Symfony 8.2 does the protocol in the firewall; the bundle makes sure no endpoint of symfony/mcp-bundle
answers a request without an access token granting `access_scope`.

## What the agent goes through

1. The agent calls the server without a token. The firewall answers 401 with
   `WWW-Authenticate: Bearer resource_metadata="https://example.com/.well-known/oauth-protected-resource/mcp/site"`.
2. The agent reads that document, the protected resource metadata of RFC 9728: the resource, the authorization
   servers that issue its tokens, the scopes.
3. The agent gets a token from the authorization server: the authorization code with PKCE (`S256`), naming the
   resource in its `resource` parameter (RFC 8707), so that the token's audience is this server and no other.
4. The agent calls again with `Authorization: Bearer`. The firewall checks the signature, the issuer, the audience and
   the lifetime; a token for another resource is refused, which is the token passthrough MCP forbids.
5. A token without the scope `mcp` is answered 403 with `error="insufficient_scope", scope="mcp"`.

Then every tool call goes through the site's [rules](rules.md), with the scopes of the token.

## The firewall

phil/identity-provider-bundle is an authorization server that fits: it supports only `S256` for PKCE, and gives a token
the audience of the `resource` its client registered. Any issuer of signed JWT access tokens does as well.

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

Without an `audience` of its own, the `oidc` handler takes the `resource` as the audience it accepts. The route of
the metadata, `/.well-known/oauth-protected-resource/mcp/site`, must stay outside any firewall that asks for a token.

The access tokens of phil/api-keys-bundle still work beside OAuth: [Installation](installation.md) shows that
firewall. One firewall takes one `token_handler`; a site that wants both gives them two paths.

## The bundle's part

- `RequireAccessToken` listens to every request after the firewall. On a route `_mcp_endpoint_<server>` it asks for
  `OAUTH2_SCOPE(<access_scope>)`, Symfony's attribute for a scope of the access token, and refuses otherwise. The
  firewall turns the refusal into the 401 or the 403 above. A site that forgets the `access_control` line is still
  covered; a CORS preflight passes. Without Symfony's security, every request is answered 401.
- `TokenCallerResolver` names the caller of an OAuth token `oauth:` and its account, with the scopes it was granted.
  A session signed in by a form is no caller: an agent needs an access token.

`require_access_token: false` removes the listener, for a server whose tools only read public data. The rules of every
call stay.
