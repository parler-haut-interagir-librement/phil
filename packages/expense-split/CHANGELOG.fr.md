<!-- phil-dev source-sha256=14aca29e4a7c470d86e245538f4163f696365990a91f5cc971eecaf8cb962e6a -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/expense-split` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.1-alpha - 2026-12-16

### Modifié

- Exige `phil/money` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `Group` : des membres, des dépenses et des remboursements dans une seule devise, toujours valide — chaque dépense
  payée et partagée par des membres et coûtant au groupe dans sa devise, chaque remboursement entre membres, chaque
  identifiant une fois — ; au plus 200 membres, 10 000 dépenses et 10 000 remboursements. Un membre ne part qu'avant
  que quelque chose le concerne.
- `Split` et `SplitMethod` : une dépense partagée à parts égales, par parts, par pourcentages au centième ou par
  montants exacts, toujours à l'unité, les unités restantes allant aux parts les plus arrondies vers le bas ; `Share`.
- `Expense` : payée par un membre un jour donné, au-dessus de zéro et au plus dix milliards d'unités ; son coût pour le
  groupe, ses parts, son justificatif montré seulement aux membres qu'elle concerne.
- `ExchangeRate` : une dépense dans une autre devise garde son montant payé et le taux de son jour, converti en
  arrondissant la moitié loin de zéro.
- `Dispute` : un membre que la dépense concerne la conteste ; tant que le litige n'est pas réglé, elle ne compte dans
  aucun solde.
- `Statement` : ce qu'un membre a payé, doit, a remboursé, a reçu et a en litige, et son solde ; les soldes d'un groupe
  s'additionnent à zéro.
- `Settlement`, `SettlementPlan` et `Transfer` : des remboursements notés, jamais effectués par la bibliothèque ; le
  plan glouton qui ramène chaque solde à zéro en n − 1 remboursements au plus.
- `SecretLink` : un groupe ouvert par un lien de 256 bits aléatoires, sans compte, seul son SHA-256 gardé et comparé
  en temps constant.
- `GroupJson` : la forme rangée d'un groupe, stricte, chaque erreur avec sa place ; 8 Mio au plus, refusée avant
  d'être lue.
- `ExpenseSplitException`, `InvalidGroup`, qui nomme la place, et `UnknownEntry`.
- La cible de fuzz `expense-split-json`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
