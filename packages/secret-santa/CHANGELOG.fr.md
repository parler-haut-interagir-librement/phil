<!-- phil-dev source-sha256=5a71e629b61e518b5202168ea29fceb5945445f7b99296b8f470b551d835a007 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/secret-santa` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-11-29

### Ajouté

- `Drawer` : un tirage de 2 à 1 000 participants en une seule boucle, en une seule boucle quand on en trouve une, ou en
  tout tirage complet ; des brassages uniformes vérifiés d'abord contre les règles, puis un appariement qui trouve un
  tirage dès qu'il en existe un et joint ses boucles dans les limites d'un budget ; participants triés d'abord, source
  sécurisée du système par défaut.
- `Constraints` : paires interdites dans un sens ou dans les deux, groupes écartés dans une seule règle, cadeaux
  antérieurs non répétés, au plus 100 000 règles.
- `Draw` et `Pair` : un cadeau par participant, jamais à soi-même, avec receveurs, donneurs, paires, boucles et paires
  mutuelles.
- `DrawSeed` : un germe de 32 octets, son engagement SHA-256 vérifié en temps constant, et le moteur d'un tirage que
  n'importe qui refait.
- `Repairer` et `Repair` : un retrait ou une arrivée tardive rapiécés en changeant un à trois cadeaux, avec les
  donneurs à prévenir.
- `JsonCodec` : les tirages et les règles en JSON versionné, chaque champ vérifié, dans une limite de taille.
- Les exceptions `SecretSantaException`, `InvalidInput`, `NoValidDraw` et `InvalidEncoding`.
- La cible de fuzzing du codec, et le banc d'essai des tirages, d'une réparation et du décodage.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
