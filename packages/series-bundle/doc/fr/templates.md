<!-- phil-dev source-sha256=633633ba3e300b591c4ac432123f25a5c5256c5b22d94070f8086d35ae9d1599 -->
# Gabarits

Le bundle fournit deux gabarits Twig et leurs messages en anglais et en français, dans le domaine `phil_series`. Il
n'a ni route ni contrôleur : l'application affiche les gabarits depuis ses propres contrôleurs, qui lisent
`SeriesNavigation` et `ReadingTracker`, et donne l'adresse du contenu de chaque entrée, qu'elle seule connaît.
TwigBundle trouve les gabarits sous `@PhilSeries`.

## La table des matières

```php
return $this->render('@PhilSeries/series.html.twig', [
    'toc' => $navigation->tableOfContents($seriesId),
    'progress' => null === $member ? null : $reading->progress($member, $seriesId),
    'next_expected' => $navigation->nextExpected($seriesId),
    'entry_urls' => $urls, // entry id => address of the lesson, the article or the episode
]);
```

| Variable | Contenu |
|---|---|
| `toc` | La `TableOfContents`. Obligatoire. |
| `progress` | La `ReadingProgress` du lecteur ; aucune pour un visiteur, qui ne voit ni état ni barre de progression. |
| `next_expected` | La date où la prochaine entrée est attendue, de `SeriesNavigation::nextExpected()` ; aucune par défaut. |
| `entry_urls` | L'adresse du contenu de chaque entrée, par identifiant d'entrée ; le titre seul quand elle manque. |
| `layout` | Une mise en page qui définit les blocs `head`, `title` et `content` ; `@PhilSeries/layout.html.twig` par défaut. |

La page montre le statut de la série, son nombre d'entrées et la date où la prochaine est attendue ; pour un lecteur,
une barre `<progress>` avec le nombre d'entrées lues, la prochaine à lire, ou un avis une fois la série lue. Les entrées
viennent en liste ordonnée, par saison quand la série en a — une saison sans entrée le dit —, numérotées dans leur
saison. Chaque entrée porte l'état du lecteur, lue, à lire ou verrouillée : une entrée verrouillée n'a pas de lien, et
montre la date où elle ouvre quand cette date est connue. Le bloc `series_actions`, au-dessus des entrées, est l'endroit
où l'application met ses formulaires, pour commencer la série ou la suivre.

## Précédente et suivante

```twig
{{ include('@PhilSeries/navigation.html.twig', {
    neighbours: neighbours,
    series_title: series.title,
    series_url: path('series', {id: series.id}),
    entry_urls: urls,
}) }}
```

| Variable | Contenu |
|---|---|
| `neighbours` | Les `Neighbours` de `SeriesNavigation::neighbours()`. Obligatoire. |
| `series_title` | Le titre de la série, pour l'étiquette de la navigation et le lien vers elle. Obligatoire. |
| `series_url` | L'adresse de la table des matières. Obligatoire. |
| `entry_urls` | L'adresse du contenu de chaque entrée, par identifiant d'entrée ; le titre seul quand elle manque. |

La navigation lie l'entrée d'avant, avec `rel="prev"`, la table des matières avec la place de l'entrée — « 2 sur 3 » —,
et l'entrée d'après, avec `rel="next"` ; rien à l'un ou l'autre bout.

## Changer les pages

Remplacez un gabarit dans `templates/bundles/PhilSeriesBundle/`, ou étendez-le et remplissez son bloc. Passez `layout`
pour mettre la page dans celle de l'application.

## La feuille de style

La mise en page du bundle n'a aucun style écrit dans la page, qui respecte donc une politique de sécurité du contenu
stricte. Elle charge `bundles/philseries/series.css`, que `bin/console assets:install` publie et qu'AssetMapper sert
aussi, et suit le thème clair ou sombre de la personne. Une mise en page de l'application peut charger la même feuille :
ses règles s'appliquent dans un élément de la classe `phil-series`.
