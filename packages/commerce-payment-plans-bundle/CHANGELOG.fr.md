<!-- phil-dev source-sha256=939e604c7caaccca62f774773ea74650f667a936653629a40cd6c7cadc0f24ad -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-payment-plans-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.

## 0.2.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne ; une commande refusée parce que son numéro ne diffère d'un
autre que par la casse ou les accents peut ouvrir son plan. Voir [Mise à niveau depuis
0.1](doc/fr/installation.md#mise-à-niveau-depuis-01). Sur PostgreSQL, il n'y a rien à exécuter.

### Sécurité

- La documentation prélève les versements par `OffSessionCharges` de `phil/commerce-bundle` : la tâche qu'elle montrait
  pouvait débiter la carte deux fois après une panne. Remplacez la vôtre.
- Sur MySQL et MariaDB, la commande `a-1` ouvre son plan après `A-1`, et n'est plus cherchée à sa place : les tables ne
  fixaient aucune collation, si bien qu'elles ignoraient la casse et les accents. `PaymentPlanTables::configure()` prend
  la plateforme, que l'écouteur de schéma lui donne, et les numéros de commande prennent la collation `utf8mb4_bin`.
- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.
- Sur MySQL et MariaDB, un plan n'est jamais lu ni changé sous un numéro de commande qui ne diffère que par des espaces
  finales, que `utf8mb4_bin` ignore.

### Modifié

- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

## 0.1.0-alpha - 2026-12-26

### Ajouté

- `PlanTerms` et `ConfiguredTerms` : les conditions de `phil_commerce_payment_plans.plans` — 2 à 24 versements, un
  intervalle de jours, de semaines, de mois ou d'années, un total de commande minimal taxes et livraison comprises, une
  date butoir qui plafonne le nombre, un délai de correction de 0 à 60 jours —, lues une fois pour que des conditions
  mal configurées arrêtent le conteneur.
- `Instalment` et l'échéancier : le total partagé également, les cents restants aux premiers versements, le même total
  donnant toujours le même échéancier ; un mois compté à partir du 31 tombe le dernier jour d'un mois plus court sans
  dériver.
- `PaymentPlan` et `PlanStatus` : l'échéancier et le délai de correction copiés à l'ouverture du plan, si bien qu'un
  changement des conditions ne touche que les commandes suivantes ; versements payés à mesure que les paiements les
  couvrent, paiement d'avance, remboursements, fin ; refus, défaut après le délai de correction, annulation.
- `PaymentPlans` : les conditions offertes pour une commande, l'échéancier en aperçu, le plan ouvert sur une vente
  différée de `phil/commerce-bundle` dont le dépôt est le premier versement, biens mis de côté et expédiés seulement une
  fois la vente soldée ; les plans dus et leur montant, les refus, la caducité des plans passé leur délai de correction
  et l'annulation, chacune libérant les biens.
- Les événements `PaymentPlanOpened`, `InstalmentPaid`, `InstalmentDeclined`, `PaymentPlanCompleted`,
  `PaymentPlanDefaulted` et `PaymentPlanCancelled`.
- `DbalPaymentPlans`, `PaymentPlanTables` et `SchemaListener` : les tables `phil_commerce_payment_plan` et
  `phil_commerce_payment_plan_instalment` par DBAL, ajoutées au schéma que génère l'ORM. `InMemoryPaymentPlans` pour le
  stockage `memory`.
- `PaymentPlanRefused`, chaque refus avec sa raison, et `PaymentPlanChanged` : un plan porte une version, et une copie lue
  avant une autre écriture ne l'écrase jamais.
- Une écriture demande une transaction, pour qu'un plan et sa vente différée soient gardés ensemble ou pas du tout.
- `open()` reçoit les montants acceptés par l'acheteur et refuse un échéancier qui a changé depuis ; le plan n'est pas
  offert pour un total trop petit pour mettre un cent dans chaque versement.
- `PaymentPlans` réalise le port `FrozenOrders` de `phil/commerce-bundle` 0.7.0, désormais exigé : de l'ouverture d'un
  plan jusqu'à sa fin, son défaut ou son annulation, le noyau refuse tout changement de sa commande.
- `amountToCharge()` retranche les paiements en cours, et `lapse()` attend leur résultat.
- Un versement qu'un remboursement ou une contestation perdue rend de nouveau dû a un délai de correction entier à partir
  de là.
- La cible de fuzzing `schedule`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`, sans
  `roave/security-advisories`, Composer bloquant lui-même les versions vulnérables.
- La recette Flex `recipe/0.1` : le bundle inscrit et sa configuration écrite.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
- Exige `phil/ddd-bundle` 0.5 et `phil/ddd` 0.1, le vocabulaire commun des bundles qui ont une couche Domain :
  `PaymentPlanRefused` implémente `Phil\Ddd\Exception\DomainError`, et les événements implémentent
  `Phil\Ddd\Event\DomainEvent`.
