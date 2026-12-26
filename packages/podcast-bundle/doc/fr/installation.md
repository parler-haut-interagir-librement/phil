<!-- phil-dev source-sha256=ff550c51cb0740c9b6040de495046ea3a4712c491747b3224fd700a3a956d52e -->
# Installation

```sh
composer require phil/podcast-bundle
```

La recette Flex enregistre le bundle et écrit `config/packages/phil_podcast.yaml` et `config/routes/phil_podcast.yaml`.
Sans Flex, enregistrez le bundle, puis écrivez [les routes](#les-routes) :

```php
// config/bundles.php
Phil\PodcastBundle\PhilPodcastBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-dom`, `ext-fileinfo`, `ext-filter`, `ext-libxml`,
`ext-mbstring` et `ext-xmlwriter`, Symfony 8.2 ou une version plus récente, et Doctrine ORM 3.8 ou une version plus récente.

## Les tables

Les entités sont mappées quand DoctrineBundle est enregistré. Écrivez la migration, lisez-la, puis exécutez-la :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Elle crée sept tables : `phil_podcast_show`, `phil_podcast_episode`, `phil_podcast_transcript`,
`phil_podcast_chapters`, `phil_podcast_private_feed`, `phil_podcast_downloads` et `phil_podcast_listener`.

## Les routes

```yaml
# config/routes/phil_podcast.yaml
phil_podcast:
    resource: '@PhilPodcastBundle/config/routes.php'
    prefix: /podcasts
```

| Route | Adresse |
|---|---|
| `phil_podcast_show` | `/podcasts/{podcast}`, la page d'un balado |
| `phil_podcast_feed` | `/podcasts/{podcast}/feed.xml` |
| `phil_podcast_episode` | `/podcasts/{podcast}/episodes/{episode}`, la page d'un épisode |
| `phil_podcast_audio` | `/podcasts/{podcast}/episodes/{episode}/audio.mp3`, ou `.m4a` |
| `phil_podcast_chapters` | `/podcasts/{podcast}/episodes/{episode}/chapters.json` |
| `phil_podcast_transcript` | `/podcasts/{podcast}/episodes/{episode}/transcript.{language}.vtt`, ou `.srt`, ou `.json` |

Le fil, l'audio, les chapitres et les transcriptions ont une seconde route, `phil_podcast_private_…`, sous
`/podcasts/{podcast}/private/{token}`, pour les [fils privés](subscribers.md).

Choisissez le préfixe une fois pour toutes : les répertoires et les applications de balados gardent l'adresse du fil.

Les adresses d'un fil sont absolues, sur l'hôte de la requête : réglez `framework.trusted_hosts`, pour qu'un en-tête
`Host` forgé ne s'écrive pas dans un fil mis en cache, et `framework.router.default_uri` pour les commandes.

## Les pages

Les deux pages ont besoin de `symfony/twig-bundle`, `symfony/translation`, `twig/extra-bundle` et `twig/intl-extra`, qui
écrit les dates et les noms des langues :

```sh
composer require symfony/twig-bundle symfony/translation twig/extra-bundle twig/intl-extra
```

Sans eux, les fils et les fichiers fonctionnent, et les deux routes des pages répondent par une erreur.

## Une fois par jour

Quand les téléchargements sont comptés, exécutez la commande qui supprime les empreintes des jours passés, par une tâche
cron :

```sh
php bin/console phil:podcast:purge
```
