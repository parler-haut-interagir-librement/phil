<!-- phil-dev source-sha256=804deb48f32f88b61e8bc827b846d30d471e89a69e3e7aaf1fd8436799248d8b -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/share-links` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `ShareLink` : un lien nommé vers une ressource, ou vers sa branche avec `includesDescendants`, qui ne garde que le
  hachage à clé de son jeton ; une expiration, le hachage d'un mot de passe, un seuil d'alerte et une révocation ; la
  révocation l'emporte sur l'expiration.
- `ShareLinks` : `create()` donne le jeton une seule fois, fait expirer le lien après 30 jours sauf date donnée ou
  `neverExpires`, et refuse là où le partage est désactivé ; `open()` vérifie le jeton, la révocation, l'expiration,
  le mot de passe, la politique et la portée, dans cet ordre, et compte la visite ; `revoke()` garde la première
  révocation ; `linksFor()` et `visits()` pour la page qui gère les liens.
- `TokenHasher` : 32 octets aléatoires en base64url, un jeton bien formé reconnu avant toute recherche, et un
  HMAC-SHA256 lié à l'ouverture d'un lien.
- Les visites comptées au total et par visiteurs distincts de chaque jour UTC, d'après une empreinte sous un sel
  quotidien ; aucune adresse gardée. Le propriétaire averti une fois passé le seuil d'alerte.
- `SharedResource`, `IssuedLink`, `Opening`, `Refusal`, `ShareLinkStatus`, `Visitor`, `VisitCount` et
  `ResponseHeaders` (`noindex`, `no-referrer`, `no-store`).
- `Contract\ShareLinkStore`, `Contract\VisitStore`, `Contract\DailySalts`, `Contract\Hierarchy`,
  `Contract\SharingPolicy`, `Contract\ThresholdListener` ; `InMemoryShareLinkStore`, `InMemoryVisitStore`,
  `InMemoryDailySalts`, `NoHierarchy` et `SharingAllowed`.
- `ShareLinksException`, `InvalidShareLink` et `SharingRefused`.
- La cible de fuzz `share-links-tokens`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
