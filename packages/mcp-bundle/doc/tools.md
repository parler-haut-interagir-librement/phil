# Tools

A module offers a tool to the agents with a service implementing `Phil\McpBundle\Application\Contract\SiteTool`.
Autoconfiguration tags it `phil_mcp.tool`; the bundle lists it in every MCP server.

```php
use Phil\McpBundle\Application\Contract\SiteTool;
use Phil\McpBundle\Domain\Exposure;
use Phil\McpBundle\Domain\ToolAccess;
use Phil\McpBundle\Domain\ToolDefinition;

final readonly class ListEvents implements SiteTool
{
    public function __construct(private EventCatalogue $events)
    {
    }

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'events.list',
            description: 'Lists the public events of the site, the next ones first.',
            scope: 'events:read',
            access: ToolAccess::Read,
            exposures: [],
            inputSchema: ['type' => 'object', 'properties' => ['limit' => ['type' => 'integer', 'maximum' => 50]]],
            title: 'Events',
        );
    }

    public function call(array $arguments): mixed
    {
        return $this->events->next($arguments['limit'] ?? 10);
    }
}
```

## The definition

| Part | What it says |
|---|---|
| `name` | The name the agent calls: 1 to 128 ASCII letters, digits, `_`, `-` and `.`, unique among the tools. |
| `description` | What the agent reads to choose the tool; required. |
| `scope` | The scope of phil/api-keys-bundle a token needs to call it, besides the server's. |
| `access` | `Read` by default; `Write` for a tool that changes the site. |
| `exposures` | What the tool exposes the agent to: `PrivateData`, `OutsideText`, `Exfiltration`. |
| `inputSchema` | The JSON Schema of the arguments, an object; the SDK checks every call against it. |
| `title` | A title for the people who read the list. |

An invalid definition throws `InvalidToolDefinition` when the catalogue is built, as do two tools of one name.

## Writing

A tool of `ToolAccess::Write` is left out of the list until `allow_writes` is on. Even then, its call runs only once a
person approved that very call: see [Rules](rules.md#approvals). The agent sees it as a destructive tool.

## What a tool exposes

Declare every exposure the tool has, whatever its access:

| Exposure | When |
|---|---|
| `PrivateData` | The tool returns what is not public: members' data, drafts, orders, messages. |
| `OutsideText` | The tool returns text the site does not control: comments, messages, pages fetched elsewhere. |
| `Exfiltration` | The tool can send data off the site: an e-mail, a request to an address the agent gives, a public post. |

The bundle refuses the call that would give one session all three, and so never calls a tool that has all three,
unless `allow_lethal_trifecta` is on. Without a session, it goes by the scopes of the token: see
[Rules](rules.md#the-lethal-trifecta). Give the tools that send data out a scope of their own.

## The result

`call()` receives the arguments the schema accepted, without the SDK's own, and returns what the agent receives: a
string, or a value MCP writes as JSON. An exception other than the SDK's becomes an internal error, whose message the
agent does not see.
