<!-- phil-dev source-sha256=7f5dd5bbab089b62819fdd1f279e1dfd5554d8e3be5c02b4b76dc771f468f4cc -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/share-links` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Sécurité

- Le mot de passe d'un lien est haché et vérifié en entier, par le `NativePasswordHasher` de `symfony/password-hasher`,
  désormais exigé. bcrypt lit 72 octets et s'arrête à un octet nul : un autre mot de passe qui ne différait qu'après le
  72e octet, ou qui ajoutait un octet nul et n'importe quoi ensuite, ouvrait le lien.
- Un mot de passe tient en 4096 octets au plus : au-delà, `create()` lance `InvalidShareLink`, et `open()` le refuse sans
  le hacher.
- Une alerte n'efface plus une révocation faite pendant que l'ouverture qui atteint le seuil était comptée : le lien était
  enregistré en entier, tel qu'il avait été lu, et s'ouvrait de nouveau. L'alerte et la révocation s'écrivent maintenant
  chacune de leur côté, cette ouverture répond `Revoked`, et deux ouvertures au seuil ne préviennent le propriétaire
  qu'une fois. **Si vous avez écrit votre propre `ShareLinkStore`, implémentez-y `Contract\MarksShareLinks`** : sans lui,
  le lien est relu juste avant d'être enregistré, ce qui réduit la course sans la fermer.

Les liens déjà créés s'ouvrent avec le même mot de passe, sauf ceux dont le mot de passe dépasse 72 octets : leur
hachage ne le distingue pas d'un autre qui commence pareil. Créez un nouveau lien à leur place, et révoquez l'ancien,
qui s'ouvre encore avec les 72 premiers octets de son mot de passe.

### Ajouté

- `Contract\MarksShareLinks`, qu'un `ShareLinkStore` peut implémenter : `markAlerted()` et `markRevoked()`, chacune une
  seule écriture conditionnelle. `InMemoryShareLinkStore` l'implémente.
- `Contract\RenewsPasswordHash`, qu'un `ShareLinkStore` peut implémenter : une ouverture avec le bon mot de passe refait
  un hachage fait avec d'autres réglages, et n'écrit que le hachage, si bien qu'une révocation faite entre-temps reste.
  `InMemoryShareLinkStore` l'implémente ; un magasin qui ne l'a pas ouvre ses liens comme avant.
- `ShareLink::withPasswordHash()`.

### Modifié

- `$passwordOptions` de `ShareLinks` ne lit que `cost`, dont la valeur par défaut passe de celle de PHP, 12, à celle de
  Symfony, 13.

## 0.1.0-alpha - 2026-12-16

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
