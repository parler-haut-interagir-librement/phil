<!-- phil-dev source-sha256=4d1e801fd37a26b8c303f1626877ac48cc5f372c851ec6e28e797abc3243c014 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

## Les ports

Écrivez un service qui implémente le port, dans `Phil\PodcastBundle\Application\Contract`, et nommez-le dans l'option :

| Port | Option | Ce qu'il dit |
|---|---|---|
| `SubscriberAccess` | `subscribers` | Qui entend sur le site les épisodes réservés aux abonnés |
| `SubscriberStanding` | `private_feeds.standing` | Si la personne qui détient un fil privé est toujours abonnée |
| `CrawlerDetector` | `downloads.crawlers` | Quels agents utilisateurs sont des robots |

Quatre autres se remplacent par un alias de leur interface vers votre propre service, comme les dépôts et le
`DownloadLog` de `Phil\PodcastBundle\Domain\Contract` :

| Port | Par défaut |
|---|---|
| `AudioStorage` | Un répertoire du serveur. Avec plusieurs serveurs, donnez-lui un répertoire partagé, ou écrivez le vôtre : il répond par un chemin local. |
| `PodcastUrls` | Les routes du bundle. |
| `RemoteFiles` | `phil/safe-http`, pour les fichiers d'un balado importé. Le vôtre refuse aussi les réseaux privés. |
| `Phil\Audio\Contract\MetadataReader` | Aucun ; `phil/audio-bundle` en enregistre un. |

## Les événements

Émis par le répartiteur PSR-14, dans `Phil\PodcastBundle\Domain\Event` :

| Événement | Contenu |
|---|---|
| `EpisodePublished` | `podcast`, `episode`, et `at`, qui peut être à venir |
| `EpisodeUnpublished`, `EpisodeRemoved` | `podcast`, `episode` |
| `PrivateFeedIssued`, `PrivateFeedRevoked` | `podcast`, `subscriber` ; jamais le jeton |

`Podcasts::remove()` émet `EpisodeRemoved` pour chaque épisode, et rien pour les fils privés qu'il supprime.

## Les gabarits

Les pages étendent le gabarit nommé par `layout`, qui définit les blocs `title`, `head` et `content`. Celui du bundle n'a
aucun style écrit dans la page, qui respecte donc une politique de sécurité du contenu stricte ; le vôtre peut charger la
même feuille, `bundles/philpodcast/podcast.css`, qui donne aux pages leur largeur et leurs marges. Pour changer une page,
copiez son gabarit dans `templates/bundles/PhilPodcastBundle/` : chacun commence par la liste de ses variables. Tout ce
qu'écrit une personne est échappé, sauf les notes riches, qu'`EpisodeDetails` a assainies : n'ajoutez `|raw` à rien
d'autre.

Les phrases sont dans le domaine `phil_podcast`. Le rôle d'une personne qui n'y a pas de traduction est montré tel quel.
