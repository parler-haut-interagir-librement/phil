<!-- phil-dev source-sha256=c2487786ca4801e5558670e1ce5c96de4352135ae8cf7b40b6b50c8a74f528f1 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/shifts` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.0-alpha.

### Ajouté

- `Hours\LocalTime` et `Hours\Occurrence` : une heure d'horloge dans un fuseau en instant UTC ; de l'heure répétée au
  recul de l'heure, l'occurrence la plus tôt ou la plus tard, et laquelle est un instant ; une heure de la plage sautée
  à l'avance de l'heure refusée.
- `Hours\Punch` : une période servie par un bénévole, de l'arrivée au départ, ses minutes celles écoulées ;
  `Punch::at()` rattache les heures d'une horloge au quart, après minuit au matin qui suit le début d'un quart de nuit ;
  `covered()` compte une fois les pointages qui se chevauchent.
- `Hours\HoursReport` et `Hours\ReportLine` : le relevé d'heures d'un bénévole, par jour où chaque quart a commencé
  dans le fuseau, les minutes prévues, pointées, servies et pondérées, les jours demandés, et à part les pointages sur
  aucun quart tenu.
- `Event\ShiftCompleted` et `Hours\Completions` : un quart servi jusqu'à sa fin, avec les minutes servies et pondérées,
  pour `tilttek/points`.
- `Shift::weigh()` : des minutes pondérées par le poids du quart.

## 0.3.0-alpha - 2026-12-18

### Ajouté

- `Clearance\Requirements`, `Attestation`, `BackgroundCheck`, `CheckResult` et `ExpiryNotice` : les attestations que
  chaque rôle demande, valides pour tout le quart, et une vérification des antécédents favorable pour les rôles auprès
  de mineurs, valide 1 à 120 mois, 36 par défaut ; d'une vérification, seuls sa date et son résultat ; les avis de ce
  qui expire dans 1 à 365 jours, 30 par défaut, et l'instant à partir duquel une vérification est purgée.
- `ShiftRefused::ATTESTATION_REQUIRED` et `ShiftRefused::BACKGROUND_CHECK_REQUIRED`.

## 0.2.0-alpha - 2026-12-15

### Ajouté

- `SimultaneousAllocation` : les places de 1 à 20 quarts qui se chevauchent attribuées ensemble parmi leurs intéressés,
  par le flot de coût minimal de `phil/assignment`, désormais exigé — un bénévole en obtient un au plus, le plus de
  places possible sont pourvues, les premiers intérêts de chaque bénévole d'abord, et ceux qui restent de côté tirés
  d'une graine faite des identifiants des quarts ; un bénévole déjà confirmé dans l'un d'eux n'en reçoit pas un autre.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `Shift`, `ShiftKind` et `AssignmentMode` : un quart fixe, une tâche ou une durée dans une fenêtre de 5 minutes à
  31 jours, comptant de 5 à 1 440 minutes ; de 1 à 1 000 places et une réserve de 0 à 100 ; attribué par inscription,
  par un coordonnateur ou par répartition entre les intéressés ; un rôle requis, un indicateur critique, un poids de 10
  à 1 000 pour cent et une approbation des échanges ; les instants gardés en UTC.
- `Identifier` : les règles des identifiants des quarts et des offres, des bénévoles, des rôles et des textes.
- `Roster`, `Place` et `PlaceStatus` : les bénévoles d'un quart, immuable — l'inscription dans une place ou dans la
  réserve, l'intérêt, l'affectation par un coordonnateur dans chaque mode, le retrait qui promeut le premier de la
  réserve, le transfert d'une place —, chaque bénévole une seule fois, dans les limites des places, de la réserve et de
  1 000 intéressés, fermé au début d'un quart fixe et à la fin de la fenêtre d'une tâche ou d'une durée.
- `InterestAllocator` et `FairAllocator` : les places libres réparties entre les intéressés, ceux qui détiennent le
  moins de minutes d'abord, puis les plus anciens, puis par identifiant.
- `Conflicts` : les quarts fixes que détient un bénévole et que chevauche un nouveau, avec un repos de 0 à 1 440
  minutes entre eux.
- `ServedHours` : les minutes servies et pondérées sur les quarts terminés, et les minutes que détient chaque bénévole.
- `SwapOffer` et `SwapStatus` : le tableau des échanges — une place offerte avec une note, prise aussitôt ou après
  l'approbation d'un coordonnateur, remise au tableau si elle est refusée, annulée par son bénévole, périmée une fois
  que son bénévole ne détient plus la place.
- `ShiftEvent` et ses événements — `VolunteerConfirmed`, `VolunteerReserved`, `InterestExpressed`, `VolunteerWithdrew`,
  `ReservePromoted`, `PlaceTransferred`, `SwapOffered` et `SwapTaken` —, qui ne portent que des identifiants.
- `ShiftRefused`, `InvalidShift`, `InvalidDocument` et `ShiftsException` : les refus avec une raison qu'un écran
  traduit, et les valeurs hors bornes, nommées par champ ou par chemin, jamais par valeur.
- `ShiftPlan`, `ShiftFormat`, `RosterFormat` et `SwapFormat` : le format JSON `phil-shifts/1` des quarts d'un
  événement, lu en deçà de 1 Mio, d'une profondeur de 16 et de 2 000 quarts, et les listes et les offres stockées,
  réécrites à l'identique.
- Une cible de fuzz sur le lecteur de plans, et un banc d'essai d'une liste à ses bornes.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
