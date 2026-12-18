<!-- phil-dev source-sha256=9356efa0e1820f3fc5f340ff71d9053c14cc199772416b4a30254b9d6fd528e2 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/publishing` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.2-alpha.

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.1-alpha - 2026-12-01

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme l'ouvre un navigateur, pour que `..` et ses encodages ne passent
  plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `PagePublished` et `PageRetired` : une page qui passe en ligne ou hors ligne, avec son adresse canonique (une
  `Phil\Url\Url`), sa langue comme étiquette BCP 47, un drapeau « indexable » et l'identifiant que lui donne le paquet
  qui la possède ; immuables, vérifiés à la construction.
- `Contract\PageEvent`, les quatre champs en lecture seule que portent les deux événements.
- `Exception\InvalidPageEvent` : une langue qui n'est pas une étiquette BCP 47 de 35 caractères au plus, ou un
  identifiant de propriétaire vide, plus long que 255 octets, ou qui contient un caractère de contrôle ou des espaces
  autour.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
