<!-- phil-dev source-sha256=49835c1a1d8139b77fce90899105e02f3912412c880ee25e6f4282e164161282 -->
# Configuration

La configuration du bundle se trouve sous `phil_accessibility_info` :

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

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `store` | `doctrine` | Où les renseignements et les besoins scellés sont gardés : `doctrine`, les tables `phil_accessibility_info` et `phil_accessibility_info_access_need`, ou `memory`, le temps du processus. |
| `connection` | `default` | La connexion DBAL des tables. |
| `clock` | `clock` | Identifiant de service de l'horloge PSR-20 qui dit quelles interruptions sont en cours. |
| `layout` | `@PhilAccessibilityInfo/layout.html.twig` | Le gabarit Twig qu'étendent les pages ; il définit les blocs `title`, `head` et `content`. |
| `cache_max_age` | `300` | Les secondes pendant lesquelles les navigateurs et les caches partagés gardent la page publique ; une interruption s'affiche au plus tard après ce délai. `0` les fait redemander chaque fois. |
| `organizer.attribute` | `ROLE_ADMIN` | Le rôle, ou l'attribut qu'un voteur accorde sur la clé, qui ouvre la page des organisateurs. |
| `access_needs.enabled` | `false` | Recueille les besoins d'accès déclarés par les participants, scellés. |
| `access_needs.kms` | `null` | Identifiant de service du `DataKeyGeneratorInterface` de Symfony KeyManagement qui scelle les besoins. |
| `access_needs.key_id` | `null` | La clé maîtresse du KMS qui enveloppe la clé de données de chaque participant. |
| `access_needs.sealer` | `null` | Identifiant de service d'un `AccessNeedsSealer` à vous, à la place du KMS. |

Avec `access_needs.enabled`, la construction du conteneur échoue si ni un `sealer`, ni un `kms` avec sa `key_id`, n'est
nommé : les besoins ne sont jamais gardés en clair.

Le voteur reçoit la clé du lieu ou de l'événement comme sujet, pour qu'une application n'ouvre la page qu'aux
organisateurs de cet événement :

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
