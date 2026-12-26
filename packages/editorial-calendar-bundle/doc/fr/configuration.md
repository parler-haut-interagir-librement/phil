<!-- phil-dev source-sha256=2ae7ed985a7873a16983572cde8d58ef0f48134a108fdb82e73b7e3f6663cd1e -->
# Configuration

La configuration du bundle est sous `phil_editorial_calendar` :

```yaml
# config/packages/phil_editorial_calendar.yaml
phil_editorial_calendar:
    time_zone: America/Toronto
    first_day: 7
    review: { minimum_spacing: 3600, maximum_gap: 604800 }
    publisher: App\Editorial\ArticlePublisher
    contents: App\Editorial\Articles
    authors: App\Editorial\Writers
    feed: { domain: example.org }
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `entity_manager` | `default` | Le gestionnaire d'entités Doctrine des tables. Le bundle associe ses entités au gestionnaire par défaut : avec un autre, associez-y vous-même son dossier `src/Domain/Model`. |
| `layout` | `@PhilEditorialCalendar/layout.html.twig` | Le gabarit que les pages étendent, avec les blocs `title` et `content` ; par défaut, celui de `phil/ux-kit-bundle`. |
| `time_zone` | `null` | Le fuseau horaire dans lequel les gens planifient ; celui de PHP si la valeur est nulle. |
| `first_day` | `1` | Le premier jour d'une semaine, de 1 pour lundi à 7 pour dimanche. |
| `max_entries` | `1000` | Combien d'éléments seuls, et combien de lots, une période montre au plus ; 5 000 au plus. Au-delà, la page le dit et ne signale aucun conflit. |
| `per_page` | `50` | Combien d'éléments ou de lots contient une page de liste ; 200 au plus. |
| `review.minimum_spacing` | `0` | Les secondes voulues au moins entre deux publications ; 0 pour ignorer leur espacement. |
| `review.maximum_gap` | `null` | Les secondes sans publication au-delà desquelles un trou est signalé ; aucun si la valeur est nulle. |
| `publisher` | `null` | Un `ContentPublisher` qui publie les contenus ; si la valeur est nulle, rien ne sort tout seul. |
| `max_attempts` | `3` | Combien de fois une publication due est tentée avant d'attendre une personne ; 20 au plus. |
| `transitions` | `null` | Un `TransitionReader` des transitions montrées à côté des éléments ; celles de `phil/scheduled-transitions-bundle` si la valeur est nulle. |
| `contents` | `null` | Un `ContentLibrary` qui donne les titres et les adresses des contenus. |
| `authors` | `null` | Un `AuthorDirectory` qui donne les noms des auteurs et autrices. |
| `access` | `null` | Un `CalendarAccess` qui dit qui voit, planifie et publie ; les voters si la valeur est nulle. |
| `feed.domain` | `null` | Le nom d'hôte dans les identifiants des événements, écrit tel quel, jamais une variable d'environnement ; aucune adresse secrète si la valeur est nulle. |
| `feed.name` | `Editorial calendar` | Le nom du calendrier dans l'application qui s'abonne. |

Les services sont nommés par leur identifiant ; leurs interfaces sont dans [Points d'extension](extension-points.md).

Changer `feed.domain` donne un autre identifiant à chaque événement : une application de calendrier peut alors montrer
chacun deux fois pendant un moment.
