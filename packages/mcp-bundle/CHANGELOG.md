# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/mcp-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.4-alpha.

### Changed

- Requires `phil/api-keys-bundle` 0.6, its latest security release; earlier versions are no longer accepted.
- The development requirements accept `phil/audit-bundle` 0.5, the minor version its main branch opens, as well as
  0.4.

## 0.1.3-alpha - 2026-12-29

### Security

- Requires `phil/api-keys-bundle` 0.5, and no longer accepts the versions before it, where, on MySQL and MariaDB, the
  tokens of `Ann` were listed for `ann`. Run its migration on MySQL and MariaDB.

## 0.1.2-alpha - 2026-12-26

### Security

- The refusal of the lethal trifecta did nothing for a client of the protocol revision 2026-07-28, which has no session:
  the calls made before were forgotten, and the tool that sends data out ran after private data and outside text were
  read. Without a session, a tool that sends data out is now refused, as `Refusal::LethalToken`, to a token whose scopes
  also reach private data and outside text.
- The approvals follow the stable identifier an account's tokens belong to, given by the `CurrentMember` of
  `phil/api-keys-bundle`, no longer the sign-in identifier, which can go to someone else.
- A member no longer approves the calls of an agent of an organisation or an application that has the same identifier:
  the operator decides on these in the console.
- Refuses `phil/audit-bundle` before 0.4.2-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.

### Changed

- **Breaking**: a token that reaches the three exposures loses the tools that send data out when its client keeps no
  session. Give the agent a token with narrower scopes, or a client that keeps a session; `allow_lethal_trifecta: true`
  still allows everything. `Refusal` has one more case, which a `match` over it must handle.
- `TokenCallerResolver` takes a `CurrentMember` as its third argument, before the SAPI.
- Requires `phil/api-keys-bundle` 0.4.0-alpha; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-22

### Changed

- The development requirements take `phil/audit-bundle` 0.4, the minor version published on 2026-12-18, and no earlier
  one.

### Fixed

- An approval waits the time set around a change of time, when the clock runs in a timezone that has one: it was an hour
  off.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.
- Requires `phil/api-keys-bundle` 0.3.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-18

It needs symfony/mcp-bundle 1.0 (beta), on mcp/sdk 0.9.

### Added

- `SiteTool` and `ToolDefinition`: a module declares a tool, its scope, whether it writes, and what it exposes the
  agent to; autoconfigured under the tag `phil_mcp.tool`, listed in every server of symfony/mcp-bundle by
  `SiteToolLoader`.
- `ToolCallGuard`, the site's rules before every call: off by default, an access token holding the server's scope
  and the tool's, read-only unless `allow_writes`, a rate limit per token on symfony/rate-limiter,
  and the call that would complete the lethal trifecta refused; each decision logged on the channel `mcp`, without the
  arguments.
- Human approval before any write of an agent: the first call asks for an approval tied to its tool, its arguments
  and its caller, and is refused; once a person approved it, the same call runs once. `Approvals`, and the commands
  `phil:mcp:approvals` and `phil:mcp:approve` (`--deny`); the approvals in a PSR-6 cache pool until they expire.
- Every use and decision of an approval under a lock of symfony/lock (`lock_factory`): two identical calls made at the
  same instant run once between them.
- The page where the owner of the token approves or denies the calls of their agents, `@PhilMcpBundle/config/routes.php`,
  with a CSRF token; an access token is refused there, and another owner's call reads as unknown.
- OAuth 2.1 authorization of MCP with Symfony's firewall: `RequireAccessToken` refuses an endpoint of
  symfony/mcp-bundle to a request without an access token granting `access_scope` (`require_access_token`), so that
  the firewall answers 401 with the protected resource metadata of RFC 9728, or 403 `insufficient_scope`; the caller
  of an OAuth access token is `oauth:` and its account.
- The decisions in the trail of phil/audit-bundle when it is installed (`audit`), identifiers only.
- A refusal reaches the agent as a tool error saying why; the tools that write are not listed while writes are off.
- A server over STDIO from the console calls only what `local_scopes` grants it, nothing by default.
- The configuration `phil_mcp` and its Flex recipe.
- The package skeleton, the documentation in `doc/`, `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each
  with its French twin beside it.
