<!-- phil-dev source-sha256=67f7a6a4803d6762f2e4a9db5dbacfce932f74163c7115266aa95498d737468c -->
# Levée automatique

Un incident prend fin à sa fin, que quoi que ce soit s'exécute ou non : passé sa fin, il ne suspend rien, et chaque
point de contrôle laisse passer la requête. La levée **consigne** cette fin dans le journal — levé à sa fin, sans
acteur — et envoie l'`IncidentLifted` de la bibliothèque, une seule fois.

## Le message différé

Avec Messenger installé et le bus de `lifting.bus` enregistré, chaque incident démarré ou prolongé envoie le
`Phil\IncidentMode\Messenger\LiftIncident` de la bibliothèque, qui porte l'identifiant de l'incident et rien d'autre,
différé jusqu'à sa fin. Son *handler*, enregistré par le bundle, consigne la fin dès qu'elle est échue ; un incident
prolongé depuis attend le message de sa prolongation. Acheminez-le vers un transport qui prend en charge les délais :

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            async: '%env(MESSENGER_TRANSPORT_DSN)%'
        routing:
            Phil\IncidentMode\Messenger\LiftIncident: async
```

`lifting.messenger: false` n'envoie aucun message, et le balayage seul consigne les fins.

## Le balayage récurrent

Un transport peut perdre un message. Avec Symfony Scheduler installé, le bundle enregistre `IncidentSchedule`, la
planification `incident_mode`, qui envoie le `LiftExpiredIncidents` de la bibliothèque toutes les cinq minutes : son
*handler* consigne la fin de chaque incident qui l'a dépassée, cent à la fois. Un *worker* le consomme :

```sh
php bin/console messenger:consume async scheduler_incident_mode
```

`lifting.schedule.name` et `lifting.schedule.frequency` changent son nom et sa fréquence ; `lifting.schedule: false` le
laisse de côté. Deux *workers* qui consignent la même fin envoient son événement une seule fois : la bibliothèque lève
par une mise à jour conditionnelle.

### L'état de la planification

Le bundle ajoute en tête `stateful: true` et `process_only_last_missed_run: true` à `scheduler.schedules.incident_mode`.
La planification garde sa dernière exécution dans le pool `cache.scheduler`, bâti sur `cache.app`, pour qu'un *worker*
qui redémarre reprenne où le précédent s'est arrêté, et, quand le service `lock.factory` existe, elle tourne sous le
verrou `scheduler_incident_mode`, dans un seul *worker* à la fois. Après un arrêt, les balayages manqués entre-temps
n'en font qu'un : un balayage lève chaque incident dont la fin est venue quand il tourne. Avec un autre
`lifting.schedule.name`, les options suivent ce nom.

Les options de l'application passent par-dessus celles-ci, par exemple :

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        incident_mode:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, sans `lock_factory`, retire l'état et le verrou. `cache.app` garde ses éléments sur le système de
fichiers par défaut, et `lock.factory` prend le magasin que l'application donne au composant Lock, comme `LOCK_DSN` dans
la recette de Symfony : quand les *workers* de la planification tournent sur plusieurs hôtes, donnez-leur un pool et un
magasin de verrous partagés, comme Redis ou une base de données, sinon chaque hôte garde son propre état et son propre
verrou. Un verrou empêche seulement deux *workers* d'envoyer la même exécution : un message que Messenger livre de
nouveau après un échec atteint quand même le *handler* une deuxième fois.

## Sans Messenger

Quand le bus n'est pas là, le bundle n'enregistre ni le message ni la planification, et une tâche cron consigne les
fins :

```cron
*/5 * * * * php /srv/app/bin/console phil:incident:lift --expired
```

## Dans un worker

Les services du bundle ne gardent rien entre deux requêtes : chaque réponse lit les incidents en vigueur à ce
moment-là, de sorte qu'un *worker* de longue durée voit un incident prendre fin à sa fin.
