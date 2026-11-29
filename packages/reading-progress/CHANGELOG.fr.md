<!-- phil-dev source-sha256=3eb62cd4effb593abbdde1f8ec5041cf12e63d75151a0da67136b04d017c4940 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/reading-progress` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-11-29

### Ajouté

- `Block` et `Document` : un texte long en blocs dans l'ordre de lecture, identifiants vérifiés, au plus 20 000 blocs et
  4 000 000 de caractères, chaque bloc pesant ses caractères plus un.
- `Position` et `Document::positionAt()` : un bloc, un décalage en caractères et une citation du texte prise dans le
  document.
- `Document::percentAt()`, `charactersAfter()` et `minutesLeft()` : le pourcentage lu arrondi vers le bas, les
  caractères restants et les minutes restantes à la vitesse du lecteur, arrondies vers le haut.
- `Document::locate()`, `Location` et `Anchoring` : une position stockée retrouvée après des modifications, exacte,
  déplacée vers l'occurrence la plus proche de sa citation ou vers un autre bloc, bornée à son bloc, ou perdue.
- `Progress` : la dernière position, le pourcentage le plus loin et les instants d'un lecteur ; `record()` garde le
  pourcentage le plus loin, ignore la position d'un appareil en retard et achève la lecture une seule fois à un
  pourcentage d'achèvement de 1 à 100 ; `resume()` retrouve la dernière position ; stocké sous forme d'un court texte
  JSON relu dans une limite de taille et refusé s'il est abîmé.
- `ProgressUpdate`, `ReadingStarted` et `ReadingCompleted` : la progression à stocker et au plus un événement de chaque
  sorte, avec des identifiants seulement.
- Les exceptions `InvalidDocument`, `InvalidPosition` et `InvalidProgress`, sous `ReadingProgressExceptionInterface`.
- La cible de fuzzing de la progression stockée, et le banc d'essai d'un livre de 5 000 paragraphes.
- La recette CSS d'une barre de lecture sans JavaScript, dans `doc/progress-bar.md`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
