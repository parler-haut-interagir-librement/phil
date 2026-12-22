<!-- phil-dev source-sha256=36aa5b16ca820d40a1783f41168d01148f56af0518ba9fb0c995aa8bfbf12f57 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/scheduled-transitions-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

### Ajouté

- Les lots de transitions (les pages d'un lancement), appliqués ensemble dans une seule transaction, à leur moment ou
  à la main, ou pas du tout : `Scheduler::scheduleBatch()`, `pendingInBatch()`, `applyBatch()` et `cancelBatch()`,
  avec `BatchEntry`. Une transition qui échoue défait le lot, dont les transitions sont ensuite retentées ensemble. La
  table `phil_scheduled_transition` gagne une colonne `batch` facultative (64), indexée : les migrations de
  l'application l'ajoutent.
- `TransitionStatus::Stale` et `StaleTransition` : un gestionnaire la lance pour une transition qui ne s'applique plus,
  aussitôt classée périmée et plus jamais tentée. `RunReport` compte les transitions périmées, et la commande les
  affiche.

### Modifié

- `WorkflowTransitionHandler` interroge `Workflow::can()` avant d'appliquer : une transition que le workflow refuse (la
  page déjà publiée à la main) est périmée au lieu d'être une tentative échouée retentée jusqu'à `max_attempts`.
- `phil:scheduled-transitions:run` échoue aussi quand une transition a été trouvée périmée.
- `ScheduledTransitionRepository` gagne `pendingInBatch()` et `atomically()` : un stockage propre à l'application les
  implémente.

### Corrigé

- La réservation d'une transition dure le temps prévu autour d'un changement d'heure, quand l'horloge est dans un fuseau
  qui en a un : l'écart était d'une heure.

## 0.2.3-alpha - 2026-12-18

### Sécurité

- Refuse `symfony/workflow` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/workflow` `CVE-2026-151742`.

## 0.2.2-alpha - 2026-12-16

### Sécurité

- Une transition reportée à plus tard après qu'une exécution l'a choisie attend désormais son nouveau moment : la
  réservation ne vérifiait que l'état et la réservation de la ligne, si bien qu'une publication reportée pendant une
  exécution pouvait être appliquée — la page publiée — avant sa nouvelle date. `ScheduledTransitionRepository::claim()`
  vérifie aussi, dans son seul `UPDATE`, que le moment est encore celui que l'exécution a lu et qu'il est venu.

## 0.2.1-alpha - 2026-12-01

### Modifié

- Exige la dernière mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6), et de chaque dépendance
  de développement (`doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).
- La planification `phil_transitions` a un état par défaut : le bundle ajoute en tête `stateful: true` et
  `process_only_last_missed_run: true` à `scheduler.schedules.phil_transitions` de Symfony 8.2, pour qu'un *worker* qui
  redémarre reprenne où le précédent s'est arrêté, envoie une seule fois une exécution manquée, et tourne sous le verrou
  `scheduler_phil_transitions` de `lock.factory` quand ce service existe. Le `scheduler.schedules.phil_transitions` de
  l'application passe par-dessus ces options ; la doc dit comment partager le pool et le verrou entre hôtes.

## 0.2.0-alpha - 2026-11-18

Les clés des transitions planifiées se comparent octet par octet sur MySQL et MariaDB. Voyez [Mise à niveau depuis
0.1](doc/fr/installation.md#mise-à-niveau-depuis-01).

### Ajouté

- `Infrastructure\Doctrine\BinaryKeysListener`, sur l'événement `loadClassMetadata` de l'ORM, et ses `FIELDS` : les
  champs des entités du bundle qui se comparent octet par octet sur MySQL et MariaDB.

### Modifié

- Sur MySQL et MariaDB, `id`, `resource_kind`, `resource_id` et `transition` de `phil_scheduled_transition` prennent le
  jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` dans le schéma que génère l'ORM, par
  `Infrastructure\Doctrine\BinaryKeysListener`. PostgreSQL et SQLite gardent leur valeur par défaut, qui compare déjà
  les octets.
- `doctrine/dbal` est exigé, déjà exigé par `doctrine/orm` : `BinaryKeysListener` lit la plateforme de la connexion.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et de MariaDB, les transitions planifiées pour la
  ressource `Doc-A` étaient listées et annulées pour `doc-a`.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- L'entité `ScheduledTransition`, avec la colonne `claimed_until` ; l'enum `TransitionStatus` ; les exceptions
  `SchedulerException`, `InvalidSchedule` et `NoHandler` ; le port `ScheduledTransitionRepository`, qui réclame une
  transition due en une seule instruction et consigne un résultat même une fois le gestionnaire d'entités fermé. Les
  ressources sont des `ResourceReference` de `phil/resource`, une dépendance, dont une référence malformée lance
  `InvalidResource`.
- `Scheduler`, qui prend une `ClockInterface` obligatoire, réclame chaque transition avant de l'appliquer pour que des
  exécutions qui se chevauchent n'en appliquent jamais une deux fois, et arrête une exécution dont le handler a fermé le
  gestionnaire d'entités une fois la tentative enregistrée ; `TransitionHandler` et `RunReport`.
- `DoctrineScheduledTransitionRepository`, qui consigne un résultat par un seul `UPDATE` et détache la transition, pour
  qu'une exécution coûte une instruction par transition plutôt qu'un *flush* sur tout le lot.
- `PhilScheduledTransitionsBundle`, alias d'extension `phil_scheduled_transitions`, clés `frequency`, `batch`,
  `max_attempts` et `claim_for` ; il branche le service `clock` du conteneur.
- `WorkflowTransitionHandler`, `SubjectResolver` et `Subject`.
- `TransitionsSchedule`, `RunDueTransitions` et son handler.
- `RunTransitionsCommand`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
