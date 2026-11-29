<!-- phil-dev source-sha256=9031fb317471e188b69f1b55c4685176c373d03e82dfbf469ed417033644bc56 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/milestones` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-11-29

### Ajouté

- `Milestone` : un identifiant, un seuil de 1 ou plus, la façon dont il se débloque, si le public le voit avant, et si
  sa récompense survit au but ; si une valeur l'atteint, et à quelle distance une valeur en est.
- `CounterKind`, `Unlock`, `Visibility` et `RewardTerm` : ce qu'un but compte, automatique ou par l'administration,
  publié ou caché, gardé ou jusqu'à la fermeture.
- `Counter::dayOf()` : le jour d'un but depuis son début, en jours civils du fuseau horaire du début.
- `Goal` : un compteur et jusqu'à 200 jalons ordonnés par seuil ; `advance()` débloque les jalons automatiques atteints,
  `unlock()` débloque n'importe quel jalon sur décision d'un administrateur, et `progress()` dit où en est le but.
- `Advance` et `MilestoneUnlocked` : les déblocages à conserver et un événement par jalon débloqué, avec des
  identifiants seulement.
- `Progress` : les jalons atteints, débloqués, en attente d'approbation et visibles, le prochain jalon, ce qu'il manque
  encore au compteur et la distance parcourue, les récompenses qui tiennent, et si le but est complet.
- `Unlocks` : l'instant où chaque jalon s'est débloqué et l'instant où le but s'est fermé, premiers instants gardés,
  retirés à la main seulement, conservés comme un court texte JSON relu dans une limite de taille et refusé s'il est
  endommagé.
- `ProductionThreshold` et `ProductionStatus` : un article fabriqué seulement si assez de commandes arrivent avant une
  échéance, ouvert, confirmé ou annulé, avec les commandes qui manquent encore.
- Les exceptions `InvalidMilestone` et `InvalidUnlock`, sous `MilestonesExceptionInterface`.
- La cible de fuzz des déblocages conservés, et le banc d'essai d'un but de 200 jalons avancé et montré.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
