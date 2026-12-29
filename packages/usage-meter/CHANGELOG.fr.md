<!-- phil-dev source-sha256=4fa01b500a5c40eaae2ce184a3cd94fce631f0cec7759792315aa707d7f484b5 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/usage-meter` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne ; elle s'arrête si deux sujets ou deux clés ne diffèrent que
par des espaces finales. Les sujets qui partageaient un compteur sont séparés à partir de là. Voir [Mise à niveau depuis
0.1](doc/fr/storage.md#mise-à-niveau-depuis-01). Sur PostgreSQL, il n'y a rien à exécuter.

### Sécurité

- Sur MySQL et MariaDB, ce qu'`ann` utilise n'est plus compté pour `Ann` : les tables ne fixaient aucune collation, si
  bien qu'elles ignoraient la casse et les accents, que deux comptes partageaient un compteur et un quota, et qu'une
  utilisation sous une clé d'idempotence que l'autre avait employée n'était pas comptée. Les sujets, les compteurs et
  les clés prennent la collation `utf8mb4_bin`.
- Un sujet ou une clé qui ne diffère d'un autre que par des espaces finales, que `utf8mb4_bin` ignore, n'est jamais
  compté, lu ni remboursé pour lui : `consume()` et `record()` lèvent `InvalidUsage` pour le second des deux sur MySQL
  et MariaDB.
- Les compteurs et les clés d'idempotence d'un sujet peuvent être effacés : seul `purge()` les retirait, par date, et ils
  gardaient l'identifiant d'une personne dont les données avaient été effacées. `UsageMeter::forget()` efface tout ce
  qui est compté pour un sujet, pour un compte fermé ; `UsageMeter::forgetEnded()` efface ce qui ne compte plus et garde
  le reste jusqu'à la fin de sa fenêtre, pour qu'un compte encore ouvert ne retrouve jamais son quota par un
  effacement. **Rupture** : `UsageStore` a une méthode de plus, `forget()`, que votre propre stockage implémente.
- Refuse `phil/commerce-subscription-bundle` avant la 0.6 : sur MySQL et MariaDB, l'abonnement de `Ann` était trouvé
  pour `ann`. Exécutez sa migration sur MySQL et MariaDB.

## 0.1.1-alpha - 2026-12-26

### Modifié

- Les dépendances de développement acceptent `phil/commerce-subscription-bundle` 0.3, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Les dépendances de développement demandent la dernière mineure de chaque dépendance (`doctrine/orm` 3.8,
  `doctrine/dbal` 4.6).
- Les dépendances de développement prennent `phil/money` 0.2, la version mineure publiée le 2026-12-15, et aucune plus
  ancienne.
- Les dépendances de développement prennent `phil/commerce-subscription-bundle` 0.4, la version mineure qui sort avec
  lui, et aucune plus ancienne.

### Sécurité

- Refuse `phil/commerce-subscription-bundle` avant la 0.5.0-alpha quand il est installé : les versions antérieures
  passaient un cadeau de plusieurs périodes à un palier supérieur pour le prix d'une seule.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `Limit` : un nombre entier à partir de zéro ou aucune limite, `allows()`, `remaining()`, `orHigher()`, et `parse()`
  de `unlimited` ou de chiffres décimaux.
- `Meter`, un nom, une politique de période et une limite par défaut ; `Meters`, les compteurs d'une application par
  nom.
- `PeriodPolicy` et `Window` : l'étendue de temps que couvre un quota à un moment, et le compteur qui reçoit ce qui est
  compté alors.
- `CalendarPeriod` et `CalendarUnit` : des jours, des semaines ISO, des mois et des années à partir de minuit local
  dans un fuseau horaire.
- `BillingCycle` : des périodes de 1 à 120 mois comptées à partir d'une ancre, celle du sujet quand il en a une, une
  ancre du 29 au 31 tombant le dernier jour des mois plus courts.
- `RollingWindow` : les dernières secondes, en tel nombre, dans 1 à 1440 compartiments alignés sur l'époque Unix.
- `UsageStore`, `Counter` et `Increment` : des incréments atomiques sous un plafond, des clés d'idempotence par sujet et
  par compteur, des remboursements de ce qu'une clé a compté, bornés par elle et idempotents, des totaux sur une plage
  de compteurs, et la purge des compteurs qu'aucune fenêtre ne compte plus.
- `LimitProvider`, `LimitChain` et `AnchorProvider`, les ports de l'application pour les limites et les ancres.
- `UsageMeter` : `consume()` avant une action, refusé par `QuotaExceeded` quand il dépasserait le quota, `record()`
  après, jamais refusé, les deux idempotents par clé ; `refund()` de ce qu'une clé a compté quand son action a échoué ;
  `usage()`, `allows()`, `limit()` et `purge()` ; `Usage`, avec
  `remaining()`, `allows()`, `isExceeded()` et si une réponse a été rejouée.
- `InMemoryUsageStore`, les compteurs d'un seul processus.
- `Dbal\DbalUsageStore` : les compteurs et les clés dans deux tables d'une connexion Doctrine DBAL sur PostgreSQL,
  MySQL, MariaDB ou SQLite, un incrément dans une transaction autour d'un `UPDATE` conditionnel, un remboursement dans
  une transaction autour de la ligne de la clé lue `FOR UPDATE`, les tables ajoutées à un schéma par
  `configureSchema()` ; `Dbal\UsageSchemaListener` les ajoute au schéma que génère l'ORM.
- `Subscription\FeatureLimits` : des limites écrites `usage:<meter>:<limit>` dans les fonctionnalités, la plus généreuse
  l'emportant, lues de `phil/commerce-subscription-bundle` par `fromSubscriptions()`.
- `UsageMeterException`, implémentée par `InvalidUsage`, `UnknownMeter` et `QuotaExceeded`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
