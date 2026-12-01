<!-- phil-dev source-sha256=e3b9c49c23df92612431b3c791c579ba7490fe95f4724c363cfe825475ac557b -->
# Workers

Le relais ne garde aucun état entre les lots ni entre les exécutions : l'entrepôt, le relais et l'exécuteur sont des
services sans état, et un processus de longue durée ne retient rien d'un lot au suivant. Chaque exécution est bornée :
un lot contient au plus `relay.batch_size` enregistrements, et une exécution se termine après ses lots, son temps ou
un signal.

## Sous un gestionnaire de processus

```ini
; supervisord
[program:outbox-relay]
command=php /srv/app/bin/console phil:outbox:relay --time-limit=3600
autorestart=true
```

L'exécution attend `--sleep` secondes après un lot qui n'a rien trouvé, et se termine après une heure pour que le
gestionnaire de processus en démarre une neuve. SIGTERM la termine après le lot en cours.

## Une seule exécution à la fois

Avec `relay.lock` et une fabrique de verrous — `lock.factory` de FrameworkBundle, présente quand `symfony/lock` est
installé —, une seule exécution à la fois détient le verrou `phil_outbox.relay`, renouvelé après chaque lot, pendant
deux fois le bail. Une exécution démarrée pendant qu'une autre le détient s'efface aussitôt. Employez un entrepôt de
verrous que tous les hôtes partagent quand le relais s'exécute sur plusieurs hôtes.

Sans le verrou, plusieurs exécutions partagent l'outbox en toute sécurité : chaque lot est pris à bail, de sorte que
deux exécutions ne livrent jamais le même enregistrement tant que son bail court, et les enregistrements d'une clé
d'ordre passent toujours l'un après l'autre. Désactivez `relay.lock` pour relayer avec plusieurs processus à la fois.

## Selon un horaire

```yaml
phil_outbox:
    scheduler:
        enabled: true
        frequency: 60
        max_batches: 10
```

Le bundle ajoute un horaire `phil_outbox` de Symfony Scheduler : toutes les `frequency` secondes, un message
`RelayOutbox`, qui ne porte rien, parvient à `RelayOutboxHandler`, qui relaie jusqu'à ce que l'outbox soit vide ou que
`max_batches` lots soient écoulés. Un *worker* de Messenger le consomme :

```sh
php bin/console messenger:consume scheduler_phil_outbox
```

Le déclencheur planifié exige `symfony/scheduler` et `symfony/messenger` ; un tic qui trouve une autre exécution
détenant le verrou ne fait rien.

### L'état de la planification

Le bundle ajoute en tête `stateful: true` et `process_only_last_missed_run: true` à `scheduler.schedules.phil_outbox`.
La planification garde sa dernière exécution dans le pool `cache.scheduler`, bâti sur `cache.app`, pour qu'un *worker*
qui redémarre reprenne où le précédent s'est arrêté, et, quand le service `lock.factory` existe, elle tourne sous le
verrou `scheduler_phil_outbox`, dans un seul *worker* à la fois. Après un arrêt, les tops manqués entre-temps n'en font
qu'un : un top relaie jusqu'à ce que l'outbox soit vide ou que `max_batches` lots soient passés, et le top suivant
continue. Le verrou de la planification et celui de `relay.lock` sont deux verrous : le premier garde les tops à un seul
*worker*, le second garde les exécutions, celle de la commande comprise, à une à la fois.

Les options de l'application passent par-dessus celles-ci, par exemple :

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        phil_outbox:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, sans `lock_factory`, retire l'état et le verrou. `cache.app` garde ses éléments sur le système de
fichiers par défaut, et `lock.factory` prend le magasin que l'application donne au composant Lock, comme `LOCK_DSN` dans
la recette de Symfony : quand les *workers* de la planification tournent sur plusieurs hôtes, donnez-leur un pool et un
magasin de verrous partagés, comme Redis ou une base de données, sinon chaque hôte garde son propre état et son propre
verrou. Un verrou empêche seulement deux *workers* d'envoyer la même exécution : un message que Messenger livre de
nouveau après un échec atteint quand même le *handler* une deuxième fois.

## La purge

Exécutez `phil:outbox:purge` selon un horaire distinct, par exemple un message récurrent de l'horaire de l'application
ou une entrée *cron*, pour retirer les enregistrements livrés dont la rétention est écoulée.
