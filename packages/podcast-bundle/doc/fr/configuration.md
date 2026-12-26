<!-- phil-dev source-sha256=93cb83008aa2513216aa5b6d552f3ba343fea93e0d8af219f36a28f4df20cb01 -->
# Configuration

La configuration du bundle se trouve sous `phil_podcast` ; chaque option a une valeur par défaut :

```yaml
# config/packages/phil_podcast.yaml
phil_podcast:
    layout: 'podcast/base.html.twig'
    feed:
        items: 1000
    audio:
        max_bytes: 209715200
    private_feeds:
        keys: ['%env(PODCAST_FEED_KEY)%']
        standing: App\Podcast\ActiveSubscriptions
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `entity_manager` | `default` | Le gestionnaire d'entités Doctrine des tables. |
| `layout` | `@PhilPodcast/layout.html.twig` | Le gabarit que les pages étendent, avec les blocs `title`, `head` et `content`. |
| `per_page` | `20` | Le nombre d'épisodes par page d'un balado, 100 au plus. |
| `feed.items` | `500` | Le nombre maximal d'épisodes d'un fil, les plus récents, 5000 au plus. |
| `feed.max_age` | `300` | Combien de temps les caches gardent un fil public, ses chapitres et ses transcriptions, en secondes. |
| `audio.directory` | `%kernel.project_dir%/var/podcast/audio` | Où sont gardés les fichiers audio, hors du répertoire public. |
| `audio.max_bytes` | `524288000` | Le plus gros fichier audio. `upload_max_filesize` et `post_max_size` de PHP s'appliquent aussi. |
| `subscribers` | `null` | Un `SubscriberAccess` : qui entend les épisodes réservés aux abonnés. Les voteurs sur `PHIL_PODCAST_LISTEN` si l'option est nulle. |
| `private_feeds.keys` | `[]` | Les clés qui hachent les jetons, de 32 octets ou plus : la première hache, chacune retrouve, jusqu'à huit. Sans clé, il n'y a pas de fil privé. |
| `private_feeds.standing` | `null` | Un `SubscriberStanding` : si la personne qui détient un fil est toujours abonnée. Un fil s'ouvre jusqu'à sa révocation si l'option est nulle. |
| `downloads.enabled` | `true` | Compte les téléchargements. |
| `downloads.cache` | `cache.app` | Le pool de cache qui garde le sel du jour, partagé par les serveurs et jamais sauvegardé. |
| `downloads.crawlers` | `null` | Un `CrawlerDetector` : quels agents utilisateurs sont des robots. Une courte liste si l'option est nulle. |

Tirez chaque clé au hasard et gardez-la avec les secrets de l'application, par exemple avec `openssl rand -base64 32`.
Pour en changer, mettez la nouvelle en premier et gardez l'ancienne : les fils émis sous une clé cessent de s'ouvrir une
fois qu'elle est retirée.
