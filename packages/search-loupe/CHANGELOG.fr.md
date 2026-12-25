<!-- phil-dev source-sha256=89a63ff6d66896868da76f161e2045f6e3c0de95ebdeaeb74e3cfe6423b8cb3a -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/search-loupe` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.2-alpha.

### Modifié

- Accepte `phil/search-bundle` 0.6, dont la rupture ne touche que son composant Twig.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.2.1-alpha - 2026-12-22

### Sécurité

- Exige `phil/search-bundle` 0.5.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.0-alpha - 2026-12-11

### Ajouté

- Un journal PSR-3, le quatrième argument de `LoupeIndex`, apprend qu'un ancien répertoire de fichiers de Loupe n'a pu
  être supprimé après une reconstruction ou un changement de champs : un avertissement avec le chemin du répertoire et
  l'index. `psr/log` est désormais requis. Sans journal, le répertoire reste en place sans être signalé.

- `LoupeIndex::LOCK_TTL` et le cinquième argument de `LoupeIndex`, les secondes que vit au plus un verrou dans un
  stockage dont les verrous expirent, une heure par défaut, pour qu'un processus qui meurt en le tenant ne bloque pas
  l'index pour de bon.

### Modifié

- Un verrou est pris pour `LoupeIndex::LOCK_TTL` secondes, ou la durée donnée, au lieu d'aucune : avec un stockage dont
  les verrous expirent, comme Redis, la durée propre au stockage, 300 secondes pour Redis, n'écourte plus la copie
  d'un gros index dans un nouveau répertoire. Le fichier flock par défaut n'en tient pas compte.

- L'alias de la branche `main` est `0.2.x-dev`, la version mineure qu'ouvrent ces changements, pour que les paquets
  qui exigent la 0.2 s'installent à côté de la branche principale.

- Exige `phil/search-bundle` 0.4, dont `InvalidSearch::because()` porte désormais l'`IOException` d'un fichier de
  champs qui ne peut être écrit et l'exception d'un verrou qui ne peut être pris.

## 0.1.4-alpha - 2026-12-08

### Modifié

- Écrit `phil_search.json` et efface les répertoires de fichiers de Loupe par `symfony/filesystem`, désormais requis.
  Un fichier de champs qui ne peut être écrit est une `InvalidSearch` qui porte l'`IOException` de Symfony ; un ancien
  répertoire qui ne peut être effacé reste en place, jamais relu, plutôt que de défaire une reconstruction déjà passée
  à son nouveau répertoire.
- Prend le verrou de chaque index par `symfony/lock`, désormais requis, nommé `LoupeIndex::LOCK_PREFIX` suivi du
  SHA-256 du répertoire de l'index : un fichier flock dans ce répertoire, `sf.phil_search_loupe-` suivi d'un hachage,
  au lieu de `phil_search.lock`, qui peut être supprimé une fois qu'aucun processus de la version précédente n'écrit
  plus. Une `LockFactory` donnée en troisième argument de `LoupeIndex` prend sa place, son magasin partagé par les
  processus qui écrivent dans le répertoire ; un magasin sans verrous partagés prend le verrou exclusif pour les
  écritures aussi. Un verrou qui ne peut être pris est une `InvalidSearch` qui porte l'exception de Symfony.

### Sécurité

- Un répertoire de fichiers de Loupe qui est un lien symbolique est effacé seul, sans les fichiers vers lesquels il
  pointe.

## 0.1.3-alpha - 2026-12-01

### Sécurité

- Exige la dernière mineure de `phil/search-bundle` (0.3) : la 0.2.0-alpha, sans les correctifs de sécurité de la
  0.3.0-alpha, n'est plus acceptée. Le port `SearchIndex` qu'il implémente est le même qu'en 0.2.

## 0.1.2-alpha - 2026-11-24

### Modifié

- Exige la dernière mineure de chaque dépendance (`phil/search-bundle` 0.2).

## 0.1.1-alpha - 2026-11-20

Il s'installe avec `phil/search-bundle` 0.2 aussi bien qu'avec 0.1. Une version corrective et non mineure : le port
`SearchIndex` qu'il implémente est le même dans les deux.

### Modifié

- `phil/search-bundle` 0.2 est accepté à côté de 0.1.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `LoupeIndex` : le `SearchIndex` de `phil/search-bundle` sur Loupe, un dossier par index ou la mémoire, ses champs
  appris à mesure que les documents arrivent et gardés dans `phil_search.json` avec le dossier des fichiers de Loupe ;
  les champs cherchés dans l'ordre de leur arrivée, selon lequel Loupe classe ; le fichier gardé en mémoire, relu quand
  il a changé, et élargi sous un verrou ; une reconstruction dans un nouveau dossier, adopté une fois complet ; sur
  disque, un nouveau champ copie les documents dans un nouveau dossier sous le verrou, puisque la migration propre des
  fichiers de Loupe échoue au-delà d'une centaine de documents ; les écritures sous le verrou partagé, jamais dans un
  dossier en cours de copie ; les noms d'index vérifiés ; la liste de valeurs d'une requête cherchée avec `IN` ; les
  facettes tirées de la distribution des facettes de Loupe, chaque facette dont le filtre est réglé comptée par une
  recherche de plus sans lui.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
