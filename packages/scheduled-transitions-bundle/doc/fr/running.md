<!-- phil-dev source-sha256=b057abd6d683559701180bd1586ced28570f1ccad22da32c759cc5dc9ade13a9 -->
# Exécution

## Symfony Scheduler

Avec `symfony/scheduler`, le bundle déclare le calendrier `phil_transitions` : un message `RunDueTransitions` à chaque
`frequency`, traité par `Scheduler::runDue($batch)`. Un *worker* le consomme :

```bash
bin/console messenger:consume scheduler_phil_transitions
```

### L'état de la planification

Le bundle ajoute en tête `stateful: true` et `process_only_last_missed_run: true` à
`scheduler.schedules.phil_transitions`. La planification garde sa dernière exécution dans le pool `cache.scheduler`,
bâti sur `cache.app`, pour qu'un *worker* qui redémarre reprenne où le précédent s'est arrêté, et, quand le service
`lock.factory` existe, elle tourne sous le verrou `scheduler_phil_transitions`, dans un seul *worker* à la fois. Après
un arrêt, les tops manqués entre-temps n'en font qu'un : un top applique les transitions dues jusqu'à sa limite, et le
top suivant continue.

Les options de l'application passent par-dessus celles-ci, par exemple :

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        phil_transitions:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, sans `lock_factory`, retire l'état et le verrou. `cache.app` garde ses éléments sur le système de
fichiers par défaut, et `lock.factory` prend le magasin que l'application donne au composant Lock, comme `LOCK_DSN` dans
la recette de Symfony : quand les *workers* de la planification tournent sur plusieurs hôtes, donnez-leur un pool et un
magasin de verrous partagés, comme Redis ou une base de données, sinon chaque hôte garde son propre état et son propre
verrou. Un verrou empêche seulement deux *workers* d'envoyer la même exécution : un message que Messenger livre de
nouveau après un échec atteint quand même le *handler* une deuxième fois.

## Cron

Sans *worker*, lancez la commande ; elle affiche les appliquées, les échouées et les périmées, et échoue quand une
transition a échoué ou a été trouvée périmée :

```bash
* * * * * bin/console phil:scheduled-transitions:run --limit=100
```

## Les exécutions qui se chevauchent

Une exécution réserve chaque transition avant de l'appliquer : un seul `UPDATE` fixe `claimed_until`, `claim_for`
secondes après la réservation (dix minutes par défaut), seulement si la transition est en attente, qu'aucune autre
exécution ne la retient, et que son moment est encore celui que l'exécution a lu et qu'il est venu : une transition
reportée après que l'exécution l'a choisie attend son nouveau moment, jamais appliquée avant. Une exécution *cron* qui
dure au-delà de la minute suivante, *cron* et un *worker* configurés tous les deux, ou deux *workers* qui consomment le
calendrier n'appliquent donc jamais deux fois la même transition : la seconde exécution saute ce que la première
retient. Donnez à `claim_for` une durée plus longue que celle de tout gestionnaire ; une exécution qui meurt en retenant
une transition laisse une autre la reprendre une fois la réservation échue. Une tentative échouée libère sa réservation
aussitôt et est retentée à l'exécution suivante.

## Le coût d'une exécution

Chaque résultat est écrit par un seul `UPDATE`, qui libère aussi la réservation, et la transition est ensuite détachée
du gestionnaire d'entités : aucun *flush* ultérieur de l'exécution, y compris ceux des gestionnaires, ne la compare ni ne
l'écrit de nouveau. Une exécution de cent transitions coûte une réservation, le gestionnaire et un `UPDATE` par
transition, quel que soit leur nombre.

## Quand un gestionnaire brise le gestionnaire d'entités

Un gestionnaire dont le propre *flush* échoue, par exemple sur une contrainte violée, ferme le gestionnaire d'entités de
Doctrine. La tentative échouée est tout de même comptée, écrite par le même simple `UPDATE` sur la connexion, si bien
que `max_attempts` l'abandonne à temps ; l'exécution s'arrête alors, et les transitions qu'elle n'a pas atteintes
attendent, sans réservation, l'exécution suivante, qui a un nouveau gestionnaire d'entités : l'exécution *cron*
suivante, ou le message suivant du *worker* une fois le conteneur réinitialisé.
