<!-- phil-dev source-sha256=683e12f10c35d63838186a5ef3738d11d5cef32d3a0f009b4dc8c098b29d85b2 -->
# Installation

```sh
composer require phil/follow-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php`, après `PhilNotificationsBundle` :

```php
Phil\NotificationsBundle\PhilNotificationsBundle::class => ['all' => true],
Phil\FollowBundle\PhilFollowBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente, Symfony 8.2.2 ou une version plus récente, Doctrine DBAL 4.5 ou une
version plus récente et phil/notifications-bundle 0.3 ou une version plus récente.

## Les tables

Le bundle garde ses enregistrements dans sept tables de la connexion que nomme `connection`, par DBAL. Avec l'ORM de
Doctrine, son écouteur de schéma les ajoute au schéma que l'ORM génère pour cette connexion : `doctrine:migrations:diff`
écrit la migration qui les crée.

| Table | Ce qu'elle contient |
|---|---|
| `phil_follows` | Un suivi par membre et par sujet, son niveau, ses préférences et son début |
| `phil_follow_requests` | Les demandes qui attendent leur approbateur, une par demandeur, sujet et sorte |
| `phil_follow_mutuals` | Les relations mutuelles, une ligne par paire de membres |
| `phil_follow_activities` | Les activités publiées, jusqu'à la fin de leur conservation |
| `phil_follow_deliveries` | Les revendications de livraison, une par activité et par membre |
| `phil_follow_unseen` | Les notifications envoyées sur tous les canaux, par membre et par sujet, jusqu'à ce que le membre les voie |
| `phil_follow_visibility` | Si chaque membre qui a choisi cache ses abonnés |

Les instants sont des colonnes `datetime_utc_immutable`. Sur MySQL et MariaDB, les identifiants utilisent la collation
`utf8mb4_bin`, pour qu'ils se comparent octet par octet.

## Les routes

Les formulaires des gabarits envoient leurs données à quatre routes ; importez-les sous un préfixe de votre choix :

```yaml
# config/routes/phil_follow.yaml
phil_follow:
    resource: '@PhilFollowBundle/config/routes.php'
    prefix: /follow
```

Les formulaires vérifient le jeton CSRF `phil_follow` de Symfony, que le bundle déclare sans état :
`framework.csrf_protection` reste activé.

## Messenger et Scheduler

Sans Messenger, une activité est envoyée à ses abonnés dès sa publication. Avec Messenger, acheminez les messages du
bundle vers un transport asynchrone, à côté de ceux des notifications :

```yaml
framework:
    messenger:
        routing:
            Phil\FollowBundle\Application\Message\FanOutActivity: async
            Phil\NotificationsBundle\Application\Message\SendNotification: async
```

Avec Symfony Scheduler, le calendrier `phil_follow` purge chaque jour ; un worker le consomme :

```sh
bin/console messenger:consume scheduler_phil_follow
```

### L'état de la planification

Le bundle ajoute en tête `stateful: true` et `process_only_last_missed_run: true` à `scheduler.schedules.phil_follow`.
La planification garde sa dernière exécution dans le pool `cache.scheduler`, bâti sur `cache.app`, pour qu'un *worker*
qui redémarre reprenne où le précédent s'est arrêté, et, quand le service `lock.factory` existe, elle tourne sous le
verrou `scheduler_phil_follow`, dans un seul *worker* à la fois. Après un arrêt, les purges manquées entre-temps n'en
font qu'une : une purge retire tout ce qui a passé sa conservation quand elle tourne, et une deuxième ne trouverait plus
rien à retirer.

Les options de l'application passent par-dessus celles-ci, par exemple :

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        phil_follow:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, sans `lock_factory`, retire l'état et le verrou. `cache.app` garde ses éléments sur le système de
fichiers par défaut, et `lock.factory` prend le magasin que l'application donne au composant Lock, comme `LOCK_DSN` dans
la recette de Symfony : quand les *workers* de la planification tournent sur plusieurs hôtes, donnez-leur un pool et un
magasin de verrous partagés, comme Redis ou une base de données, sinon chaque hôte garde son propre état et son propre
verrou. Un verrou empêche seulement deux *workers* d'envoyer la même exécution : un message que Messenger livre de
nouveau après un échec atteint quand même le *handler* une deuxième fois.
