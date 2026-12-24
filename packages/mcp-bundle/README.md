# phil/mcp-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/mcp-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/mcp-bundle)

**A site's MCP server on symfony/mcp-bundle: module tools, off by default, API key scopes, rate limits, writes approved
by a person, lethal trifecta refused.**

phil/mcp-bundle is a Symfony bundle that lets AI agents call the tools a site's modules declare, over the Model
Context Protocol, through the servers of symfony/mcp-bundle and the official PHP SDK. It brings no protocol of its own,
only the site's rules, checked before every call:

- the server is off until the site turns it on;
- the server is an OAuth 2.1 resource server, as MCP describes: a request without an access token granting its scope
  never reaches it;
- a call needs an access token — of phil/api-keys-bundle, or OAuth — holding the server's scope and the tool's own;
- each token has its rate limit;
- read-only first: the tools that change the site are not even listed until the site allows them, and each call of
  one then waits for the token's owner to approve it on a page of the site, then runs once, a lock keeping two
  identical calls from both using one approval;
- a session that would combine private data, text from outside the site and a way to send data out — the "lethal
  trifecta" — is refused the call that completes it, and without a session a token that reaches the three cannot send;
- every decision is logged with the tool and the caller, never with the arguments, and kept in the trail of
  phil/audit-bundle when it is installed.

A refusal reaches the agent as a tool error it can read, saying why.

## Status

| Part | State |
|---|---|
| `ToolDefinition`, `SiteTool` and the catalogue of the tools | Implemented and tested |
| `ToolCallGuard`: off by default, scopes, read-only, rate limit, lethal trifecta, logging | Implemented and tested |
| `Approvals`: a person's approval of each call that writes, under a lock of symfony/lock | Implemented and tested |
| The page where the token's owner approves, and the commands of the operator | Implemented and tested |
| OAuth 2.1 authorization of MCP: `RequireAccessToken`, OAuth callers, with Symfony's firewall | Implemented and tested |
| The journal in phil/audit-bundle | Implemented and tested |
| `SiteToolLoader`, the tools in every server of symfony/mcp-bundle | Implemented and tested |
| Configuration and Flex recipe | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, the bundle, the MCP server, the API tokens, the page. |
| [Authorization](doc/authorization.md) | OAuth 2.1 of MCP: the protected resource metadata, PKCE, the audience, the firewall. |
| [Configuration](doc/configuration.md) | Every option, with its default. |
| [Tools](doc/tools.md) | Declaring a tool: its definition, its scope, what it writes, what it exposes. |
| [Rules](doc/rules.md) | The checks of every call, in their order, approvals and their page, logs and the trail. |
| [Extension points](doc/extension-points.md) | The services an application replaces, and the tag of the tools. |
| [Testing](doc/testing.md) | The bundle's tests. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```sh
composer require phil/mcp-bundle
```

```yaml
# config/packages/mcp.yaml: symfony/mcp-bundle, one server over HTTP
mcp:
    servers:
        site:
            registry: '*'

# config/packages/phil_mcp.yaml
phil_mcp:
    enabled: true
```

A service implementing `SiteTool` is then offered to the agents whose access token holds the scope `mcp` and the
tool's scope.

## Requirements

PHP 8.5 or later, Symfony 8.2 with symfony/lock, symfony/mcp-bundle 1.0 (beta) with mcp/sdk 0.9,
phil/api-keys-bundle 0.2.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
