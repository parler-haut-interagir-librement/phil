<!-- phil-dev source-sha256=338f4ee160fe28a5ead47e2026308253b01e2499359307a39f3410b77d90eb01 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/membership-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.

### Corrigé

- `Memberships::recordUse()` refuse une utilisation ou un bénéficiaire nommé par plus de 255 caractères, avant de
  compter quoi que ce soit. La base refusait la ligne, ou MySQL la coupait hors de son mode strict.

## 0.2.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne. Voir [Mise à niveau depuis
0.1](doc/fr/installation.md#mise-à-niveau-depuis-01). Sur PostgreSQL, il n'y a rien à exécuter.

### Modifié

- `doctrine/dbal` passe des dépendances de développement aux dépendances : l'écouteur des clés lit ses plateformes.
  L'ORM l'installe déjà.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

### Sécurité

- Sur MySQL et MariaDB, `ann` n'est plus en règle grâce à l'adhésion d'`Ann`, que son export ne donne plus, et un
  renouvellement ou une annulation pour la commande `a-1` ne touche plus les adhésions de la commande `A-1` : ces
  colonnes ne fixaient aucune collation, si bien qu'elles ignoraient la casse et les accents. `BinaryKeysListener` leur
  donne `utf8mb4_bin`.
- Les adhésions d'un membre ou d'une source ne sont jamais trouvées sous un identifiant qui ne diffère que par des
  espaces finales, que `utf8mb4_bin` ignore : rattacher le second de deux tels membres à une adhésion lève la
  `UniqueConstraintViolationException` de Doctrine.
- Demande `phil/commerce-subscription-bundle` 0.6, et n'accepte plus les versions antérieures, où, sur MySQL et
  MariaDB, l'abonnement de `Ann` était trouvé pour `ann`. Exécutez sa migration sur MySQL et MariaDB.

### Corrigé

- `phil:membership:remind-renewals` retient qui a eu son rappel. Rien ne l'écrivait, si bien que les mêmes membres étaient
  prévenus de nouveau à chaque passage, et que ceux au-delà de `reminders.batch` ne l'étaient jamais. Quand un écouteur
  échoue, les membres prévenus avant lui sont retenus, et celui sur lequel il a échoué est prévenu au passage suivant.
- La commande dit « 1 renewal reminder dispatched. », au singulier.
- `Memberships::releaseUse()` appelé deux fois pour le même usage avant que l'application écrive le rend une seule
  fois : les usages comptés dans les `uses` du niveau descendaient d'un de trop.

## 0.1.1-alpha - 2026-12-26

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

### Sécurité

- Exige `phil/commerce-subscription-bundle` 0.5.0-alpha, sa dernière version de sécurité ; les versions antérieures, qui
  passaient un cadeau de plusieurs périodes à un palier supérieur pour le prix d'une seule, ne sont plus acceptées.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- Des niveaux configurés sous `phil_membership.levels` : une durée à l'anniversaire, fixe ou à vie, une période de
  grâce, un nombre d'usages, l'usage en parallèle, le transfert, des membres rattachés, des quotas, les produits qu'ils
  ouvrent et les offres d'abonnement qui les paient ; un niveau erroné échoue à la construction du conteneur.
- Les adhésions : accordées, renouvelées, prolongées par leur provenance, annulées ; statuts calculés à partir des
  dates (en attente, nouvelle, en règle, en grâce, échue, annulée) ; le jour de la première adhésion du membre et le
  début de sa suite sans interruption gardés d'un renouvellement et d'une provenance à l'autre.
- Plusieurs provenances par membre, côte à côte : la fin d'un abonnement n'annule que l'adhésion qu'il payait.
- Les cotisations payées par phil/commerce-subscription-bundle : chaque période payée d'une offre qu'un niveau nomme
  accorde ou prolonge l'adhésion ; la fin de l'abonnement l'annule.
- Les membres rattachés, et les organisations de phil/commerce-subscription-bundle lues en eux quand `organizations`
  est activé.
- Les usages consignés et rendus, refusés au-delà du nombre du niveau, hors du détenteur et des membres rattachés, ou
  sur le temps d'un autre usage.
- Les quotas avec le niveau et l'adhésion d'où ils viennent, et les produits qu'ouvre un niveau.
- La liste et le nombre des membres en règle à une date.
- Les cartes de membre : un code aléatoire, et l'adresse JSON qu'ouvre son code QR, route `phil_membership_card`.
- Les rappels de renouvellement, une fois par échéance, par l'événement `MembershipExpiring` et la commande
  `phil:membership:remind-renewals`.
- Les événements `MembershipGranted`, `MembershipExtended`, `MembershipCancelled` et `MembershipExpiring`.
- Le stockage sur Doctrine ORM, mappé sur les modèles du Domain ; les adhésions dans une demande d'accès de
  phil/privacy-bundle.
- La cible de fuzz `membership-card-code`.
- Le squelette du paquet, sa documentation dans `doc/`, et `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`,
  chacun avec son jumeau français à côté.

### Modifié

- Exige `phil/commerce-subscription-bundle` 0.4, la version mineure qui sort avec lui, et aucune plus ancienne.
