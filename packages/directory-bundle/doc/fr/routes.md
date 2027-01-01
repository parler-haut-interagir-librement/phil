<!-- phil-dev source-sha256=80e5e02e35fb47eb84a7933db2a7fdbb39e5ba04b0f629980b895e6deebc2199 -->
# Routes et pages

```yaml
# config/routes/phil_directory.yaml
phil_directory:
    resource: .
    type: phil_directory
```

Le chargeur ajoute neuf routes pour chaque genre, nommées `phil_directory_{genre}_{action}`, et celles de ses options :

| Action | Chemin | Méthodes |
|---|---|---|
| `index` | `podcasts`, `podcasts?page=2`, `podcasts?category=history` | GET |
| `new` | `podcasts/new` | GET, POST |
| `show` | `podcasts/{slug}` | GET |
| `edit` | `podcasts/{id}/edit` | GET, POST |
| `editors` | `podcasts/{id}/editors` | GET, POST |
| `history` | `podcasts/{id}/history` | GET |
| `publish` | `podcasts/{id}/publish` | POST |
| `refuse` | `podcasts/{id}/refuse` | POST |
| `confirm` | `podcasts/{id}/confirm` | POST |
| `claim`, avec `claims` | `podcasts/{id}/claim` | GET, POST |
| `claims`, avec `claims` | `podcasts/claims` | GET |
| `decide`, avec `claims` | `podcasts/claims/{claim}` | GET, POST |
| `nearby`, avec `nearby` | `podcasts/nearby` | GET, POST |

`podcasts/claims` et `podcasts/nearby` passent avant les adresses des fiches, comme `podcasts/new` : avant d'activer l'une
ou l'autre option, vérifiez qu'aucune fiche du genre n'a cette adresse, ou choisissez un autre mot.

`{id}` est l'UUID de la fiche, en minuscules, tel que l'accepte `Requirement::UUID` de symfony/routing ; les mots
viennent de `words`. La page des rédacteurs porte aussi qui trouve la fiche ([Fiches](listings.md)) ; la page d'une
fiche qui n'est pas listée répond avec `X-Robots-Tag: noindex, noarchive`. La locale est celle de la requête. Une page
que personne n'a le droit de voir répond 403, une fiche inconnue 404, un formulaire refusé 422.

La liste d'un genre montre `page_size` fiches par page, par *slug*, avec des liens vers la page précédente et la
suivante (`rel="prev"`, `rel="next"`) ; `?page=` prend un nombre de 1 à 999999999 : ce qui n'est pas un nombre
entier se lit comme la première page, un nombre hors de ces bornes comme la borne la plus proche, et une page au-delà
de la dernière répond 404.

`?category=` garde les fiches d'une catégorie du genre, par sa clé, et de celles qui sont en dessous : une catégorie que
le genre n'a pas répond 404, et un genre sans `categories` l'ignore.

## Gabarits

Les pages produisent le rendu de `@PhilDirectory/index`, `show`, `form`, `editors`, `history`, `claim`, `claims` et
`nearby`, qui étendent chacun `@PhilDirectory/layout.html.twig`, dont le bloc `meta` de l'en-tête porte la
`<meta name="robots">` d'une fiche qui n'est pas listée. Une application les remplace dans
`templates/bundles/PhilDirectoryBundle/`.

| Gabarit | Variables |
|---|---|
| `index` | `genre`, `listings` (la page), `page` (son numéro), `next` (si une page suit), `categories` (celles du genre, `ListingCategory`), `category` (celle qui est demandée, ou `null`) |
| `show` | `genre`, `page`, `listing`, `data`, `related` (une liste de `RelatedListings`), `robots` (les directives aux robots, ou `null`), `fields` (les valeurs montrées), `categories`, `hours` (`OpeningHours`, ou `null`), `contacts` (les `ContactCard` publiques), `prices` (`PriceLine`), et avec `contact_details`, `address` et `contact` quand la fiche les a |
| `form` | `genre`, `form`, `listing`, `id`, et pour une fiche qui existe, `refusal` (`DraftRefusal`, ou `null`), `online`, `confirm` (un formulaire) |
| `editors` | `genre`, `form`, `listing`, `id` |
| `history` | `genre`, `listing`, `id`, `versions`, `refusal`, `publish` et `refuse` (des formulaires) |
| `claim` | `genre`, `id`, `title`, `claim` (`ListingClaim`, ou `null`), `obstacle` (`writes`, `waits`, `too_many` ou `null`), `form`, `withdraw` |
| `claims` | `genre`, `claims` (chacune avec `claim`, `id`, `title` et `form`), `errors`, `answered` (chacune avec `claim`, `id` et `title`), `proof_months` |
| `nearby` | `genre`, `form`, `listings` (`NearbyListing`), `cut`, `max`, `city`, `radius`, `within`, `reach` |

## Traductions

Les libellés utilisent le domaine `phil_directory`, en français et en anglais, sous `translations/`.

## Plan du site

`DirectoryUrlProvider` porte l'étiquette `phil_sitemap.url_provider` : une section par genre, nommée par sa clé — une
clé qui se termine par un trait de soulignement et des chiffres, comme `season_2`, prend un trait d'union à la place de
ce trait de soulignement, `season-2` (`Sitemap::sectionNamed()`) —, avec la liste du genre et chaque fiche publiée dans
`sitemap_locale` avec un *slug*, sauf celles que leur référencement masque et celles que leur auteur garde hors des
moteurs de recherche, lues par tranches de 500.
