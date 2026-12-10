<!-- phil-dev source-sha256=645adf933020b66053f7289fbdf0f1a3eb79ee48184dcb0d30b5cda77bf12e70 -->
# Renouvellement et rappels

## Renouvellement

Une politique dotée de `renew_after_days` redemande son acceptation une fois ce nombre de jours écoulé depuis la
dernière acceptation, par le membre, de la version exigée ou d'une version plus récente. La porte envoie alors le
membre vers la page d'acceptation comme pour une nouvelle version ; la nouvelle acceptation s'ajoute aux précédentes.

## Les avis d'une nouvelle version

Quand `notifications` est activé, `phil/notifications-bundle` transmet les avis. Le bundle déclare les deux types, avec
les canaux `site` et `email`, et fournit leur titre et leur corps dans le domaine `phil_notifications`, en anglais et
en français. `published_type` et `reminder_type` les renomment ; sous un autre nom, l'application écrit les clés de ce
type. L'application modifie un type comme n'importe quel autre :

```yaml
phil_notifications:
    types:
        phil_terms.reminder: { channels: [email] }
```

La publication d'une version importante envoie `phil_terms.published` à l'audience `phil_terms:<policy>`.
`OutstandingAudience` la traduit en membres qui n'ont pas encore accepté la dernière version importante, au moment où
l'avis est livré plutôt qu'au moment où il est envoyé. Chaque avis porte sur le sujet `phil_terms_policy:<policy>` et
porte le numéro de version comme donnée `version` : des identifiants seulement, que les gabarits de l'application
transforment en mots et en lien.

## Rappels

Quand `reminders` est activé, l'horaire `phil_terms` répartit `SendTermsReminders` à la fréquence
`reminders.frequency`, exécuté par `messenger:consume scheduler_phil_terms`. Pour chaque politique requise, le
*handler* rappelle aux membres qui ne seront pas en règle dans `reminders.days_ahead` jours — ils n'auront pas accepté
la version exigée à ce moment, une version entrée en vigueur d'ici là, ou leur acceptation expirera d'ici là — la
version alors en vigueur, 500 membres à la fois.

Les rappels et les avis passent par un `TermsNotifier` : celui de `notifications`, ou le service que nomme `notifier`,
qui peut les envoyer de toute autre façon.

### L'état de la planification

Le bundle ajoute en tête `stateful: true` et `process_only_last_missed_run: true` à `scheduler.schedules.phil_terms`. La
planification garde sa dernière exécution dans le pool `cache.scheduler`, bâti sur `cache.app`, pour qu'un *worker* qui
redémarre reprenne où le précédent s'est arrêté, et, quand le service `lock.factory` existe, elle tourne sous le verrou
`scheduler_phil_terms`, dans un seul *worker* à la fois. Après un arrêt, les rappels manqués entre-temps partent une
fois plutôt qu'une fois par exécution manquée : chaque exécution rappelle les membres qui ne sont pas en règle le jour
où elle tourne, et une deuxième les rappellerait encore.

Les options de l'application passent par-dessus celles-ci, par exemple :

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        phil_terms:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, sans `lock_factory`, retire l'état et le verrou. `cache.app` garde ses éléments sur le système de
fichiers par défaut, et `lock.factory` prend le magasin que l'application donne au composant Lock, comme `LOCK_DSN` dans
la recette de Symfony : quand les *workers* de la planification tournent sur plusieurs hôtes, donnez-leur un pool et un
magasin de verrous partagés, comme Redis ou une base de données, sinon chaque hôte garde son propre état et son propre
verrou. Un verrou empêche seulement deux *workers* d'envoyer la même exécution : un message que Messenger livre de
nouveau après un échec atteint quand même le *handler* une deuxième fois.

### Un rappel par jour

Le *handler* note chaque rappel dans `phil_terms_reminder` — politique, version, membre et jour, dans le `timezone` de
la configuration — avant de l'envoyer, et la clé primaire refuse une deuxième note : un membre reçoit le rappel d'une version une fois par jour,
que l'exécution arrive deux fois de deux *workers* sans verrou partagé, d'une nouvelle livraison de Messenger, ou d'une
planification plus fréquente qu'un jour. Un lot que le notificateur n'arrive pas à envoyer est libéré, pour que la
nouvelle tentative l'envoie. Chaque exécution supprime les notes des jours précédents, qu'aucune exécution ne peut
répéter.

Une exécution commencée avant minuit de ce fuseau et livrée de nouveau après compte comme une exécution du jour
suivant : un site en `America/Toronto` rappelle ses membres une fois dans chacun de ses propres jours, et non de 20 h
ou 19 h au lendemain.

## Qui est un membre

Les avis, les rappels et `phil:terms:outstanding` lisent les membres dans la `MemberSource` que nomme la configuration.
Sans elle, les membres sont ceux qui ont accepté une version de n'importe quelle politique : un membre qui n'a jamais
rien accepté n'en fait pas partie. Une application qui doit joindre chaque membre nomme donc sa propre source.
