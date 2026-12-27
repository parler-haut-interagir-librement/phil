<!-- phil-dev source-sha256=e672607b1409c2f78b4ccb7f6246e881302d16ca709bdbdc38d83366ec959fd7 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/watched-words` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- `Evasion::$spacedLetters`, éteint par défaut, lit les mots écrits lettre par lettre, avec des espaces ou des points
  entre les lettres : `f u c k` et `f.u.c.k` correspondent à une entrée `fuck`. `Evasion::all()` le laisse éteint aussi.
  Le codec ne l'écrit que s'il est activé, et lit les listes enregistrées sans lui.

## 0.1.2-alpha - 2026-12-22

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.1-alpha - 2026-12-01

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme l'ouvre un navigateur, pour que `..` et ses encodages ne passent
  plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-29

### Ajouté

- `Scanner` : une liste de surveillance compilée une fois, des textes d'au plus 100 000 octets par défaut balayés pour
  des mots entiers et des expressions cherchés par leurs lettres repliées, des mots à jokers essayés sur les mots qui
  contiennent leurs lettres, des expressions régulières exécutées sur le texte tel que tapé, au plus 1 000
  correspondances par défaut ; `Scanner::test()` pour une entrée en brouillon sur un exemple de texte.
- `WatchedWord` : une entrée avec son identifiant, un motif de mots d'au plus huit mots et quatre étoiles par mot ou
  une expression régulière d'au plus 500 octets, vérifiée pour compiler et ne pas correspondre à un texte vide, son
  action, son argument (un remplacement, une adresse normalisée par `phil/url`, ou une étiquette) et sa casse.
- `WatchList` : jusqu'à 10 000 entrées d'identifiants uniques, jusqu'à 10 000 mots permis qui écartent les
  correspondances à l'intérieur d'eux, et les réglages d'évasion.
- `Evasion` : le leetspeak, les lettres répétées et les lettres sosies cyrilliques ou grecques déjoués, activés par
  défaut, en plus de la casse, des formes de compatibilité, des accents et des caractères de format invisibles, toujours
  repliés.
- `Action` et `PatternKind` : les sept actions et les deux types de motif, en valeurs aptes à une colonne de base de
  données.
- `ScanResult`, `Hit`, `Outcome` et `Segment` : les correspondances dans l'ordre du texte, le résultat du texte
  (blocage, puis rétention ou balayage incomplet, puis publication), ses signalements et ses étiquettes, et sa forme
  réécrite en segments de texte brut et de lien.
- `JsonCodec` : des listes de surveillance en JSON versionné, chaque champ vérifié, dans une limite de taille.
- Les exceptions `WatchedWordsExceptionInterface`, `InvalidInput` et `InvalidEncoding`.
- La cible de fuzzing du scanner et du codec, et le banc d'essai du balayage, de la compilation et du décodage.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
