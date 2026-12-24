<!-- phil-dev source-sha256=546999d837ab40ae0a69ced8b4f1eb17b597c1b3837f3465af8ff97e2b40d8d9 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/bulk-actions` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- `BulkResumer` envoie de nouveau les exécutions qui ne sont pas terminées et n'ont rien enregistré depuis un certain
  temps ; appelez-le d'une tâche planifiée (voir
  [Exécution avec Messenger](doc/fr/messenger.md#les-exécutions-sans-message)).
- `BulkRun` a une `revision` et un `activeAt`, le moment de son dernier enregistrement. Une exécution conservée par une
  version antérieure est toujours lue, à la révision 0.

### Modifié

- `RunStore::save()` est une écriture conditionnelle : elle n'enregistre l'exécution qu'à partir de la révision lue, et
  lance sinon la nouvelle exception `RunChanged`. `RunStore` a aussi une nouvelle méthode, `idle()`. Une application
  qui a son propre magasin change l'une et ajoute l'autre, avec une colonne pour la révision, à 0 pour les lignes
  existantes (voir [Points d'extension](doc/fr/extension-points.md#les-magasins)).
- `BulkRetrier::retry()` prend le moment de la nouvelle tentative comme dernier argument facultatif, et lance
  `RunChanged` quand une autre tentative sur la même exécution est arrivée avant.

### Sécurité

- L'aperçu ne lit plus le libellé et les valeurs d'un élément que la personne ne peut pas modifier : l'élément est nommé
  par son identifiant, sans `ValueChange`. Ils étaient donnés à la page, marqués comme refusés.
- Deux *workers* qui exécutent la même exécution en même temps n'appliquent plus deux fois le même lot : le second est
  annulé.
- Une exécution dont le message s'est perdu, parce que le bus était en panne ou qu'un *worker* est mort, n'attend plus
  indéfiniment, une fois `BulkResumer` planifié.
- Une confirmation refusée par les règles d'accès, les limites ou la vérification de la modification n'use plus le
  jeton.
- Refuse `phil/audit-bundle` avant la 0.4.2-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-12-22

### Modifié

- Exige `phil/ddd` 0.1, le vocabulaire commun des bibliothèques et des bundles qui modélisent un domaine.
  `InvalidInput`, `NothingToRetry`, `AccessDenied`, `RunNotFound`, `ItemRefused` et `VersionConflict` implémentent
  `Phil\Ddd\Exception\DomainError` : une application les attrape avec les autres erreurs du domaine d'un seul `catch`.
  `SelectionUnavailable` et `UnknownAction`, un jeton qui n'ouvre rien et une action non déclarée, restent tels quels.

### Corrigé

- Une sélection dure le temps prévu autour d'un changement d'heure, quand l'horloge est dans un fuseau qui en a un :
  l'écart était d'une heure.

## 0.1.2-alpha - 2026-12-08

### Modifié

- `Run\RunId::generate()` donne un UUID v7 de `symfony/uid`, désormais requis, sous la forme RFC 9562 en minuscules
  (36 caractères, ordonnés par moment de création) au lieu de 32 chiffres hexadécimaux aléatoires ; un `RunStore`
  garde 36 caractères. `RunId::fromString()` lit toujours les 32 chiffres d'une exécution confirmée avant.

## 0.1.1-alpha - 2026-12-01

### Modifié

- `ExecuteBulkRunHandler` prend une horloge PSR-20 comme troisième argument, que passe l'autowiring, et date chaque
  tranche avec elle, ou avec l'horloge globale de `symfony/clock`, `Clock::get()`, en son absence, que
  `ClockSensitiveTrait::mockTime()` fige dans un test. Exige `psr/clock` 1 et `symfony/clock` 8.2.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `Selection`, `SelectionKind` et `FilterCriteria` : une liste bornée d'identifiants avec la version qu'avait chaque
  élément sur la page, ou chaque élément d'un filtre que déclare le dépôt, moins les éléments décochés, relue à
  l'exécution.
- `SelectionToken` et `PendingSelection` : une sélection classée sur le serveur sous l'empreinte SHA-256 d'un jeton de
  32 octets aléatoires, pour une seule personne, une seule fois, jusqu'à son échéance ; chaque échec est la même
  `SelectionUnavailable`.
- `ChangeSet` : les champs que règle une modification en lot, lus d'une case par champ, pour distinguer un champ vidé
  d'un champ laissé tel quel.
- `Target`, `Targets` et `Limits` : les cibles déclarées par la configuration, dont la classe n'est jamais lue d'une
  requête, et les bornes des identifiants, des éléments, des tranches, des échantillons et des durées de vie.
- `BulkSelector`, `BulkPreviewer` et `BulkConfirmer` : la sélection, un aperçu avec le compte, un échantillon des
  anciennes et des nouvelles valeurs, les éléments que refuse le *voter* et l'avertissement destructif, puis une
  confirmation qui consomme le jeton de façon atomique et interroge de nouveau les règles d'accès ;
  `BulkConfirmer::start()` pour un appelant qui a montré sa propre confirmation.
- `BulkExecutor`, `ExecuteBulkRun` et `ExecuteBulkRunHandler` : des tranches sur un bus dont les messages ne portent que
  l'identifiant de l'exécution, le droit vérifié de nouveau, la classe, le *voter* et la version de chaque élément
  vérifiés, une transaction par tranche avec l'exécution enregistrée à l'intérieur, et chaque élément appliqué dans une
  transaction qui lui est propre quand la tranche échoue.
- `BulkRun`, `RunId`, `RunStatus`, `ItemOutcome`, `ItemResult` et `Report` : le résultat et la raison de chaque élément
  — réussi, refusé par le droit, en conflit, refusé, échoué, manquant — stockés entre les tranches sous forme de
  tableaux prêts pour JSON, et une exécution arrêtée quand la personne perd le droit ou que l'action quitte la
  configuration.
- `ItemContext` : la clé d'idempotence de l'élément, la même à chaque tentative, pour les effets inscrits dans une
  outbox.
- `BulkRetrier` : les éléments échoués d'une exécution terminée exécutés de nouveau, et les conflits sur demande, par la
  personne qui réessaie.
- `ExternalSelection` : des sélections tirées des lignes d'un tableau de données, avec leurs versions, et de l'action
  en lot d'une administration, dont la classe est comparée à celle de la cible.
- Les ports `BulkAction`, `ItemRepository`, `Authorizer`, `SelectionStore`, `RunStore`, `Transactions`,
  `RunDispatcher` et `AuditTrail`, et les magasins en mémoire `InMemorySelectionStore` et `InMemoryRunStore`.
- La documentation dans `doc/` : l'installation, la configuration, la sélection, l'aperçu et la confirmation,
  l'exécution avec Messenger, la sécurité, les ponts, les points d'extension, les tests et la référence.
- Les tests unitaires, un test fonctionnel du parcours entier sur 1 200 éléments, et un banc d'essai de l'exécuteur.
- Le squelette du paquet, `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
