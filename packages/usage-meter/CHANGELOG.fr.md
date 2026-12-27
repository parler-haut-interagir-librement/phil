<!-- phil-dev source-sha256=5389116d271476c2ecdb2b93b00fe19c21c3c075b4e03eec80ef039713635338 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/usage-meter` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.2-alpha.

### Sécurité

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
