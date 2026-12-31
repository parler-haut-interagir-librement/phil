<!-- phil-dev source-sha256=e54257f3f6f5b5355d054781d6a8a25f53b2ea3299e64a2ad118d19c5a5d44c5 -->
# Le fil

`/podcasts/{podcast}/feed.xml` est du RSS 2.0 avec les espaces de noms d'iTunes et de Podcasting 2.0. Donnez son adresse
aux répertoires.

| Du balado | Source |
|---|---|
| `title`, `description`, `language`, `copyright` | `ShowDetails` |
| `link` | `website`, sinon la page du balado |
| `atom:link`, `rel="self"` | L'adresse du fil |
| `lastBuildDate` | Le dernier changement du balado ou d'un épisode du fil |
| `itunes:author`, `itunes:type`, `itunes:image`, `itunes:explicit`, `itunes:category` | `ShowDetails` |
| `podcast:guid`, `podcast:locked`, `podcast:funding`, `podcast:person` | Le balado |
| `itunes:new-feed-url` | L'adresse du fil, pour un [balado importé](moving.md) |

| D'un épisode | Source |
|---|---|
| `title`, `description` | Son titre et ses notes, sinon ses notes riches, sinon son titre |
| `content:encoded` | Ses [notes riches](episodes.md#les-notes-riches), quand il en a |
| `guid` | Son identifiant, ou le `guid` avec lequel il a été importé ; il ne change jamais |
| `pubDate` | Sa date de publication |
| `enclosure`, `itunes:duration` | Son audio |
| `itunes:episodeType`, `itunes:season`, `itunes:episode`, `itunes:image`, `itunes:explicit` | `EpisodeDetails` |
| `podcast:transcript` | Une par langue et par format : WebVTT, SRT, JSON ; avec `rel="captions"` quand elle écrit aussi les sons |
| `podcast:chapters` | Ses chapitres, en `application/json+chapters` |
| `podcast:person` | Ses personnes ; s'il n'en a pas, les applications prennent celles du balado |

- Le fil contient les épisodes parus et destinés à tous, du plus récent au plus ancien, `feed.items` au plus. Rien n'y
  dit qu'il en existe d'autres.
- Aucune adresse de courriel n'est publiée : `itunes:owner` est laissé de côté, comme l'attribut `owner` de
  `podcast:locked`. Un répertoire qui prouve la propriété d'un fil par une adresse demande un autre moyen.
- `itunes:summary` n'est pas écrit :
  [les balises qu'Apple lit](https://help.apple.com/itc/podcasts_connect/en.lproj/itcb54353390.html) ne l'ont plus, au
  30 décembre 2026 ; `description` le remplace.
- Le fil a un `ETag` : une application qui l'a déjà reçoit un `304`.
- Le fil, les chapitres et les transcriptions d'un épisode destiné à tous peuvent être lus par un lecteur d'un autre
  site.

- Le fil est récrit à chaque demande, en cinq requêtes quoi qu'il contienne ; 5000 épisodes font environ 12 Mo et
  prennent 40 Mo de mémoire. Baissez `feed.items` pour un long balado sur un petit serveur.

## Avant de le donner à un répertoire

`phil:podcast:check` lit le fil public tel qu'il est servi et nomme ce qui est à corriger, selon la norme
[PSP-1](https://github.com/Podcast-Standards-Project/PSP-1-Podcast-RSS-Specification). Elle se termine par une erreur
quand elle trouve quelque chose :

```sh
php bin/console phil:podcast:check dice-and-tales
```

| Problème | Ce qu'il dit |
|---|---|
| `no_episode` | Aucun épisode n'est paru pour tous : un répertoire refuse un fil vide. |
| `long_description` | Une description ou des notes de plus de 4000 octets, où une lettre accentuée en prend deux. |
| `cover_type` | Une couverture dont l'adresse ne finit pas par `.jpg`, `.jpeg` ou `.png`. |
| `missing_number` | Un épisode complet sans numéro dans un balado en série. |

`FeedCheck::findings()` donne la même liste à une de vos pages ; la phrase de chacun est la traduction de
`FeedFinding::$issue->translationKey()` dans le domaine `phil_podcast`. La taille des couvertures n'est pas vérifiée, ni
les règles propres à un seul répertoire.
