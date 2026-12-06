<!-- phil-dev source-sha256=7bc25518207b8e07c8d8e1dc58e6d725d01a0d287a1933e64a487b0144275fb6 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/ranking` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-11-29

### Ajouté

- `Ranker` : la clé d'une entrée dans un tri, à partir de ses signaux publics et de l'instant donné comme maintenant ;
  une liste triée par clé, puis par la publication la plus récente, puis par identifiant comparé octet par octet,
  `maxEntries` au plus par appel ; les termes nommés d'une clé ; l'instant après lequel une clé décroissante stockée n'a
  plus besoin d'être rafraîchie.
- `Sort` : Hot, Active, Scaled, Controversial, Top, Best, New et New Comments, avec leurs formules publiées, et si
  chacun décroît avec le temps.
- `Period` : heure, jour, semaine, mois de trente jours, année de 365 jours ou tout, et la plus ancienne publication
  qu'elle garde.
- `Entry` : identifiant, votes pour et contre, publication, dernière activité et taille de la communauté, bornés.
- `RankingPolicy` : demi-vie, fenêtre de remontée, horizon, confiance du tri Best et taille d'un appel, vérifiés.
- `Ranked` et `Explanation`.
- Les exceptions `RankingException` et `InvalidInput`.
- Le banc d'essai du tri de cent mille entrées et du rafraîchissement de dix mille clés.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
