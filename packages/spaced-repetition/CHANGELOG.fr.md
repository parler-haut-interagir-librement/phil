<!-- phil-dev source-sha256=1b34f79017ef6b6ce833161a2848ec508c27b98b7efa5299b6b0542ed26f6071 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/spaced-repetition` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-11-29

### Ajouté

- `Scheduler` : une révision appliquée à l'instant fourni, avec son journal ; l'aperçu des quatre réponses ; la
  probabilité de rappel ; une carte oubliée et remise à nouvelle ; les journaux d'une carte rejoués sous les paramètres
  courants, au plus 100 000 par appel.
- Les étapes d'apprentissage et de réapprentissage, des intervalles en jours entiers d'un jour jusqu'au maximum,
  dispersés à partir de trois jours par une source sans état, les révisions du même jour, et une horloge décalée comptée
  comme aucun temps écoulé.
- `Fsrs` : les formules FSRS-6 à partir de leur description publiée — rappel, intervalle, stabilité et difficulté
  initiales et suivantes, stabilité après un rappel, un oubli et une révision du même jour —, bornées.
- `Parameters` : les poids par défaut publiés de FSRS-6, les bornes de chaque poids, la lecture des vecteurs FSRS-5 à
  dix-neuf poids, une rétention visée de 0,7 à 0,99, l'intervalle maximal, les étapes, les interrupteurs de la
  dispersion et du même jour, vérifiés.
- `Card`, `CardState`, `Rating`, `Memory`, `ReviewOutcome` et `ReviewLog`, avec leurs invariants.
- `ReviewQueue` : les cartes en apprentissage échues d'abord, puis les révisions échues dont l'oubli est le plus
  probable, puis les cartes nouvelles, dans leurs limites et au plus 100 000 cartes par appel.
- `JsonCodec` : les cartes et les journaux en JSON versionné qui nomme son algorithme, chaque champ vérifié, dans une
  limite de taille.
- `Fuzz\FuzzSourceInterface` et `Fuzz\HashedFuzz`.
- Les exceptions `SpacedRepetitionExceptionInterface`, `InvalidInput` et `InvalidEncoding`.
- La cible de fuzzing du codec, et le banc d'essai des révisions, de la file et du décodage.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
