<!-- phil-dev source-sha256=c9f6ac524456371d95955d1fdb7c744ea5fd031df86b6a400c59d89e64111efb -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/fonts` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

Tests seulement.

### Modifié

- Le test d'une police de 32 Mio la lit avec le lecteur seul, sans l'empreinte du fichier entier.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `Font` : les métadonnées d'une fonte — famille et sous-famille, les typographiques d'abord ; noms complet, PostScript
  et de version ; droit d'auteur, marque de commerce, fabricant, dessinateur et leurs URL ; classes de graisse et de
  chasse, `FontStyle` tiré de `fsSelection` ou de `macStyle`, angle d'italique, chasse fixe, `Outlines`, axes de
  variation (`Axis`) avec les plages de graisse et d'étirement, et les suites de points de code que déclare sa table
  des caractères.
- `Name\Names`, `Name\NameRecord` et `Name\NameId` : chaque chaîne de la table `name`, décodée de l'UTF-16 et du Mac
  Roman, et celle qu'attend un lecteur choisie — Windows en anglais américain, Windows dans n'importe quelle langue,
  Unicode, puis Macintosh.
- `EmbeddingPermissions` et `EmbeddingUsage` : le `fsType` de `OS/2` lu comme installable, modifiable, aperçu et
  impression ou restreint, le moins restrictif l'emportant quand plusieurs bits sont posés ; aucun sous-ensemble,
  matriciel seulement, et si les contours peuvent être intégrés.
- `Licence\Licence` : la description et l'URL de la licence de la table `name`, et l'identifiant SPDX de l'OFL,
  d'Apache 2.0, de la Ubuntu Font Licence et de MIT reconnus à partir d'elles.
- `FontFile` : un fichier de police lu à partir d'octets ou d'un chemin, en son `Format`, ses fontes, son SHA-256 et les
  métadonnées étendues de WOFF et WOFF2 ; TrueType, OpenType, les collections TrueType et OpenType, les tables WOFF
  décompressées avec zlib, les tables WOFF2 au moyen d'un décompresseur Brotli que passe l'application (les tables
  `glyf`, `loca` et `hmtx` transformées ne sont pas reconstruites ; les collections WOFF2 sont refusées) ; le travail
  que cause un fichier borné — 32 Mio, 256 tables par fonte, chacune énumérée une fois, 64 fontes, 64 Mio de tables
  copiées ou décompressées, payés avant chaque copie ou décompression, aucun bloc WOFF qui se chevauche — et seules les
  tables d'où une fonte est lue copiées ou décompressées.
- `Brotli::decompressor()` : `brotli_uncompress()` quand `ext-brotli` est chargée, que Composer suggère, et nul
  autrement ; un fichier WOFF2 lu sans décompresseur lance `UnsupportedFont::woff2WithoutBrotli()`, dont le message dit
  d'installer `ext-brotli` ou de lire le fichier WOFF, TrueType ou OpenType de la police.
- `Licence\LicenceRecord`, `Licence\FaceLicence` et `Licence\LicenceRegister` : un enregistrement de licence par
  fichier avec son SHA-256 et ce que dit chaque fonte, un registre tiré de l'analyse d'un répertoire, écrit en JSON et
  relu, et les fichiers ajoutés, retirés ou modifiés entre deux registres.
- `Css\FontFaceRule` et `Css\FontDisplay` : des règles `@font-face` avec des sources `local()` et `url()` et leurs
  formats, des plages de graisse et d'étirement pour les polices variables, `font-style`, `font-display` et
  `unicode-range` ; chaque chaîne échappée pour que rien de ce qui est tiré d'une police ne termine la règle ou son
  élément `<style>`.
- `FontsException`, implémentée par `InvalidFont`, `UnsupportedFont`, `InvalidFontFace` et `InvalidLicenceRegister`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
