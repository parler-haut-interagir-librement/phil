<!-- phil-dev source-sha256=7ee4a264a4e8d55de4838dae82c2d2d43579d2e2edff4a9f9b2cc7ec35b66bd3 -->
# Les pages

Les pages sont éteintes tant que l'application ne les allume pas :

```yaml
# config/packages/phil_user_lists.yaml
phil_user_lists:
    pages:
        enabled: true
        layout: 'base.html.twig'
        directory: App\Lists\Members
```

```yaml
# config/routes/phil_user_lists.yaml
phil_user_lists:
    resource: '@PhilUserListsBundle/config/routes.php'
    prefix: /lists
```

Elles demandent `symfony/security-bundle`, `symfony/security-csrf`, `symfony/twig-bundle` et `symfony/translation` ; le
gabarit de base remplit deux blocs, `title` et `main`. Les textes sont en anglais et en français, dans le domaine
`phil_user_lists`.

| Route | Chemin | Qui | Quoi |
|---|---|---|---|
| `phil_user_lists_index` | `/` | Un membre | Ses listes, et le formulaire d'une nouvelle |
| `phil_user_lists_show` | `/{list}` | Le propriétaire ; quiconque si la liste est partagée | La liste et ses membres ; le propriétaire la modifie, en retire des membres et la supprime |
| `phil_user_lists_add` | `/add/{member}` | Un membre | « Ajouter aux listes » : une case pour chacune de ses listes, et une nouvelle liste par son titre |
| `phil_user_lists_feed` | `/{list}/feed` | Comme la liste | Ce que ses membres ont publié, quand l'application donne un fil |
| `phil_user_lists_export` | `/export.json` | Un membre | Toutes ses listes, avec leurs membres |
| `phil_user_lists_members_csv` | `/{list}/members.csv` | Le propriétaire | Les membres de la liste, quand `phil/data-table-export` est installé |

La liste privée d'un autre répond 404, comme une liste qui n'existe pas. Laissez la page d'une liste et son fil ouverts
aux visiteurs dans le pare-feu, pour les listes partagées ; les pages demandent un membre connecté là où il en faut un.

Chaque formulaire porte le jeton CSRF `phil_user_lists` et est refusé quand un autre site l'envoie. Les pages restent
hors des caches et des moteurs de recherche : une liste partagée nomme des gens qui n'en ont jamais été avertis.

## Ajouter aux listes

Mettez un lien vers la page dans le profil d'un membre :

```twig
<a href="{{ path('phil_user_lists_add', {member: profile.id}) }}">Add to lists</a>
```

Seules les cases que le propriétaire a changées sont écrites : une liste changée entre-temps dans un autre onglet
garde ce changement. Les ajouts passent en premier ; quand une règle ou une borne en refuse un, le membre ne quitte
aucune liste et les ajouts déjà faits restent. La page ne dit jamais pourquoi un membre est refusé.

L'identifiant peut contenir une barre oblique, une espace ou un accent. Celui dont un segment est `.` ou `..`, comme
`club/../ada`, n'a pas de page : Symfony n'en fait aucune adresse, et `path()` lève une exception.

Les listes qu'un membre partage, pour son profil :

```twig
{% for list in user_lists_shared(profile.id) %}
    <a href="{{ path('phil_user_lists_show', {list: list.id}) }}">{{ list.definition.title }}</a>
{% endfor %}
```

## Le nom des membres

Sans annuaire, les pages montrent des identifiants. Un service qui implémente `MemberDirectoryInterface` donne les
noms et les profils. Un membre qu'il laisse de côté, parti ou caché au lecteur, paraît sous son identifiant au
propriétaire de la liste, qui peut le retirer, et à personne d'autre : seul le compte l'inclut encore. Ce qu'il a
publié quitte de la même façon le fil d'une liste partagée. La page « Ajouter aux listes » répond 404 pour lui.

```php
use Phil\UserListsBundle\Application\Contract\MemberDirectoryInterface;
use Phil\UserListsBundle\Application\MemberCard;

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

## Le membre connecté

Les pages prennent l'identifiant d'utilisateur du jeton de sécurité. Quand c'est une adresse courriel, nommez dans
`pages.current_member` un `CurrentMemberInterface` qui donne l'identifiant que l'application emploie pour ses membres.

## Le fil d'une liste

Le bundle sait qui est dans une liste ; l'application sait ce que ces gens ont publié et qui peut le lire. Nommez dans
`pages.feed` un service qui implémente `ListFeedInterface` ; sans lui, aucune liste n'a de fil, et les pages ne
demandent ni ses réponses ni si la liste est exclusive.

```php
use Phil\UserListsBundle\Application\Contract\ListFeedInterface;
use Phil\UserListsBundle\Application\ListFeedItem;
use Phil\UserListsBundle\Application\ListFeedPage;
use Phil\UserListsBundle\Application\ListFeedQuery;

final readonly class PostsOfLists implements ListFeedInterface
{
    public function __construct(private PostRepository $posts)
    {
    }

    public function page(ListFeedQuery $query): ListFeedPage
    {
        $posts = $this->posts->visibleTo($query->viewer, $query->members, $query->list->definition->repliesPolicy, $query->after, $query->limit + 1);
        $shown = \array_slice($posts, 0, $query->limit);
        $last = array_last($shown);

        return new ListFeedPage(
            array_map(static fn (Post $post): ListFeedItem => new ListFeedItem($post->authorId, '/posts/'.$post->id, $post->title, $post->publishedAt, $post->excerpt), $shown),
            \count($posts) > $query->limit ? $last?->id : null,
        );
    }
}
```

Le service répond de ce qu'il montre : laissez de côté ce que le lecteur ne peut pas lire, et ce que ses blocages et ses
sourdines cachent. Le curseur compte 255 octets au plus, sans caractère de contrôle ; il revient du navigateur du
lecteur : vérifiez-le comme toute entrée.

Une liste exclusive retire ses membres du fil d'accueil du propriétaire. Le fil d'accueil est à l'application :
laissez-en de côté les membres que donne `UserLists::exclusiveMembersOf()`.
