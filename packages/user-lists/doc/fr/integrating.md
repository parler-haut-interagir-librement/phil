<!-- phil-dev source-sha256=12015a176ca6385e736b64d5bc696dc4477b90ea690c45ba0923fbb48a3bd2e8 -->
# Intégrer une fonctionnalité

## Composer un fil

Le fil d'une liste montre les publications de ses membres. La fonctionnalité qui compose les fils (sur les suivis de
`phil/follow-bundle`, par exemple) demande les membres, puis applique les choix du propriétaire :

```php
$list = $lists->get($viewer, $listId);          // ListNotFound for someone else's private list
$authors = $lists->members($viewer, $listId);

$feed = $posts->byAuthors($authors, replies: $list->definition->repliesPolicy);
```

- `RepliesPolicy::Followed` garde les réponses des membres à quiconque le propriétaire suit ; `List`, leurs réponses
  entre eux ; `None`, aucune réponse.
- Le **fil d'accueil** laisse de côté les membres des listes exclusives du propriétaire :
  `$posts->home($owner, except: $lists->exclusiveMembersOf($owner))`. Cet appel lit une fois les listes du
  propriétaire, et les membres des listes exclusives en une seule lecture du magasin.
- Ce que le spectateur a mis en sourdine, ignoré ou bloqué avec `phil/user-blocks` s'applique encore aux publications
  du fil : une liste rassemble des auteurs, elle ne lève aucune mesure.

## Désigner des destinataires

Un propriétaire désigne les destinataires d'une invitation ou d'une conversation de groupe par l'une de ses listes :

```php
$recipients = $lists->recipientsOf($owner, $listId);   // the members, never the owner
```

Seul le propriétaire se sert ainsi de sa liste, partagée ou non. La fonctionnalité qui envoie l'invitation vérifie
encore chaque destinataire comme s'il était nommé à la main : un membre qui a bloqué le propriétaire est refusé par
`phil/user-blocks`, par exemple.

## Cocher des cases

Le menu « Ajouter aux listes » à côté d'un membre montre chacune des listes du propriétaire, cochée si le membre y
figure :

```php
$all = $lists->listsOf($owner);
$ticked = $lists->listsContaining($owner, $member);
$counts = $lists->memberCounts($owner);               // by list identifier, in one read
```

`add()` et `remove()` disent s'ils ont changé quelque chose ; `addMany()` dit combien de membres étaient nouveaux.

## La règle d'ajout

`Contract\MembershipPolicyInterface` décide si un propriétaire peut mettre un membre sur ses listes. Elle est consultée
une fois pour chaque membre qui n'est pas encore sur la liste, avant toute écriture. Sans elle, `AnyMemberPolicy`
laisse lister tout le monde.

```php
use Phil\UserLists\Contract\MembershipPolicyInterface;

final readonly class FollowedAndNotBlocking implements MembershipPolicyInterface
{
    public function __construct(private Follows $follows, private UserBlocks $blocks)
    {
    }

    public function mayAdd(string $owner, string $member): bool
    {
        return $this->follows->isFollowing($owner, $member)
            && $this->blocks->canInteract($owner, $member, Interaction::Follow);
    }
}
```

Un refus lève `Exception\MemberRefused`, dont le message nomme le membre et aucune raison : montrez-le en des mots qui
ne disent pas si un blocage, un réglage ou un suivi manquant est en cause.

## Exporter et oublier

- `exportOf($owner)` donne les listes du propriétaire avec leurs membres, pour l'export de ses données.
- `forgetMember($member)` supprime les listes dont le membre est propriétaire, avec leurs membres, et retire le membre
  des listes de tous. Il ne déclenche rien : l'effacement d'un compte n'est pas une liste modifiée.
