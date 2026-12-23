<!-- phil-dev source-sha256=d857b772b5025be87c6c23b85317e23f4b418402f948df1967726cab0a8ddd7e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/milestones-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.1-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-08

### Ajouté

- `PhilMilestonesBundle` et sa configuration `phil_milestones.goals` : des objectifs qui comptent un montant, des
  personnes, des jours depuis un début dans un fuseau horaire ou une valeur saisie, avec 1 à 200 paliers chacun (seuil,
  automatique ou par l'administration, publié ou caché, récompense gardée ou jusqu'à la fermeture, libellé) ; jusqu'à
  1 000 objectifs, vérifiés à la construction du conteneur.
- `Milestones` : `progress()`, `add()`, `set()`, `refresh()`, `refreshAll()`, `unlock()`, `revoke()` et `close()`,
  chaque changement sous le verrou de l'objectif ; un compteur de 0 à 10^15 qui ne rebloque rien quand il baisse ; les
  objectifs qui comptent des jours lus à l'horloge.
- Les événements `MilestoneUnlocked` (de `phil/milestones`), `MilestoneRevoked` et `GoalClosed`, envoyés une fois le
  changement enregistré, avec des identifiants et des dates seulement.
- `DoctrineGoalStateRepository` : une rangée par objectif dans `phil_milestones_goal`, écrite par la connexion DBAL sous
  le verrou de la rangée, la première insertion sûre face à celle d'une autre requête ; `GoalRecord` décrit la table
  aux outils de schéma.
- Les événements de l'application comptés vers les objectifs par configuration (`count`), d'un pas fixe ou par
  `CountsTowardGoalsInterface`.
- Le message Messenger `CountTowardGoal` et son gestionnaire, enregistré quand Messenger est installé.
- Les commandes `phil:milestones:show`, `phil:milestones:set`, `phil:milestones:unlock` (avec `--revoke`),
  `phil:milestones:close` et `phil:milestones:advance`.
- Les fonctions Twig `milestones_goal()`, `milestones_progress()` et `milestones_bar()`, et le gabarit de barre de
  progression accessible `@PhilMilestones/progress.html.twig`.
- `GoalCatalogInterface` et `GoalStateRepositoryInterface`, pour lire les objectifs ou garder leurs compteurs ailleurs.
- Le banc `MilestonesBundleBench` : un compte sous le verrou et une lecture de la progression, sur un objectif de 200
  paliers.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, avec son jumeau français à côté.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
