<!-- phil-dev source-sha256=8dea8d37cb8d8bb683bd0cbba8721cebdc3b103f71c18ad218e9270d195503d7 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/expenses-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.

## 0.2.0-alpha - 2026-12-29

**À la mise à niveau** : exécutez la migration que le prochain `doctrine:migrations:diff` écrit **avant** que le nouveau
code réponde. Elle ajoute deux colonnes à `phil_expense_claim`, amène les clés à `utf8mb4_bin` sur MySQL et MariaDB, et
garde chaque ligne. Voir [Mise à niveau depuis 0.1](doc/fr/installation.md#mise-à-niveau-depuis-01).

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- `doctrine/dbal` passe des dépendances de développement aux dépendances : l'écouteur des clés lit ses plateformes.
  L'ORM l'installe déjà.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

### Sécurité

- **Migration.** Une ligne ajoutée, ou un reçu détaché, pendant la soumission de la note n'échappe plus à la politique :
  une note de 50 $ pouvait être soumise à 5 050 $ avec une seule approbation, sans reçu et sans rien dans son journal.
  `ExpenseClaim` a une version, que ses lignes et ses reçus font avancer : le second `flush` lève
  l'`OptimisticLockException` de Doctrine. Voir [Deux requêtes à la fois](doc/fr/expenses.md#deux-requêtes-à-la-fois).
- Sur MySQL et MariaDB, l'export des données d'`ann` ne contient plus les demandes d'`Ann` : ces colonnes ne fixaient
  aucune collation, si bien qu'elles ignoraient la casse et les accents. `BinaryKeysListener` leur donne `utf8mb4_bin`.
- Les demandes d'une personne ne sont jamais lues sous un identifiant qui ne diffère que par des espaces finales, que
  `utf8mb4_bin` ignore.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- La politique configurée sous `phil_expenses` : son texte, montré à chaque demandeur et gardé par son SHA-256 sur
  chaque note soumise, la devise, des catégories avec un libellé, un compte du plan comptable, des taxes récupérables
  et une limite par ligne, le seuil d'un reçu, le seuil d'une seconde approbation, et le taux de kilométrage au
  kilomètre ou au mille ; une politique erronée échoue à la construction du conteneur.
- Des notes de remboursement ou de facture, écrites en brouillon par leur demandeur : des lignes dépensées, dont les
  taxes récupérables sont retirées avec phil/tax, ou parcourues, au taux publié arrondi au cent supérieur à partir du
  demi-cent ; des positions jamais réutilisées ; des reçus et des factures en renvoi par leur clé dans le stockage de
  l'application, avec un nom et un type vérifiés.
- La politique vérifiée à la soumission : aucune ligne, une catégorie qui n'est plus dans la politique, un reçu
  manquant, une ligne au-dessus de la limite de sa catégorie, une facture manquante ; chaque manquement donné d'un coup.
- Les révisions : approbation par une autre personne que le demandeur, deux approbations par deux personnes
  différentes au-dessus du seuil, refus et renvoi au brouillon avec un motif, retrait par le demandeur, paiement par
  une autre personne que le demandeur avec sa référence.
- La répétition aux 1 à 12 mois, comptée à partir de son premier jour pour que le 31 reste la fin de chaque mois ; la
  commande quotidienne `phil:expenses:repeat` rédige la note suivante, datée de l'occurrence, sans reçus.
- Le registre public d'une période : titre, total et part de chaque catégorie des notes approuvées, sans personnes ni
  reçus.
- Le journal de chaque étape avec qui l'a faite ; les événements `ExpenseSubmitted`, `ApprovalRecorded`,
  `ExpenseApproved` avec les montants hors taxes par compte et les taxes à récupérer, `ExpenseRejected`,
  `ExpenseReturned`, `ExpenseWithdrawn`, `ExpensePaid` et `RepeatDrafted`.
- Le stockage sur l'ORM Doctrine, mappé sur les modèles du Domain ; les notes de frais dans une demande d'accès de
  phil/privacy-bundle.
- Les cibles de fuzz `expense-distance` et `expense-receipt-name`.
- Le squelette du paquet, sa documentation dans `doc/`, et `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`,
  chacun avec son jumeau français à côté.
