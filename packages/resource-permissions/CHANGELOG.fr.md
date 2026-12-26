<!-- phil-dev source-sha256=03398e73bf8338253631f126a4a92ebed24b68b1a6a6376b0254d8ec97aa701d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/resource-permissions` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

### Ajouté

- `RelationWriter::replace()` et `Contract\TupleStore::replace()` vident des relations d'un objet, entières ou pour
  certains types de sujets, puis écrivent, quoi que l'appelant ait lu avant : de deux remplacements simultanés, seul le
  dernier reste, sur chaque base de données et même pour un objet sans tuple.

### Modifié

- **Rupture.** `Contract\TupleStore` gagne `replace()`, qu'implémente un magasin de l'application. La table ne change
  pas. Voir [Mise à niveau vers 0.3](doc/fr/storage.md#mise-à-niveau-vers-03).
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- **Rupture.** `RelationChecker` n'accorde par un tuple, et ne le suit, que si le `direct()` évalué nomme le type de son
  sujet. Un tuple écrit sous un modèle antérieur donnait encore accès après le retrait de `member:*`, de `group#member`
  ou d'un type de `parent`, alors qu'`objects()` ne montrait plus l'objet ; et dans une relation à plusieurs `direct()`,
  l'un accordait par les tuples d'un autre, si bien qu'un `exclusion()` ou un `intersection()` pouvait être contourné. Un
  tuple qui n'est plus accepté sur une relation soustraite cesse aussi de compter.
- Un objet dont la vérification dépasse le budget est écarté d'`objects()`, dont la liste est alors incomplète, au lieu
  de la faire échouer : qui partageait un document avec des centaines de groupes vidait la liste des membres à qui il
  était partagé.
- `TreePermissions::move()` remplace chaque parent, en une seule étape : deux déplacements simultanés laissaient un nœud
  sous les deux parents, et un nœud qui en avait plus de dix en gardait, si bien que `fromRelated()` donnait encore accès
  par un dossier quitté.

## 0.2.1-alpha - 2026-12-15

### Modifié

- Les dépendances de développement demandent la dernière mineure de chaque dépendance (`doctrine/orm` 3.8,
  `doctrine/dbal` 4.6).

### Sécurité

- Un tuple n'autorise plus une autre ressource dont l'identifiant diffère par des espaces finales ou, sur une table
  restée sous une collation qui confond la casse, par la casse : `utf8mb4_bin` complète par des espaces, de sorte que
  sur MySQL et MariaDB une permission sur `doc:1 ` donnait accès à `doc:1`, et qu'une partition `tenant ` lisait les
  tuples de `tenant` (audit P-5). Les identifiants prennent `utf8mb4_0900_bin` sur MySQL 8 et `utf8mb4_nopad_bin` sur
  MariaDB ; chaque lecture de `DbalTupleStore` ne garde que les lignes dont la partition et les identifiants sont ceux
  demandés, octet par octet ; et `RelationChecker` ne suit ni n'accorde jamais rien par un tuple que le magasin rend
  pour un autre objet ou une autre relation. Lancez `doctrine:migrations:diff`, ou `schemaUpdate()` : voir
  [Mise à niveau depuis 0.2](doc/fr/storage.md#mise-à-niveau-depuis-02).

## 0.2.0-alpha - 2026-11-17

Les tuples sont partitionnés, et la table change. Voir
[Mise à niveau depuis 0.1](doc/fr/partitions.md#mise-à-niveau-depuis-01).

### Ajouté

- `Contract\TupleScope`, la partition que lit et écrit l'unité de travail courante ; `SinglePartition`, chaque tuple
  dans la partition par défaut, et `FixedPartition`, chaque tuple dans une partition nommée ; `Partition`, la règle d'un
  nom — vide pour la partition par défaut, ou de 1 à 128 octets d'UTF-8 sans caractères de contrôle.
- `Exception\UnscopedTuples` : une portée sans partition alors qu'une partition est requise fait échouer l'appel avant
  toute lecture ou écriture.
- `DbalTupleStore::schemaUpdate()` : les instructions qui créent la table, mettent une table plus ancienne à cette
  version, ou rien quand elle est à jour.
- La documentation des partitions, de l'échec en mode fermé et de la mise à niveau depuis 0.1 ; des tests de deux
  locataires avec les mêmes identifiants, et de la mise à niveau, sur SQLite, MySQL 8.4 et PostgreSQL 17.

### Modifié

- `DbalTupleStore` et `InMemoryTupleStore` prennent un `TupleScope`, `SinglePartition` par défaut, et chaque appel lit,
  écrit, oublie et purge dans sa seule partition. `purgeExpired()` purge la partition de l'appel.
- La table de `DbalTupleStore` a une colonne `scope`, `VARCHAR(128)` dont la valeur par défaut est la partition par
  défaut, première dans la clé primaire et dans les index `<table>_subject` et `<table>_expires_at` ; sur MySQL et
  MariaDB, les noms des sortes et des relations prennent le jeu de caractères `ascii` et `ascii_bin`, pour que la clé
  reste en deçà de 3 072 octets.

### Sécurité

- Un tuple n'autorise plus la ressource d'un autre locataire du même nom : avec des identifiants propres à un
  locataire, les tuples de chaque locataire partageaient une table et une clé, et une vérification d'un locataire
  lisait les tuples de tous.

## 0.1.0-alpha - 2026-11-13

### Ajouté

- `Subject` : un objet, chaque objet d'une sorte (`member:*`) ou un ensemble de sujets (`group:staff#member`), relu à
  partir de son texte.
- `RelationTuple` : un sujet détient une relation sur un objet, avec une échéance facultative à la seconde ;
  `RelationName`, la règle du nom d'une relation.
- Le modèle : `Model`, `TypeDefinition` et `Rewrite` — les relations directes avec leurs types de sujets acceptés, les
  relations calculées, les relations lues sur des objets liés, l'union, l'intersection et l'exclusion —, vérifié à la
  construction.
- `RelationChecker`, derrière `Contract\RelationCheck` : `check()`, `explain()` avec la chaîne de tuples, et
  `objects()` qui énumère les objets d'une sorte pour un sujet, recueillis à rebours puis vérifiés, ordonnés et limités.
- `Budget` : la profondeur, les lectures, l'éventail et les candidats d'un parcours ; `TraversalBudgetExceeded`
  au-delà. Les cycles sont coupés, un non trouvé sous une coupure n'est jamais réutilisé, une exclusion dont le côté
  soustrait a rencontré un cycle refuse.
- `RelationWriter` : des tuples vérifiés selon le modèle, écrits ou supprimés d'un coup, au plus 1 000 par mise à
  jour ; `forget()`.
- `Tree\TreePermissions` : des entrées par nœud et par action pour un rôle ou pour tous les autres, héritées le long
  d'un arbre de tuples `parent`, le nœud le plus proche puis les rôles puis un refus l'emportant ; `move()`, `allow()`,
  `deny()`, `clear()`, `entries()`, `decide()`, et `InvalidTree` pour deux parents ou un cycle.
- `Contract\TupleStore`, `InMemoryTupleStore`, et `Dbal\DbalTupleStore` sur une table indexée par objet et par sujet,
  une collation octet par octet sur MySQL et PostgreSQL, l'échéance lue par l'horloge, `purgeExpired()`, avec
  `Dbal\TupleSchemaListener` ; testé sur MySQL 8.4 et PostgreSQL 17.
- Les exceptions `InvalidRelation`, `UnknownRelation`, `TraversalBudgetExceeded` et `InvalidTree`, sous
  `ResourcePermissionsException`.
- Une cible de fuzz du vérificateur, `relation-checker`, et un banc d'essai d'une vérification et d'une énumération.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
