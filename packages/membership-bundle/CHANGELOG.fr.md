<!-- phil-dev source-sha256=d520879472372c718f91a97018621ed44c6b6c21ccbece711dfff9c0af8a493b -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/membership-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

### Modifié

- Accepte `phil/commerce-subscription-bundle` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.4.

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
