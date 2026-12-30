<!-- phil-dev source-sha256=662461d0c8b48767287be1ea33dfca3dceebdefdfc06c3a09e1bc998b2b03cbe -->
# Gabarits

Le bundle livre trois gabarits Twig et leurs messages anglais et français, dans le domaine `phil_forum`. Il n'a ni route
ni contrôleur : l'application affiche les gabarits depuis ses propres contrôleurs, qui lisent `ForumPages`, et met ses
propres formulaires, avec leurs jetons CSRF, dans les blocs que les gabarits laissent vides. TwigBundle trouve les
gabarits sous `@PhilForum`.

## Les fils d'un forum

```php
return $this->render('@PhilForum/threads.html.twig', [
    'forum' => $forum,
    'threads' => $pages->threads($forum->key(), $sort, $member, 31, $offset),
    'sort' => $sort,
    'sort_urls' => array_column(array_map(
        fn (ThreadSort $other): array => [$other->value, $this->generateUrl('forum', ['key' => $forum->key(), 'sort' => $other->value])],
        ThreadSort::cases(),
    ), 1, 0),
    'names' => $names->of(...),
]);
```

| Variable | Contenu |
|---|---|
| `forum` | Le `Forum`. Requise. |
| `threads` | Les fils de `ForumPages::threads()`, les épinglés d'abord. Requise. |
| `sort` | Le `ThreadSort` de la liste. Requise. |
| `sort_urls` | L'adresse de chaque ordre, par la valeur de son `ThreadSort` ; l'ordre courant s'affiche sans lien. Aucune par défaut. |
| `thread_route` | La route de la page d'un fil, avec `id` ; `phil_forum_thread` par défaut. |
| `names` | Les noms affichés pour les identifiants des membres ; l'identifiant en leur absence. |
| `breadcrumbs` | Les forums au-dessus de celui-ci, depuis le sommet, chacun en `{title, url}` ; aucun par défaut. |
| `subforums` | Les forums juste sous celui-ci, chacun en `{title, url}` ; aucun par défaut. |
| `previous_url`, `next_url` | Les adresses des pages précédente et suivante ; un lien pour chacune qui n'est pas null. |
| `layout` | Une mise en page qui définit les blocs `head`, `title` et `content` ; `@PhilForum/layout.html.twig` par défaut. |

Chaque fil montre s'il est épinglé, son titre, son lien, ses étiquettes, ses réponses et ses votes, s'il est fermé,
archivé ou masqué, son auteur et sa dernière activité. Un fil masqué ne vient que pour une personne de la modération.
Le bloc `start_thread`, au-dessus des ordres, est l'endroit où l'application met son lien ou son formulaire pour lancer
un fil.

## Une page d'un fil

```php
$page = $pages->page($id, $member, $sort, 50, $offset);

if ($page->redirected) {
    return $this->redirectToRoute('forum_thread', ['id' => $page->thread->id()], 301);
}

return $this->render('@PhilForum/thread.html.twig', [
    'page' => $page,
    'voted' => null === $member ? [] : $pages->votedBy($member, $page),
    'forum_url' => $this->generateUrl('forum', ['key' => $page->thread->forum()]),
    'names' => $names->of(...),
]);
```

| Variable | Contenu |
|---|---|
| `page` | La `ThreadPage`. Requise. |
| `voted` | Les messages pour lesquels le lecteur a voté, de `ForumPages::votedBy()` ; aucun par défaut. |
| `history_urls` | Les adresses des anciens textes, par identifiant du message ; sa mention *modifié* devient un lien. Aucune par défaut : donnez celles des messages dont le lecteur peut lire les anciens textes. |
| `sort_urls` | L'adresse de chaque ordre des réponses, par la valeur de son `PostSort` ; aucune par défaut. |
| `forum_url` | L'adresse du forum du fil, pour un lien de retour ; aucune par défaut. |
| `names` | Les noms affichés pour les identifiants des membres ; l'identifiant en leur absence. |
| `previous_url`, `next_url` | Les adresses des pages précédente et suivante des réponses. |
| `layout` | Une mise en page qui définit les blocs `head`, `title` et `content` ; `@PhilForum/layout.html.twig` par défaut. |

La page montre le fil — épinglé, fermé, archivé ou masqué, sa minuterie et son mode lent, son lien, ses étiquettes, son
corps —, puis ses réponses, chacune avec l'ancre `post-<id>`. Une réponse mène au message auquel elle répond quand ce
message est sur la page, et dit sinon que le message est sur une autre page. Un lien donné par un membre porte
`rel="ugc nofollow noopener noreferrer"`.

Les corps sont dans le format de l'application : le gabarit les montre donc en texte brut, sauts de ligne gardés.
L'application remplace quatre blocs, qui lisent le message dans la variable `post` :

```twig
{% extends '@PhilForum/thread.html.twig' %}

{% block post_body %}{{ post.body|markdown_to_html|sanitize_html }}{% endblock %}

{% block post_actions %}
    <form method="post" action="{{ path('forum_vote', {id: post.id}) }}">
        <input type="hidden" name="_token" value="{{ csrf_token('forum-vote') }}">
        <button>{{ 'Vote'|trans }}</button>
    </form>
{% endblock %}

{% block reply_form %}{{ form(reply_form) }}{% endblock %}
```

`post_body` s'affiche pour le fil quand il a un corps et pour chaque réponse ; `thread_actions` une fois, sous le fil ;
`post_actions` sous chaque réponse. `reply_form` ne s'affiche que tant que le fil n'est ni fermé ni archivé.

## Les anciens textes d'un message

```php
return $this->render('@PhilForum/history.html.twig', [
    'former_texts' => $pages->history($id, $member),
    'thread_url' => $this->generateUrl('forum_thread', ['id' => $id]),
    'names' => $names->of(...),
]);
```

| Variable | Ce qu'elle contient |
|---|---|
| `former_texts` | Les textes de `ForumPages::history()`, qui refuse toute personne sauf l'auteur et les modérateurs. Requise. |
| `post` | Le message, pour la date du texte publié en premier ; sans lui, ce texte n'a pas de date. |
| `thread_url` | L'adresse du message, pour un lien de retour ; aucune par défaut. |
| `names` | Les noms affichés pour les identifiants des membres ; l'identifiant en leur absence. |
| `layout` | Un gabarit de base qui définit les blocs `head`, `title` et `content` ; `@PhilForum/layout.html.twig` par défaut. |

## Les messages

L'application remplace un message dans son propre `translations/phil_forum+intl-icu.<locale>.php`, et un gabarit dans
`templates/bundles/PhilForumBundle/`.

## La feuille de style

La mise en page du bundle n'a aucun style écrit dans la page, qui respecte donc une politique de sécurité du contenu
stricte. Elle charge `bundles/philforum/forum.css`, que `bin/console assets:install` publie et qu'AssetMapper sert
aussi, et suit le thème clair ou sombre de la personne. Une mise en page de l'application peut charger la même feuille :
ses règles s'appliquent dans un élément de la classe `phil-forum`.
