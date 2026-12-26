<!-- phil-dev source-sha256=6de37e9310efdf6792bef1bb35c9384fe59df423788de2f24789568348b2b7d0 -->
# Vérifier l'accès

Chaque vérification est faite pour le sujet de la requête : le membre comme qui un administrateur voit le site, sinon
le membre connecté, sinon un visiteur, `visitor:anonymous`, que seul ce qui est donné à tous les visiteurs atteint.

## Voters

`AccessVoter` répond à `access.<level>` sur une `ResourceReference` ou un `AccessibleItem` :

```php
$this->denyAccessUnlessGranted('access.edit', $page);
```

```twig
{% if is_granted('access.manage', page) %}…{% endif %}
```

```php
#[IsGranted('access.view', subject: 'page')]
public function show(Page $page): Response
```

Une entité devient un `AccessibleItem` en nommant la référence sur laquelle ses tuples sont écrits :

```php
final class Page implements AccessibleItem
{
    public function accessReference(): ResourceReference
    {
        return ResourceReference::of('page', (string) $this->id);
    }
}
```

`access.view_as` est accordé à un administrateur de l'espace. Chaque vote porte sa raison : la relation donnée, ou non.
Une vérification qui dépasse le budget est refusée et journalisée comme avertissement du canal `phil_access`.

`isGrantedForUser($user, 'access.view', $page)` répond pour l'utilisateur qu'il nomme, dans un worker comme dans une
requête, jamais pour la personne connectée, et « voir comme » n'y change rien ; `isGrantedForUser(null, …)` répond pour
un visiteur. Un site qui a son propre `CurrentMember` implémente `Application\Contract\UserMember` sur le même service,
pour dire quel membre est un utilisateur ; d'ici là, chaque utilisateur nommé est refusé.

## Dans les gabarits

| Fonction | Donne |
|---|---|
| `access_can('edit', page)` | Si le sujet de la requête peut agir à ce niveau ; l'élément est une `ResourceReference`, un `AccessibleItem` ou son texte, `page:42`. |
| `access_visibility(page)` | `everyone`, `members`, `admins`, `owner`, ou null avant l'enregistrement. |
| `access_viewing_as()` | L'identifiant du membre dont on voit le site, ou null. |

## Dans les services

`Application\ItemAccess` :

```php
$access->can('edit', $page);                                     // the request's subject
$access->allows(Subject::of($member->reference()), 'view', $page); // another subject
$access->explain('view', $page)?->lines();                       // why
$access->visible('page', limit: 100)->ids();                      // what it views, for WHERE id IN (:ids)
```

`visible()` liste les éléments d'un type sur lesquels le sujet peut agir à un niveau — la consultation par défaut —,
ordonnés par identifiant et limités ; `complete` est faux quand la liste a été coupée. Une longue liste d'éléments est
paginée par la requête de l'application sur ces identifiants, ou par un type plus étroit.

## Nommage AuthZEN

Les entrées d'une décision suivent [OpenID AuthZEN Authorization API 1.0](https://openid.net/specs/authorization-api-1_0-final.html) :

| AuthZEN | Ici |
|---|---|
| subject | Un `Subject`, `member:<id>` ou `visitor:anonymous` ; celui de la requête pour `can()`. |
| action | Un niveau de partage, de `view` à `manage`. |
| resource | Un `AccessibleItem` ou une `ResourceReference`, `page:42`. |
| context | Non lu : les tuples seuls décident ; le membre de la requête et « voir comme » sont lus par `can()`. |

`allows()` les prend dans cet ordre. `Application\AuthZenEvaluation` lit une demande d'évaluation d'accès, décodée de
son JSON, et y répond sous la même forme :

```php
$evaluation->evaluate([
    'subject' => ['type' => 'member', 'id' => 'ann'],
    'action' => ['name' => 'edit'],
    'resource' => ['type' => 'page', 'id' => '42'],
    'context' => ['time' => '2026-12-15T10:00:00Z'],
]); // ['decision' => true]
```

Les `properties` de chaque entité et le `context` sont acceptés et jamais lus. Une demande qui n'est pas une demande
d'évaluation, ou qui nomme une action qui n'est pas un niveau de partage, lève `InvalidAccess` : un point d'accès y
répond par un 400. Le sujet est celui qui est nommé, pas celui de la requête, si bien qu'un point d'accès bâti dessus ne
sert que des points d'application de confiance ; sa réponse ne porte aucune raison, qui dirait à l'appelant pourquoi il
a été refusé. Le bundle ne sert aucun tel point d'accès.

## Membres

Un membre est un `MemberId` : de 1 à 128 lettres, chiffres, `_`, `.` ou `-`, jamais avec `@`. Avec SecurityBundle, le
bundle le lit dans l'identifiant d'utilisateur du jeton, et refuse un identifiant qui est une adresse courriel : un tel
site nomme dans `phil_access.current_member` un service qui implémente `Application\Contract\CurrentMember` et retourne
l'identifiant stable de l'utilisateur.
