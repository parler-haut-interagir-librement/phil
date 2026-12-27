<!-- phil-dev source-sha256=ee8b1251db13b45a5b9632784eefe0050d085ff8272e608a3b7a229c5f3321f4 -->
# Les pages

Les pages sont éteintes tant que l'application ne les allume pas. Elles montrent les éléments d'une liste par
l'`ItemPresenterInterface` de l'application, qu'elles exigent :

```yaml
# config/packages/phil_curated_lists.yaml
phil_curated_lists:
    item_presenter: App\Lists\ItemPresenter
    pages:
        enabled: true
        layout: 'base.html.twig'
        directory: App\Lists\Members
        member_finder: App\Lists\MemberFinder
```

```yaml
# config/routes/phil_curated_lists.yaml
phil_curated_lists:
    resource: '@PhilCuratedListsBundle/config/routes.php'
    prefix: /lists
```

Elles demandent `symfony/security-bundle`, `symfony/security-csrf`, `symfony/twig-bundle` et `symfony/translation`. Le
gabarit de base déclare deux blocs que les pages remplissent, `title` et `main` : un gabarit sans bloc `main`, comme
celui d'une application Symfony neuve, montre des pages vides. Les textes sont en anglais et en français, dans le
domaine `phil_curated_lists`.

| Route | Chemin | Qui | Quoi |
|---|---|---|---|
| `phil_curated_lists_index` | `/` | Un membre | Les listes qu'il possède, celles qu'il tient avec d'autres, les invitations auxquelles il répond, et le formulaire d'une nouvelle |
| `phil_curated_lists_show` | `/{list}` | Quiconque peut voir la liste | La liste et ses entrées ; le propriétaire la modifie, invite ses collaborateurs et la supprime, un collaborateur la quitte |
| `phil_curated_lists_entry` | `/{list}/entries/{entry}` | Un curateur, ou qui a ajouté l'entrée | La note de l'entrée et son retrait ; pour un curateur, sa place |
| `phil_curated_lists_add` | `/add/{type}/{item}` | Un membre | « Ajouter à une liste » |
| `phil_curated_lists_item` | `/with/{type}/{item}` | Tout le monde | « Dans ces listes » : les listes qui contiennent l'élément, celles que le lecteur peut voir |
| `phil_curated_lists_export` | `/{list}/export.md`, `/{list}/export.opml` | Quiconque peut voir la liste | La liste en pièce jointe |

Une liste privée répond 404 à qui ne la tient pas, comme une liste qui n'existe pas. Laissez la page d'une liste, ses
exports et « Dans ces listes » ouverts aux visiteurs dans le pare-feu ; les pages demandent un membre connecté là où il
en faut un.

Chaque formulaire porte le jeton CSRF `phil_curated_lists` et est refusé quand un autre site l'envoie. Aucune page n'est
gardée en cache. Les moteurs de recherche sont priés de toutes les laisser ; `pages.indexed: true` leur permet
d'indexer les listes publiques.

## Les éléments

Le présentateur répond de ce qu'il montre : il lit qui est connecté quand un élément n'est pas pour tout le monde. Un
élément qu'il laisse de côté est retiré de la liste montrée, avec sa note ; les curateurs, et qui l'a ajouté, voient une
entrée sans nom, pour la retirer. Le compte et les places l'incluent, tandis qu'un export ne numérote que ce qu'il
montre. Les pages « Ajouter à une liste » et « Dans ces listes » répondent 404 pour lui.

Le présentateur est appelé une fois par élément : 50 fois pour une page, jusqu'à 1 000 fois pour un export.

## Ajouter à une liste

Mettez un lien vers les deux pages dans celle d'un élément :

```twig
<a href="{{ path('phil_curated_lists_add', {type: 'game', item: game.id}) }}">Add to a list</a>
<a href="{{ path('phil_curated_lists_item', {type: 'game', item: game.id}) }}">In these lists</a>
```

La page offre les listes que tient le membre et où l'élément manque, une nouvelle liste privée par son titre, et une même
note pour toutes les listes choisies. Quand une règle de contribution ouvre les listes ouvertes, elle prend aussi
l'adresse de la liste ouverte de quelqu'un : l'adresse est lue, jamais suivie. Chaque liste reçoit l'élément à part :
quand l'une refuse, la page dit pourquoi et les ajouts déjà faits restent.

L'identifiant d'un élément peut contenir une barre oblique, une espace ou un accent. Celui dont un segment est `.` ou
`..`, comme `club/../go`, n'a pas de page : Symfony n'en fait aucune adresse, et `path()` lève une exception.

Dans les gabarits de l'application, les listes qui contiennent un élément et les listes publiques d'un membre :

```twig
{% for list in curated_lists_containing('game', game.id) %}
    <a href="{{ path('phil_curated_lists_show', {list: list.id}) }}">{{ list.definition.title }}</a>
{% endfor %}

{% for list in curated_lists_public_of(profile.id) %}
    <a href="{{ path('phil_curated_lists_show', {list: list.id}) }}">{{ list.definition.title }}</a>
{% endfor %}
```

`curated_lists_containing()` donne les listes publiques. Un troisième argument, le membre connecté, y ajoute les listes
privées qu'il tient : gardez une telle page hors des caches partagés.

## Le nom des membres

Sans annuaire, les pages montrent des identifiants. Un service qui implémente `MemberDirectoryInterface` donne les noms
et les profils. Un membre qu'il laisse de côté, parti ou caché au lecteur, paraît sous son identifiant aux curateurs de
la liste et à personne d'autre, et ne peut pas être invité. Les visiteurs voient le propriétaire d'une liste,
jamais ses collaborateurs ni qui a ajouté une entrée.

```php
use Phil\CuratedListsBundle\Application\Contract\MemberDirectoryInterface;
use Phil\CuratedListsBundle\Application\MemberCard;

final readonly class Members implements MemberDirectoryInterface
{
    public function __construct(private UserRepository $users)
    {
    }

    public function cards(array $members, ?string $viewer): array
    {
        $cards = [];

        foreach ($this->users->findBy(['publicId' => $members]) as $user) {
            $cards[$user->publicId] = new MemberCard($user->name, '/members/'.$user->slug);
        }

        return $cards;
    }
}
```

L'adresse d'un profil est un chemin du site ou une adresse http(s) ; toute autre est refusée.

## Les collaborateurs

Le propriétaire d'une liste tape l'identifiant d'un membre pour l'inviter à la tenir avec lui. Un service qui implémente
`MemberFinderInterface` lui permet de taper plutôt un nom :

```php
use Phil\CuratedListsBundle\Application\Contract\MemberFinderInterface;

final readonly class MemberFinder implements MemberFinderInterface
{
    public function __construct(private UserRepository $users)
    {
    }

    public function find(string $name, string $viewer): ?string
    {
        return $this->users->findOneBy(['username' => $name])?->publicId;
    }
}
```

Le membre invité répond depuis la page de ses listes, où l'invitation donne le titre, la description et le propriétaire
de la liste. Il n'a aucun droit sur elle avant d'accepter : une liste privée répond encore 404. Une fois qu'il a accepté,
il peut la quitter à tout moment. Tant qu'il n'a pas répondu, seul le propriétaire voit qui il a invité, et peut annuler
l'invitation.

Aucune page ne dit à un membre qu'il est invité, sauf celle de ses listes : écoutez `CollaboratorInvited` pour lui en
envoyer l'adresse, et `CollaboratorAdded` et `InvitationRemoved` pour prévenir le propriétaire de la réponse. Ces
événements sont ceux de `phil/curated-lists`.

Répondez null pour qui le propriétaire ne peut pas joindre, comme un membre qui le bloque : un propriétaire peut inviter
de nouveau un membre qui a décliné. Le formulaire dit si un nom
existe : limitez la fréquence de ses envois quand les noms ne sont pas publics.

## Le membre connecté

Les pages prennent l'identifiant d'utilisateur du jeton de sécurité. Quand c'est une adresse courriel, nommez dans
`pages.current_member` un `CurrentMemberInterface` qui donne l'identifiant que l'application emploie pour ses membres.
