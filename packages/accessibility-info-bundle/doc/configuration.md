# Configuration

The bundle's configuration lives under `phil_accessibility_info`:

```yaml
# config/packages/phil_accessibility_info.yaml
phil_accessibility_info:
    store: doctrine
    connection: default
    clock: clock
    layout: '@PhilAccessibilityInfo/layout.html.twig'
    cache_max_age: 300
    organizer:
        attribute: ROLE_ORGANIZER
    access_needs:
        enabled: true
        kms: app.kms
        key_id: access-needs
```

| Option | Default | What it does |
|---|---|---|
| `store` | `doctrine` | Where the information and the sealed needs are kept: `doctrine`, the tables `phil_accessibility_info` and `phil_accessibility_info_access_need`, or `memory`, for the life of the process. |
| `connection` | `default` | The DBAL connection of the tables. |
| `clock` | `clock` | Service id of the PSR-20 clock that tells which disruptions are current. |
| `layout` | `@PhilAccessibilityInfo/layout.html.twig` | The Twig layout the pages extend; it defines the `title`, `head` and `content` blocks. |
| `cache_max_age` | `300` | The seconds browsers and shared caches may keep the public page; a disruption shows no later than that. `0` makes them ask each time. |
| `organizer.attribute` | `ROLE_ADMIN` | The role, or the attribute a voter grants on the key, that opens the organiser page. |
| `access_needs.enabled` | `false` | Collects the access needs participants declare, sealed. |
| `access_needs.kms` | `null` | Service id of the Symfony KeyManagement `DataKeyGeneratorInterface` that seals the needs. |
| `access_needs.key_id` | `null` | The master key of the KMS that wraps the data key of each participant. |
| `access_needs.sealer` | `null` | Service id of an `AccessNeedsSealer` of your own, instead of the KMS. |

With `access_needs.enabled`, the container build fails unless a `sealer`, or a `kms` with its `key_id`, is named: the
needs are never kept in the clear.

The voter receives the key of the venue or event as its subject, so that an application grants the page to the
organisers of that event only:

```php
final class OrganizerVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return 'ORGANIZE' === $attribute && \is_string($subject);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $this->events->isOrganizer($subject, $token->getUserIdentifier());
    }
}
```
