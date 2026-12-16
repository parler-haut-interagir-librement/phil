<!-- phil-dev source-sha256=643d898c6bcd97907be153181781a07106bc7ec0dc8a02b2253fef4e9e0d6fc6 -->
<!-- phil-dev source-sha256=0 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/age-gate` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `AgeBracket` : une tranche d'âge en années entières de 0 à 150, la borne haute ouverte pour la dernière tranche,
  écrite et relue comme une clé telle que `14-17` ou `18+`, et si elle a tout entière atteint un âge.
- `AgeBrackets` : des tranches contiguës coupées aux seuils du site, `quebec()` à 14 et 18 ans, et la tranche d'une
  réponse.
- `AgeGate` et `AgeDecision` : l'âge minimal d'un contenu, qui doit être un seuil, et sa décision — permis, refusé,
  un signal requis, ou indéterminé.
- `AgeSignal` : une tranche, son `AssuranceMethod` et son moment en UTC à la seconde, sans date de naissance, écrit
  pour un stockage et relu de celui-ci strictement.
- `AssuranceMethod` : déclaration, inférence, estimation et vérification, d'après ISO/IEC 27566-1, ordonnées.
- `AgeDeclarations` : la première réponse tient pour la visite ; seul un signal d'une méthode plus forte la remplace.
- Le port `AgeSignalStore` et `InMemoryAgeSignalStore`.
- `AgeGateException`, `InvalidAgeBracket` et `InvalidAgeSignal`.
- La cible de fuzz `age-gate-signals`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
