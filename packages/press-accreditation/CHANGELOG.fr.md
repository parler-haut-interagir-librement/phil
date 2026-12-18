<!-- phil-dev source-sha256=95bb27f1835e69067d8ca034d116ba4cf3f9c55059a7448dde65ada365fa1c66 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/press-accreditation` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

### Modifié

- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

## 0.1.0-alpha - 2026-12-15

### Ajouté

- `PressDesk` : la politique, les demandes, les badges et les retombées d'un événement, toujours valides — une demande
  par personne, chaque badge tenu une fois et remis, chaque lien de retombée une fois — ; au plus 2 000 demandes et
  2 000 retombées.
- `AccreditationRequest` et `Step` : une personne nommée par l'identifiant opaque de l'application et par le nom de son
  badge, son média, son rôle et ses supports, des liens vers ses travaux publiés lus par phil/url ; une piste d'audit
  dont chaque étape suit la précédente, nomme son réviseur quand c'est une décision et son motif quand elle refuse ou
  retire.
- Les décisions : approbation avec le numéro de badge suivant, jamais donné deux fois ; refus et retrait avec une
  `Reason` d'une liste fermée ; annulation par la personne, définitive. Les liens sont retirés à la décision.
- Le recours : une fois, même après le dernier jour pour demander, avec les liens de nouveau, décidé par un autre
  réviseur ; un retrait contesté puis approuvé rend le badge.
- `AccreditationPolicy` : les rôles accrédités, les liens demandés (de 0 à 5, un par défaut), le dernier jour pour
  demander et les places de chaque rôle ; des liens vers des travaux publics, jamais une pièce d'identité (Loi 25).
- `Role`, `Medium`, `Status` et `Reason`, écrits par leurs valeurs.
- La file de révision, celle qui attend depuis le plus longtemps d'abord ; les badges et la liste de l'entrée
  (`View\Badge`) : numéro, nom, média, rôle, rien de plus ; `hasAccess()` pour la trousse de presse ; les comptes par
  statut.
- `Coverage` : ce qu'un média accrédité a publié, sous le média, jamais la personne.
- La purge après l'événement (`isDueForPurge()`, 30 jours par défaut, et `purged()`, qui garde les retombées), l'export
  (`request()`) et l'effacement (`withoutRequest()`, sans danger à relancer).
- `PressDeskJson` : la forme rangée d'un bureau, stricte, chaque erreur avec sa place ; au plus 32 Mio, refusée avant
  d'être lue.
- `PressAccreditationException`, `InvalidAccreditation`, qui nomme la place, `RefusedTransition` et
  `UnknownApplicant`.
- La cible de fuzzing `press-desk-json`.

- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
