<!-- phil-dev source-sha256=ca2caec55a32cadf57c60c9003957ea4868b014cabc0606f68c2dbf86f1f1187 -->
# Gabarits

Le bundle fournit trois gabarits Twig et leurs messages en anglais et en français, dans le domaine `phil_roadmap`. Il
n'a ni route ni contrôleur : l'application affiche les gabarits depuis ses propres contrôleurs, qui lisent
`RoadmapPages` et `Links`, et met ses propres formulaires, avec leurs jetons CSRF, dans les blocs que les gabarits
laissent vides. TwigBundle trouve les gabarits sous `@PhilRoadmap`.

## La feuille de route d'un tableau

```php
return $this->render('@PhilRoadmap/roadmap.html.twig', [
    'board' => 'Product roadmap',
    'columns' => $pages->columns('product'),
    'item_urls' => $itemUrls, // item id => address of its page
    'changelog_url' => $this->generateUrl('roadmap_shipped'),
]);
```

| Variable | Ce qu'elle contient |
|---|---|
| `board` | Le titre du tableau. Obligatoire. |
| `columns` | Les trois colonnes de `RoadmapPages::columns()`. Obligatoire. |
| `item_urls` | L'adresse de la page de chaque élément, par identifiant ; le titre sans lien pour un élément laissé de côté. |
| `changelog_url` | L'adresse des éléments livrés ; aucun lien quand elle est absente. |
| `layout` | Une mise en page qui définit les blocs `head`, `title` et `content` ; `@PhilRoadmap/layout.html.twig` par défaut. |

Chaque colonne, « maintenant », « bientôt » et « plus tard », liste ses éléments, les plus appuyés d'abord, avec leur
compte. Le bloc `roadmap_actions`, au-dessus des colonnes, reçoit le formulaire de l'application pour planifier un
élément.

## La page d'un élément

```php
$item = $pages->get($id);

return $this->render('@PhilRoadmap/item.html.twig', [
    'item' => $item,
    'ideas' => $links->ideasOf($item->id()),
    'idea_urls' => $ideaUrls, // idea id => address of its page
    'board_url' => $this->generateUrl('roadmap'),
]);
```

| Variable | Ce qu'elle contient |
|---|---|
| `item` | Le `RoadmapItem`. Obligatoire. |
| `ideas` | Les idées liées, de `Links::ideasOf()` ; aucune par défaut. |
| `idea_urls` | L'adresse de la page de chaque idée, par identifiant ; le titre sans lien pour une idée laissée de côté. |
| `board_url` | L'adresse de la feuille de route, pour le retour ; aucune par défaut. |
| `layout` | Comme pour la feuille de route. |

La page montre la colonne d'un élément ouvert, ou son état une fois fermé, son compte et la date de son dernier
changement ; un élément livré nomme sa version, avec un lien vers ses notes quand elles ont une adresse, et un élément
abandonné donne sa raison. Le résumé s'affiche en texte brut, ses lignes gardées, tant que l'application ne remplace
pas le bloc `item_summary` par son propre rendu Markdown. Ses formulaires vont dans `item_actions` : modifier,
déplacer, lier une idée, livrer, abandonner, rouvrir. Suivent les idées derrière l'élément, chacune avec son compte.

## Les éléments livrés ou abandonnés

```php
return $this->render('@PhilRoadmap/changelog.html.twig', [
    'board' => 'Product',
    'items' => $pages->shipped('product', 21, $offset),
    'next_url' => $nextUrl,
]);
```

| Variable | Ce qu'elle contient |
|---|---|
| `board` | Le titre du tableau. Obligatoire. |
| `items` | Les éléments de `RoadmapPages::shipped()` ou de `RoadmapPages::dropped()`. Obligatoire. |
| `dropped` | Si les éléments sont ceux abandonnés, pour le titre ; `false` par défaut. |
| `item_urls` | Comme pour la feuille de route. |
| `board_url` | L'adresse de la feuille de route, pour le retour ; aucune par défaut. |
| `previous_url`, `next_url` | Les adresses des pages précédente et suivante ; un lien pour chacune qui n'est pas nulle. |
| `layout` | Comme pour la feuille de route. |

Chaque élément montre son état, sa version — liée à ses notes quand elles ont une adresse —, la date de sa fermeture
et, pour un élément abandonné, sa raison.

## Changer les pages

Remplacez un gabarit dans `templates/bundles/PhilRoadmapBundle/`, ou étendez-le et remplissez ses blocs. Passez `layout`
pour mettre la page dans celle de l'application.

## La feuille de style

La mise en page du bundle n'a aucun style écrit dans la page, qui respecte donc une politique de sécurité du contenu
stricte. Elle charge `bundles/philroadmap/roadmap.css`, que `bin/console assets:install` publie et qu'AssetMapper sert
aussi, et suit le thème clair ou sombre de la personne. Une mise en page de l'application peut charger la même feuille :
ses règles s'appliquent dans un élément de la classe `phil-roadmap`.
