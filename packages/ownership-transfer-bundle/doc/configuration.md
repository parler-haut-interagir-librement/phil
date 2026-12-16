# Configuration

Every option of `phil_ownership_transfer`, with its default value:

```yaml
# config/packages/phil_ownership_transfer.yaml
phil_ownership_transfer:
    store: doctrine                 # or "memory" for tests
    connection: default
    owners: ~                       # the service implementing OwnerRegistryInterface
    policy: ~                       # a TransferPolicyInterface; the two options below when null
    administrators: []
    kept_roles: [editor, viewer]
    lifetime: P7D
    members: ~                      # a MemberDirectoryInterface; the Symfony user when null
    reauthentication: IS_AUTHENTICATED_RECENTLY
    pages: true
    layout: '@PhilOwnershipTransfer/layout.html.twig'
    expire:
        schedule:
            enabled: false
            every: 1 hour
            time: '00:00'
    privacy:
        enabled: true
```

| Option | Default | What it does |
|---|---|---|
| `store` | `doctrine` | Where the transfers are kept: the Doctrine DBAL table, or `memory` for the tests of an application. |
| `connection` | `default` | The Doctrine DBAL connection of the table. |
| `owners` | `null` | The service that says who owns a resource and moves it. Without it, the application aliases `OwnerRegistryInterface` itself; the container refuses to build when neither is done. |
| `policy` | `null` | The service that says who may receive a resource, which roles a former owner may keep and who may force a transfer. When null, `NamedAdministrators` on the two options below. |
| `administrators` | `[]` | The members who may move a resource without an offer, by their identifier. Nobody when empty: every transfer is then an offer the recipient accepts. |
| `kept_roles` | `[editor, viewer]` | The roles a former owner may keep, in the order the forms list them. Each is 1 to 32 lowercase letters, digits, `_` or `-`. |
| `lifetime` | `P7D` | How long an offer waits for its answer, an ISO 8601 duration from `PT1H` to `P30D`. |
| `members` | `null` | The service that names the member signed in and the recipient an owner types. When null, the identifier of the Symfony user, and the recipient as typed. |
| `reauthentication` | `IS_AUTHENTICATED_RECENTLY` | How recent a sign-in the offer and the forced transfer need: `IS_AUTHENTICATED_RECENTLY` or `IS_AUTHENTICATED_VERY_RECENTLY`. |
| `pages` | `true` | Registers the pages, when TwigBundle is installed. |
| `layout` | `@PhilOwnershipTransfer/layout.html.twig` | The template the pages extend; it defines the blocks `title` and `content`. |
| `expire.schedule.enabled` | `false` | Ends the offers whose time ran out on a Symfony Scheduler schedule. The Flex recipe turns it on. |
| `expire.schedule.every` | `1 hour` | The period of the expiry, a positive relative time. |
| `expire.schedule.time` | `00:00` | The UTC time of day, `HH:MM`, the first run starts at. |
| `privacy.enabled` | `true` | Answers the export and the erasure of phil/privacy-bundle, when installed. |

A value the bundle does not take stops the build of the container with a message that names it: an administrator given
by email address, a role in capitals, a lifetime of thirty minutes, an attribute other than the two above.

An application whose users sign in by email address gives its own `members` service: the library refuses an email
address as a member, and the default directory would name the member by it.
