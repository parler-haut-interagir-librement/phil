# Rules

`ToolCallGuard` checks every call before the tool runs, in this order, and stops at the first refusal:

| Check | Refused as | What the agent reads |
|---|---|---|
| The server is on (`enabled`) | `Disabled` | The server is turned off. |
| An access token authenticated the call, or the console grants `local_scopes` | `Unauthenticated` | Calling a tool needs an API token. |
| The token holds `access_scope` and the tool's scope | `MissingScope` | The token does not grant the tool. |
| The tool reads, or `allow_writes` is on | `WritesDisabled` | The site only allows tools that read. |
| The token is within its rate limit; this call counts | `RateLimited` | Too many calls: wait. |
| The session does not complete the lethal trifecta | `LethalTrifecta` | Start a new session for the tool. |
| Without a session, the token does not reach the three | `LethalToken` | Use a token with narrower scopes, or a client that keeps a session. |
| A person approved this call, if the tool writes | `ApprovalRequired`, `ApprovalDenied` | The approval it waits for, or that it was refused. |

A refusal is a tool error the agent reads, `isError` set, never a protocol error: the agent learns why, and nothing of
what the site holds. The tools that write are not even listed while `allow_writes` is off.

Before any of these, a request over HTTP without an access token granting `access_scope` never reaches the server: see
[Authorization](authorization.md).

## The lethal trifecta

An agent that reads private data, reads text an outsider wrote, and can send data out can be told by that text to
send the data away. Each tool declares what it exposes; the session of the MCP server keeps what its calls exposed, and
the call that would complete the three is refused. The session goes on: the tools that do not complete it still run.

Since its revision 2026-07-28, the protocol has no session, and the client chooses the revision. Nothing then tells what
an agent read before, so the bundle looks at what its token could have read: a tool that sends data out is refused to a
token whose scopes also reach a tool with private data and one with outside text. The tools that only read still run. To
serve only the revisions that keep a session, set `protocol_versions: ['2025-11-25']` on the server, under
`mcp.servers`, in the configuration of symfony/mcp-bundle.

The rule is not airtight: a new session starts from nothing, so an agent can read in one, or without any, and send in
the next. Only separate tokens close that way: one whose scopes read, another whose scopes send.

## Approvals

The first call of a tool that writes is refused, and asks for an approval tied to that call: the tool, the arguments
as the agent gave them, and the caller. The approval waits `approval_ttl` seconds.

The owner of the token — the account it acts for — decides on the page of the approvals, signed in on the site. The
account is named by the `CurrentMember` of phil/api-keys-bundle, the stable identifier its tokens belong to: a site that
signs its members in by e-mail address names its own in `phil_api_keys.current_member`. No member decides for a token of
an organisation or an application, even one of the same identifier; the operator does, in the console.

```yaml
# config/routes/phil_mcp.yaml
phil_mcp:
    resource: '@PhilMcpBundle/config/routes.php'
    prefix: /account/agents
```

The page, `/account/agents/approvals` here, lists the calls of the owner's agents with their arguments, escaped, and
approves or denies each with a CSRF token. Import it behind the firewall where the members sign in: a request an access
token authenticated is refused, so that an agent never approves its own calls. Another owner's call reads as unknown.
The page needs Twig, symfony/security-csrf and symfony/routing; its layout is `page.layout`.

The operator decides on any call in the console:

```sh
bin/console phil:mcp:approvals
bin/console phil:mcp:approve 3f9c2a7d0e1b4c5a6d7e
bin/console phil:mcp:approve 3f9c2a7d0e1b4c5a6d7e --deny
```

The list shows each waiting call with its arguments, escaped. Once approved, the same call — same tool, same
arguments in any key order, same caller — runs once, if made before the approval expires; the next one asks again. A
denied call is refused for as long as the approval lasts. A decision is never taken back. `Approvals` gives the same to
an application that shows the waiting calls on a page of its own.

Every use and every decision holds a lock of symfony/lock, `phil_mcp.approvals`, from `lock_factory`: two identical
calls made at the same instant run once between them on one approval, the other asks again. The store of the lock must
be shared by the web servers, as the cache pool is.

## Logs and the audit trail

Every decision is logged on the channel `mcp`: an allowed call at `info`, a refusal at `warning` with its reason and
its approval. The tool and the caller are named — `api_token:` and the token's id, `oauth:` and the account, or
`local` —, never the arguments, which may hold private data.

With phil/audit-bundle installed, the decisions also go to its trail, segment `mcp`: `mcp.call.allowed` and
`mcp.call.refused` with the caller as actor and the tool as subject, `mcp.approval.approved` and
`mcp.approval.denied` with the owner who decided — none for the operator — and the approval as subject. A refusal
nobody authenticated stays in the log only, so that anonymous requests cannot fill the trail. An actor that is not an
identifier the trail indexes, an e-mail address say, is left out rather than written into a chain that cannot erase
it. `audit.enabled: false` keeps the trail out.

## What the bundle does not do

- Issue tokens: an authorization server does, phil/identity-provider-bundle for one. The bundle is the resource server.
- Resources and prompts: a module that needs one declares it to symfony/mcp-bundle with its attributes, outside the
  rules of this bundle.
