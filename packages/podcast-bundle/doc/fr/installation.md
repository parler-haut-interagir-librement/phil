<!-- phil-dev source-sha256=2e1d0ea0c495150b54a8bca3343385e91e183b802b32c1705dd325a47764687c -->
# Installation

```sh
composer require phil/podcast-bundle
```

La recette Flex enregistre le bundle et écrit `config/packages/phil_podcast.yaml` et `config/routes/phil_podcast.yaml`.
Sans Flex, enregistrez le bundle et celui du kit, puis écrivez [les routes](#les-routes) :

```php
// config/bundles.php
Phil\UxKitBundle\PhilUxKitBundle::class => ['all' => true],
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

### Mettre à niveau depuis la 0.1

Exécutez la migration avant le nouveau code, qui lit trois nouvelles colonnes. `doctrine:migrations:diff` l'écrit, et
chaque ligne est gardée :

| Table | Colonne |
|---|---|
| `phil_podcast_episode` | `rich_notes`, un long texte, facultatif |
| `phil_podcast_transcript` | `captions`, un booléen, faux par défaut |
| `phil_podcast_downloads` | `carried_over`, un entier, 0 par défaut |

Une copie de `episode.html.twig` dans votre application montre les [notes riches](episodes.md#les-notes-riches) une fois
que vous y reprenez leur partie du nouveau gabarit.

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

Les deux pages ont besoin de `symfony/twig-bundle`, `symfony/translation`, `symfony/ux-twig-component`,
`twig/extra-bundle` et `twig/intl-extra`, qui écrit les dates et les noms des langues :

```sh
composer require symfony/asset symfony/twig-bundle symfony/translation symfony/ux-twig-component twig/extra-bundle twig/intl-extra
```

Elles sont dessinées avec les recettes `Badge`, `Button`, `Card`, `Collapsible`, `Pagination` et `SkipLink` du kit PHIL
UX, que le Symfony UX Toolkit copie dans l'application :

```sh
for recipe in badge button card collapsible pagination skip-link; do
    php bin/console ux:install $recipe --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
done
```

On les trouve sous le sous-répertoire des composants de la configuration `ux_toolkit` ; là où le Toolkit n'est pas
activé, comme souvent en production, répétez-le dans `phil_ux_kit.components.subdirectory`. Le kit journalise les
recettes qui manquent.

Les pages étendent la mise en page du kit, qui charge sa feuille de style avec `symfony/asset`, puis celle du bundle,
`podcast.css`, que `bin/console assets:install` publie, sauf si `layout` nomme la vôtre.

Sans ces paquets, les fils et les fichiers fonctionnent, et les deux routes des pages répondent par une erreur. Sans les
recettes, les deux pages échouent.

## Une fois par jour

Quand les téléchargements sont comptés, exécutez la commande qui supprime les empreintes des jours passés, par une tâche
cron :

```sh
php bin/console phil:podcast:purge
```
