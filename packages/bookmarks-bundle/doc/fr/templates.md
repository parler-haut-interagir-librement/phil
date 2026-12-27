<!-- phil-dev source-sha256=2c6c1d2e8a0b75aba92e80b7a8b7383c4a767341412e921ac30cdd66ae1cd936 -->
# Gabarits

Le bundle livre cinq gabarits Twig et leurs messages anglais et français, dans le domaine `phil_bookmarks`. Il n'a ni
route ni contrôleur : l'application affiche les gabarits depuis ses propres contrôleurs, pour le membre connecté, et
met ses propres formulaires, avec leurs jetons CSRF, dans les blocs que les gabarits laissent vides. TwigBundle trouve
les gabarits sous `@PhilBookmarks`.

## Les signets d'un membre

```php
return $this->render('@PhilBookmarks/bookmarks.html.twig', [
    'bookmarks' => $bookmarks->bookmarks($member, $listId, 51, $offset),
    'lists' => $lists->lists($member),
    'list' => null === $listId ? null : $lists->get($member, $listId),
    'target_urls' => $urls->of(...),
]);
```

| Variable | Contenu |
|---|---|
| `bookmarks` | Les signets de `Bookmarks::bookmarks()`. Requise. |
| `lists` | Les listes du membre, de `BookmarkLists::lists()` ; aucune par défaut. |
| `list` | La liste montrée ; tous les signets à null, la valeur par défaut. |
| `list_urls` | L'adresse de la page de chaque liste, par son identifiant ; une liste s'affiche sans lien sans elle. |
| `all_url` | L'adresse de la page de tous les signets. |
| `target_urls` | L'adresse de chaque cible, par sa clé `type:id` ; un libellé s'affiche sans lien sans elle. |
| `previous_url`, `next_url` | Les adresses des pages précédente et suivante ; un lien pour chacune qui n'est pas null. |
| `layout` | Une mise en page qui définit les blocs `head`, `title` et `content` ; `@PhilBookmarks/layout.html.twig` par défaut. |

Chaque signet montre son libellé, sa date, sa liste, son rappel et sa note, sauts de ligne gardés. Un signet dont la
cible a été retirée le dit, sans lien. L'application remplace trois blocs : `tools`, sous le titre, pour ses liens
d'import et d'export ; `list_actions`, sous les listes ; et `bookmark_actions`, qui lit le signet dans la variable
`bookmark`, pour ses formulaires pour annoter, ranger, rappeler et retirer.

## Une liste partagée

```php
return $this->render('@PhilBookmarks/shared_list.html.twig', [
    'shared' => $lists->shared($token, $viewer),
    'target_urls' => $urls->of(...),
]);
```

La page montre le nom de la liste et ses signets, jamais le membre ni les notes. Son adresse contient le secret : la
page demande donc aux moteurs de recherche de l'écarter et n'envoie aucun référent, et ses liens portent
`rel="noreferrer"`. `target_urls`, `previous_url`, `next_url` et `layout` fonctionnent comme plus haut.

## L'import

```php
return $this->render('@PhilBookmarks/import.html.twig', ['preview' => $files->preview($member, $html)]);
// once the member confirms:
return $this->render('@PhilBookmarks/import.html.twig', ['preview' => $files->import($member, $html), 'done' => true]);
```

Chaque lien du fichier montre son titre, son adresse, sa date, sa note, ses étiquettes, la liste où il va, qu'il est
gardé privé — et que le fichier le marquait public, s'il le faisait — et son résultat. Le bloc `confirm` contient le
formulaire d'import de l'application, montré seulement pour un aperçu qui a un lien à importer.

## L'export

```php
return $this->render('@PhilBookmarks/export.html.twig', ['omissions' => $files->omissions($member)]);
```

La page énumère les signets que le fichier laisse de côté faute d'adresse, et ceux qu'il contient sans leur rappel, ou
dit que le fichier contient tout. Le bloc `download` contient le lien de l'application vers le fichier.

## Le bouton

```twig
{{ include('@PhilBookmarks/toggle.html.twig', {
    bookmarked: kept['lesson:' ~ lesson.id] is defined,
    action: path('app_bookmark_toggle', {type: 'lesson', id: lesson.id}),
    token: csrf_token('bookmark'),
    label: lesson.title,
}) }}
```

Un formulaire qui envoie au contrôleur de l'application, qui appelle `Bookmarks::toggle()` ; son bouton porte
`aria-pressed` et un libellé qui nomme la cible. Il fonctionne sans JavaScript. Lisez `kept` une fois par page avec
`Bookmarks::among()`.

## Les messages

L'application remplace un message dans son propre `translations/phil_bookmarks+intl-icu.<locale>.php`, et un gabarit
dans `templates/bundles/PhilBookmarksBundle/`.

## La feuille de style

La mise en page du bundle n'a aucun style écrit dans la page, qui respecte donc une politique de sécurité du contenu
stricte. Elle charge `bundles/philbookmarks/bookmarks.css`, que `bin/console assets:install` publie et qu'AssetMapper
sert aussi, et suit le thème clair ou sombre de la personne. Une mise en page de l'application peut charger la même
feuille : ses règles s'appliquent dans un élément de la classe `phil-bookmarks`.
