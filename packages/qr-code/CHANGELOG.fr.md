<!-- phil-dev source-sha256=ac471ad775a540364008faeaa515feb4a6a68c9f0ae3a84ae19befe936c62938 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/qr-code` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/), et les versions suivent le
[versionnage sémantique](https://semver.org/).

## Non publié

La prochaine version est la 0.1.4-alpha.

### Modifié

- La documentation dit qu'un logo SVG est gardé tel quel, sans être purifié : voir [Logos](doc/fr/logos.md#un-logo-svg).

## 0.1.3-alpha - 2026-12-16

### Sécurité

- Exige `phil/email-address` 0.1.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.2-alpha - 2026-12-08

### Sécurité

- Les adresses de `Content\Email`, ses destinataires, copies et copies cachées, sont vérifiées par
  `phil/email-address` au lieu du `FILTER_VALIDATE_EMAIL` de PHP, comme dans les autres paquets PHIL : une adresse dont
  le domaine est dans une autre écriture, `andre@exemple.québec`, est acceptée et encodée en pourcentage dans l'adresse
  `mailto:` ; une partie entre guillemets avant le @, une adresse IP en guise de domaine et une espace autour de
  l'adresse sont refusées. Exige `phil/email-address` 0.1.

## 0.1.1-alpha - 2026-11-17

Documentation seulement.

### Modifié

- La description de `composer.json`, affichée sur Packagist, dit ce que fait le paquet.
- Le README, en anglais et en français, dit ce que fait le paquet, sans la formulation de ses premières ébauches.
- `CONTRIBUTING.md` dit ce que fait le paquet et comment y travailler, sans la formulation de ses premières ébauches.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `QrCode::encode()` : un texte ou un contenu typé comme code QR de modèle 2, dans la plus courte suite de segments
  numériques, alphanumériques, d'octets et kanji — trouvée par programmation dynamique avec les bits exacts de chaque
  choix, pour chaque plage de versions —, derrière l'en-tête ECI de l'UTF-8 quand ses octets dépassent l'ASCII
  (`eci`), avec les kanji de Shift JIS (`kanji`), dans la plus petite des 40 versions à partir d'une version minimale,
  aux niveaux L, M, Q et H, avec les codes de Reed-Solomon, l'entrelacement des blocs, les informations de format et de
  version, et le masque de la plus faible pénalité ou celui demandé.
- `Segment` — `numeric()`, `alphanumeric()`, `bytes()`, `kanji()`, `eci()` — et `QrCode::fromSegments()` pour des
  segments construits par l'appelant.
- `logoZone` : une `Zone` centrée réservée à un logo, le niveau élevé à H, et la plus petite version dont chaque bloc
  perd au plus le quart de ses mots de code de correction d'erreurs sous elle.
- `size()`, `isDark()` et `rows()` pour lire les modules ; `version`, `level`, `segments`, `mask`, `zone` et `data`.
- `SvgWriter` : un seul tracé de modules nets, une zone de silence de 0 à 16 modules, des couleurs `#rrggbb`, une
  taille facultative, `role="img"` et un `<title>` échappé, la zone laissée claire et un logo dessiné par-dessus en
  URI `data:`.
- `PngWriter` : un PNG écrit par la bibliothèque, un bit par pixel avec une palette, les rangées compressées par zlib à
  mesure qu'elles sont produites, une échelle de 1 à 32 pixels par module ; un logo PNG, JPEG ou WebP dessiné
  par-dessus la zone avec GD, en RVB 8 bits.
- `Logo` : une image PNG, JPEG, WebP ou SVG d'au plus 1 Mio, reconnue par ses premiers octets.
- Des contenus typés sous `Contract\Content`, chacun avec sa charge utile et un libellé sans secrets : `Url`, `Email`
  (mailto), `Phone` (tel), `Sms`, `Geo`, `Wifi` avec `WifiSecurity`, `MeCard`, `VCard` 3.0 et 4.0 avec
  `PostalAddress`, et `Event` (VEVENT d'iCalendar), avec les échappements, l'encodage en pourcentage et les lignes
  repliées de leurs formats.
- `DataTooLong`, `InvalidOption` et `InvalidContent`, sous l'interface `QrCodeException` ; les textes au-delà de la
  version 40 refusés avant tout calcul.
- Des tests contre les exemples de la norme, des symboles de référence relus par ZXing, un lecteur des tests écrit à
  part de l'encodeur, la segmentation contre chaque affectation de textes courts, chaque masque et chaque règle de
  pénalité ; des cibles de fuzz pour les contenus typés et l'encodeur ; des bancs d'essai de l'encodage et des
  écrivains.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`.
