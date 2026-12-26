<!-- phil-dev source-sha256=6c71a0622de86da487e985dd6320e4c843429267944661e58e24422c123d7841 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/stockroom-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.2-alpha.

**À la mise à niveau** : rien à exécuter sur MySQL ou PostgreSQL, où les index sont déjà là sous les mêmes noms. Si une
migration qui les retirait a été exécutée sur MySQL, supprimez les doublons écrits depuis, puis le prochain diff les
rajoute. Sur SQLite, le prochain diff écrit une migration qui reconstruit les tables des articles et des mouvements avec
leurs lignes ; d'ici là, les anciennes contraintes refusent toujours les doublons.

### Corrigé

- `doctrine:migrations:diff` n'écrit plus de migration qui retire les index uniques qui empêchent deux articles de porter
  le même code et un mouvement d'être écrit deux fois, `phil_stockroom_item_code` et `phil_stockroom_movement_id` :
  chaque diff après le premier le faisait, et cette migration les enlevait sur MySQL et échouait sur PostgreSQL. Les
  tables les déclarent maintenant comme des index uniques, ce que Doctrine relit.

## 0.1.1-alpha - 2026-12-08

### Sécurité

- Exige `phil/stockroom` 0.1.2-alpha, qui ne copie plus un identifiant refusé dans ses messages ; les versions
  antérieures ne sont plus acceptées.

### Modifié

- Exige la dernière mineure de chaque dépendance (`doctrine/dbal` 4.6), and of each development requirement
  (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4).

## 0.1.0-alpha - 2026-11-14

### Ajouté

- `PhilStockroomBundle` et sa configuration `phil_stockroom` : le stockage, `dbal` ou `memory`, la connexion, le préfixe
  des tables, vérifiés à la construction du conteneur, et l'horloge.
- `StockroomTables` : les six tables sous un même préfixe, les identifiants comparés octet par octet (`ascii_bin` sur
  MySQL et MariaDB, `C` sur PostgreSQL), et `configureSchema()`.
- `DbalContainers`, `DbalItems`, `DbalBalances`, `DbalJournal` et `DbalLoadLists` : les cinq ports de `phil/stockroom`
  sur une connexion Doctrine DBAL, tenus au contrat des adaptateurs en mémoire de la bibliothèque ; le journal écrit une
  fois et ordonné par une position auto-incrémentée, les moments à la microseconde en UTC ; chaque rangée lue vérifiée
  de nouveau par la bibliothèque.
- `StockroomTransactions` : les appels de la réserve en une transaction, les rangées de leurs articles verrouillées dans
  l'ordre, qui rejoignent une transaction de l'appelant sur la même connexion ; le paramètre `phil_stockroom.connection`
  pour les paquets qui la partagent.
- `StockroomSchemaListener`, qui ajoute les tables au schéma que génère l'ORM, et `phil:stockroom:schema`, qui montre ou
  crée les tables manquantes.
- `Stockroom`, `Deployments`, `LoadListReader` et `StockReader` comme services sur les stockages configurés.
- Des tests sur SQLite, MySQL 8.4 et PostgreSQL 17, une application de test, et la recette Flex dans `recipe/0.1`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
