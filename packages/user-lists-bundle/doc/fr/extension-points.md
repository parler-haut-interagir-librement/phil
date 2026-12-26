<!-- phil-dev source-sha256=04e77147790c2abb41d4799be18feea2a05cbfac889116ad2e66aac3cd667317 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Choisir qui entre dans une liste | Mettez `membership.policy` sur un service qui implémente `Phil\UserLists\Contract\MembershipPolicyInterface` ; il remplace les règles |
| Limiter les listes à ceux que le propriétaire suit | Mettez `membership.followed_members` sur un `Phil\UserListsBundle\Application\Contract\FollowedMembersInterface`, et ajoutez la règle `followed` |
| Nommer les membres dans les pages | Mettez `pages.directory` sur un `MemberDirectoryInterface` : voir [les pages](pages.md) |
| Donner un fil aux listes | Mettez `pages.feed` sur un `ListFeedInterface` : voir [les pages](pages.md) |
| Nommer le membre connecté | Mettez `pages.current_member` sur un `CurrentMemberInterface` |
| Changer une page | Remplacez son gabarit dans `templates/bundles/PhilUserListsBundle/` |
| Garder les listes ailleurs | Faites de `Phil\UserLists\Contract\UserListsStoreInterface` un alias de votre magasin, et mettez `privacy: false` : le bundle ne répond à phil/privacy-bundle que pour les tables Doctrine, répondez-lui pour les vôtres |
| Réagir à un changement | Écoutez les événements de phil/user-lists (`ListCreated`, `MemberAdded`, …) sur le répartiteur d'événements de Symfony ; ils ne portent que des identifiants |

## Seulement les membres que le propriétaire suit

Avec phil/follow-bundle, où `member` est son `member_subject_type` :

```php
use Phil\FollowBundle\Application\Follows;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use Phil\UserListsBundle\Application\Contract\FollowedMembersInterface;

final readonly class FollowedMembers implements FollowedMembersInterface
{
    public function __construct(private Follows $follows)
    {
    }

    public function follows(string $follower, string $member): bool
    {
        return $this->follows->state($follower, new SubjectReference('member', $member))->follows();
    }
}
```

```yaml
phil_user_lists:
    membership:
        rules: [default, followed]
        followed_members: App\Lists\FollowedMembers
```

phil/notifications-bundle prend des identifiants faits de lettres, de chiffres, de `_`, `.`, `:` et `-` :
tout autre est refusé par une exception.

La règle est lue quand un membre entre dans une liste : celui que le propriétaire cesse de suivre plus tard y reste.
