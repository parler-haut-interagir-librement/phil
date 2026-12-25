<!-- phil-dev source-sha256=867f8260bcea35c333482d35d516c34891d9c41e1f55877fe16a5c45d059a142 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/tasks-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- Quand `phil/privacy-bundle` 0.6.4 ou plus récent est installé, `TasksPrivacy` se joint aux demandes d'une personne :
  l'export des tableaux qu'elle a créés et des tâches qu'elle a créées ou qui lui sont confiées, sans les autres
  assignés, et leur effacement.

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- Les tableaux kanban d'une équipe, créés et changés par ceux qui gèrent l'équipe et vus par ceux qui en font partie,
  selon `TeamPolicyInterface` ; `OpenTeamPolicy` par défaut. Un tableau a de 1 à 20 colonnes dans l'ordre, aux noms
  uniques quelle que soit leur casse, toujours une qui n'est pas faite ; 100 tableaux par équipe par défaut, archivés
  compris.
- Des limites de travail en cours de 1 à 999 tâches par colonne ouverte : une tâche qui entrerait dans une colonne à
  sa limite est refusée avec `LimitReached` ; une colonne faite n'a pas de limite ; une colonne n'est retirée qu'une
  fois vide.
- Des tâches avec un titre, une description de 10 000 caractères, une échéance et une place dans leur colonne ; créées
  au bas d'une colonne, déplacées à une place dans toute colonne du tableau, les autres renumérotées ; 1 000 tâches par
  tableau par défaut.
- Des colonnes faites : une tâche qui y entre est terminée, une tâche terminée va dans la première colonne faite du
  tableau, et une tâche qui quitte les colonnes faites pour une ouverte est rouverte.
- Des responsables, membres de l'équipe, 20 par tâche : chacun finit sa part, avec un événement à lui, et une tâche
  partagée entre plusieurs est terminée une fois que chacun a fini.
- Des répétitions selon une règle RFC 5545 lue par phil/recurrence, comptée depuis la première échéance à l'heure
  locale du tableau : la prochaine occurrence est créée au bas de la première colonne ouverte une fois la tâche faite,
  les occurrences manquées pendant le retard sautées, et la tâche faite cesse de se répéter.
- Des liens vers toute cible de l'application, 20 par tâche, avec le titre qu'avait la cible ; `target_types` pour
  borner les types ; une cible retirée ou renommée garde ses liens, qui le disent.
- Une liste de vérification de 50 sous-tâches par tâche, chacune cochée avec son moment.
- Les vues des mêmes tâches : le tableau et ses colonnes, le calendrier des échéances, les tâches d'un membre à
  travers les tableaux, les tâches d'une cible ; chaque liste bornée à 200 lignes.
- Chaque changement d'un tableau ou d'une tâche sous condition de la révision lue : `ConcurrentChange` quand un autre
  est passé avant. Les changements des tâches d'un tableau s'exécutent dans une transaction qui écrit d'abord le
  tableau.
- Des événements PSR-14 qui ne portent que des identifiants : `BoardCreated`, `TaskCreated`, `TaskMoved`,
  `TaskAssigned`, `TaskUnassigned`, `AssigneeFinished`, `TaskCompleted`, `TaskReopened`, `TaskRecurred`,
  `TaskRemoved`.
- L'export de ce que le bundle garde d'un membre pour une demande d'accès, et son effacement : retiré de chaque tâche,
  plus le créateur d'aucun tableau ni d'aucune tâche.
- `DbalTaskRepository` sur quatre tables ajoutées au schéma que génère l'ORM, clés comparées octet par octet sur
  MySQL, instants dans des colonnes `datetime_utc_immutable` ; `InMemoryTaskRepository`, vidé entre les requêtes ; un
  même contrat de tests pour les deux.
- La configuration `phil_tasks`, la documentation dans `doc/`, un exemple de logistique d'événement et un banc
  d'essai.
- La recette Flex dans `recipe/0.1` : le bundle inscrit et `config/packages/phil_tasks.yaml`, sa politique d'équipe en
  commentaire.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
