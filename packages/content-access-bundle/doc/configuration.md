# Configuration

The bundle's configuration lives under `phil_content_access`; every option has a default:

```yaml
# config/packages/phil_content_access.yaml
phil_content_access:
    cut_type: access-cut
    reserved_selector: .reserved
    max_policy_bytes: 65536
    grants_per_request: 256
    subscriptions: true
```

| Option | Default | What it does |
|---|---|---|
| `cut_type` | `access-cut` | The type of the block of a UJO document after which the content is reserved: a letter, then letters, digits, `_` or `-`, 64 bytes at most. |
| `reserved_selector` | `.reserved` | The CSS selector of the element that holds the reserved part, named in the schema.org properties: 255 bytes at most, without a control character or a `<`. |
| `max_policy_bytes` | `65536` | The largest policy in its JSON form the reader and the command accept, from 1,024 to 1,048,576 bytes. |
| `grants_per_request` | `256` | How many people the grants of are kept for the length of a request, from 1 to 100,000; past it, the oldest read is forgotten first. |
| `subscriptions` | `true` | Whether the features of phil/commerce-subscription-bundle are grants, when that bundle is enabled. |

A value outside these bounds stops the container from compiling, with the option named.

## What the bundle reads elsewhere

| Service | Used for | Without it |
|---|---|---|
| `clock` | The instant of every decision and of the schema.org properties | The container does not compile: FrameworkBundle defines it |
| `security.token_storage` | The viewer signed in | Every viewer is an anonymous visitor |
| `security.role_hierarchy` | The roles a token reaches | The token's own roles only |
| `request_stack` | The client address of the main request | No address: no institution opens by its network |
| `Phil\CommerceSubscriptionBundle\Application\FeatureAccess` | The features of the subscriptions | No grant from subscriptions |

The client address is the one Symfony gives behind the trusted proxies the application declares
(`framework.trusted_proxies`); an application behind a proxy that it does not declare sees the proxy's address.
