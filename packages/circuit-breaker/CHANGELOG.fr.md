<!-- phil-dev source-sha256=1da0cb6ed2e14c55aab672a89ce849ddf881ea9f6c6d67d2f7347dbad4f38f74 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/circuit-breaker` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- Les événements `CircuitOpened`, `CircuitHalfOpened` et `CircuitClosed`, chacun un `CircuitTransition` avec la clé du
  circuit, ses états nouveau et précédent et l'instant : `CircuitBreaker` les distribue, une fois le nouvel état gardé, par
  le répartiteur PSR-14 qu'on lui donne en dernier argument. Un changement que seul le temps cause, un circuit ouvert
  qui passe en demi-ouverture, est distribué par l'appel qui le garde ; un forçage ne distribue rien.

### Modifié

- `phil/circuit-breaker` demande `psr/event-dispatcher`.
- `CircuitBreaker::record()` lit l'horloge une fois et garde l'état une fois, où il lisait l'horloge deux fois.
- L'alias de la branche `main` est `0.2.x-dev`, la version mineure qu'ouvrent ces changements, pour que les paquets
  qui exigent la 0.2 s'installent à côté de la branche principale.

## 0.1.1-alpha - 2026-11-17

Documentation seulement.

### Modifié

- Le README, en anglais et en français, dit ce que fait le paquet, sans la formulation de ses premières ébauches.
- `CONTRIBUTING.md` dit ce que fait le paquet et comment y travailler, sans la formulation de ses premières ébauches.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `CircuitKey` : ce que garde un disjoncteur, des segments ASCII minuscules séparés par `.`, `_` ou `-`, 87 octets au
  plus.
- `CircuitPolicy` : un seuil de taux d'échec de 1 à 100 %, un minimum d'appels qui est le dénominateur, une fenêtre
  fixe, une durée d'ouverture et les succès en semi-ouverture qui ferment le circuit ; un seuil de lenteur facultatif en
  millisecondes et un taux d'appels lents, pour que les appels qui durent plus longtemps que le seuil ouvrent aussi le
  circuit ; `trips()` en arithmétique entière, `isSlow()`.
- `CallOutcome` : comment un appel s'est passé, `succeeded()` ou `failed()`, avec sa durée en millisecondes quand
  l'appelant l'a mesurée.
- `CircuitState` et `CircuitSnapshot` : la machine à états fermé/ouvert/semi-ouvert comme transitions pures d'une
  politique et d'un instant — `at()`, `record()`, `recordSuccess()`, `recordFailure()`, `permitsCalls()` —, `closed()`
  et `restore()` ; les appels lents comptés avec les appels et les échecs de la fenêtre, un appel d'essai lent ouvrant
  de nouveau le circuit.
- `CircuitStateStore`, le port des états partagés par les processus ; un état jamais stocké ou perdu est fermé.
- `CircuitOverride`, le port de l'exploitant qui force un circuit ouvert ; `CircuitOverrides`, plusieurs forçages
  demandés ensemble, aucun ne forçant rien quand la liste est vide.
- `CircuitBreaker` : `isAvailable()`, `state()`, `record()`, `recordSuccess()` et `recordFailure()` sur un stockage, un
  forçage et une horloge PSR-20, les transitions dues au temps enregistrées seulement quand elles changent quelque
  chose, rien de consigné tant que le circuit est forcé ouvert ; `CircuitBreakers`, les disjoncteurs par clé, chaque clé
  déclarée une fois.
- `CircuitBreakerException`, implémentée par `InvalidCircuit` et `UnknownCircuit`.
- Le banc d'essai de la demande et du rapport d'un disjoncteur, minutés ou non, d'une transition et d'une clé.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
