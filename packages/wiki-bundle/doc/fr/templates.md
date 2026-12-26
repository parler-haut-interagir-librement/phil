<!-- phil-dev source-sha256=87de6148e21f0f068e967e1f8e81bec8f3efc00f08c395b311a3e135970c15cd -->
# Gabarits

Le bundle livre trois gabarits Twig et leurs messages anglais et français, dans le domaine `phil_wiki`. Il n'a ni route
ni contrôleur : l'application affiche les gabarits depuis ses propres contrôleurs, rend le contenu d'une page dans son
propre format, et met ses propres formulaires, avec leurs jetons CSRF, dans les blocs que les gabarits laissent vides.
TwigBundle trouve les gabarits sous `@PhilWiki`.

## Une page

```php
$view = $wiki->open($wikiKey, $slug, $member);
$id = $view->page->id();

return $this->render('@PhilWiki/page.html.twig', [
    'view' => $view,
    'body_html' => $renderer->render($this->ujo->toHtml($view->revision->content()), $wikiKey),
    'ancestors' => $wiki->ancestors($id, $member),
    'children' => $wiki->children($wikiKey, $id, $member),
    'categories' => $wiki->categoriesOf($id, $member),
    'backlinks' => $wiki->backlinks($id, $member),
    'history_url' => $this->generateUrl('app_wiki_history', ['id' => $id]),
    'protection' => $decider->decide($id, Gesture::Edit, $viewers->viewerOf($member)),
]);
```

| Variable | Contenu |
|---|---|
| `view` | La `PageView` de `WikiPages::open()` ou `get()`. Requise. |
| `body_html` | Le contenu de la révision rendu en HTML, liens compris, montré tel quel : l'application le rend et l'assainit. Requise. |
| `ancestors` | Les pages au-dessus, depuis le sommet, pour le fil d'Ariane ; aucune par défaut. |
| `children` | Les pages juste sous celle-ci ; aucune par défaut. |
| `categories` | Les catégories de la page ; aucune par défaut. |
| `backlinks` | Les pages qui mènent à celle-ci ; aucune par défaut. |
| `history_url` | L'adresse de l'historique de la page ; aucun lien sans elle. |
| `protection` | La `ProtectionDecision` du lecteur pour modifier, quand `phil/page-protection` protège les pages ; l'indicateur de protection de la page sinon. |
| `page_route` | La route d'une page, avec `wiki` et `slug` ; `phil_wiki_page` par défaut. |
| `category_route` | La route d'une catégorie, avec `wiki` et `category` ; `phil_wiki_category` par défaut. |
| `names` | Les noms affichés pour les identifiants des membres ; l'identifiant en leur absence. |
| `layout` | Une mise en page qui définit les blocs `head`, `title` et `content` ; `@PhilWiki/layout.html.twig` par défaut. |

La page montre son fil d'Ariane, son niveau, le slug par lequel on l'a atteinte après un renommage, sa protection, son
contenu, sa dernière révision et son auteur, puis ses catégories, les pages sous elle et les pages qui mènent à elle.
Avec `protection`, l'avis dit si le lecteur peut modifier la page, son motif, sa fin et s'il vient d'une page qui inclut
celle-ci. L'application met ses liens et ses formulaires pour modifier, déplacer, protéger et supprimer dans le bloc
`page_actions`, qui lit la page dans la variable `page`.

## L'historique

```php
return $this->render('@PhilWiki/history.html.twig', [
    'page' => $view->page,
    'revisions' => $revisions->history($id, $member, 51, $offset),
]);
```

| Variable | Contenu |
|---|---|
| `page` | La `Page`. Requise. |
| `revisions` | Les révisions de `Revisions::history()`, la plus récente d'abord. Requise. |
| `page_route` | La route d'une page, comme plus haut. |
| `compare_route` | La route d'une comparaison, avec `id`, `from` et `to` ; `phil_wiki_compare` par défaut. |
| `names`, `previous_url`, `next_url`, `layout` | Comme plus haut, et les adresses des pages plus récentes et plus anciennes. |

Chaque révision montre son numéro, son auteur, sa date, sa taille, la révision qu'elle restaure et son résumé, et mène à
ses changements depuis la précédente. Son ancre est `revision-<number>`. Le bloc `revision_actions`, qui lit la
révision dans la variable `revision`, contient le formulaire de l'application pour la restaurer. Une révision effacée
ne montre que son numéro, son auteur, sa date et le moment de son effacement, sans `revision_actions`, et aucune
comparaison n'y mène.

## Une comparaison

```php
return $this->render('@PhilWiki/compare.html.twig', [
    'page' => $view->page,
    'from' => $revisions->revision($id, $from, $member),
    'to' => $revisions->revision($id, $to, $member),
    'diff_html' => $revisions->compareHtml($id, $from, $to, $member),
    'history_url' => $this->generateUrl('app_wiki_history', ['id' => $id]),
]);
```

La page montre les deux révisions, leurs auteurs, leurs dates et leurs résumés, puis les changements de
`Revisions::compareHtml()`, tels quels : la mise en page marque le texte ajouté (`<ins>`) et retiré (`<del>`) par plus
que la couleur. `page_route`, `names` et `layout` fonctionnent comme plus haut.

## Les messages

L'application remplace un message dans son propre `translations/phil_wiki+intl-icu.<locale>.php`, et un gabarit dans
`templates/bundles/PhilWikiBundle/`.

## La feuille de style

La mise en page du bundle n'a aucun style écrit dans la page, qui respecte donc une politique de sécurité du contenu
stricte. Elle charge `bundles/philwiki/wiki.css`, que `bin/console assets:install` publie et qu'AssetMapper sert aussi,
et suit le thème clair ou sombre de la personne. Une mise en page de l'application peut charger la même feuille : ses
règles s'appliquent dans un élément de la classe `phil-wiki`.
