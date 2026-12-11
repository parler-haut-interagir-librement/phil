<!-- phil-dev source-sha256=02884d94ee723b76618ed7963b63d1de9881d3c8c51fd8e8f959d5d76cb04d8d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/poll` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.2-alpha.

### Ajouté

- `AntiPlurality`, nommée `anti_plurality`, sur les bulletins classés : l'option que le moins de bulletins mettent en
  dernier vient en premier, les ex æquo partageant leur place. Un classement complet, ou qui laisse de côté une seule
  option, donne une dernière place ; un classement plus court n'en donne aucune. `CountingMethods::defaults()` la
  contient.

## 0.1.1-alpha - 2026-11-15

### Ajouté

- `BallotKind::Scale` : une note sur une plage bornée de nombres entiers, les notes étant les options, de la plus basse
  vers le haut.
- `PollRules::scale()`, de 2 à 100 notes, `PollRules::netPromoter()`, les notes de 0 à 10, et `PollRules::mark()`, le
  nombre que représente une option d'une échelle ; `PollRules::of()` vérifie que les options d'une échelle sont ses
  notes dans l'ordre.
- `ScaleCount`, nommé `scale`, la méthode par défaut d'une échelle : la distribution des notes, et `Rating`, les
  bulletins qui ont donné une note, la somme de leurs notes et `mean()`.
- `NetPromoterScore`, nommé `nps`, sur une échelle de 0 à 10 : `NetPromoter`, les promoteurs, les passifs et les
  détracteurs, `respondents()` et `score()`, de -100 à 100.
- `Result::$rating` et `Result::$netPromoter`, `null` pour les autres méthodes.

### Modifié

- `CountingMethods::defaults()` contient les six méthodes de la bibliothèque, et `CountingMethods::defaultFor()` nomme
  `scale` pour une échelle ; `ChoiceCount` ne compte que les bulletins à choix unique et multiple.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `BallotKind` : les bulletins à choix unique, à choix multiple et classés.
- `PollRules` : la sorte, de 2 à 100 options identifiées par 1 à 64 lettres ASCII, chiffres, `_` ou `-`, le minimum et
  le maximum de choix et l'abstention ; `single()`, `multiple()`, `ranked()`, `of()`, `has()`, et `ballot()`, qui
  vérifie les valeurs d'un formulaire ou d'une requête.
- `Ballot` : les choix d'un votant dans l'ordre de préférence, une abstention quand il est vide.
- `CountingMethod`, le port d'une façon de compter ; `ChoiceCount` (pluralité et approbation), `InstantRunoff` (les
  tours, les bulletins épuisés, les égalités départagées par les tours précédents, puis par l'ordre déclaré, une
  égalité de toutes les options gardée), `Borda` et `Schulze` (les votes gagnants, les places comptant les options qui
  battent une option).
- `Result`, `Standing`, `Round` et `Tally` : les bulletins et les abstentions comptés, les classements avec places
  partagées, `winners()`, `standingOf()` et les tours d'un vote préférentiel.
- `CountingMethods` : les méthodes d'une application par nom, chacune déclarée une fois ; `defaults()`, `defaultFor()`,
  `get()`, `has()`, `namesFor()` et `count()`.
- `PollException`, implémentée par `InvalidPoll`, `InvalidBallot` et `UnknownCountingMethod`.
- Le banc d'essai des quatre dépouillements sur dix mille bulletins et de la vérification d'un bulletin.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
