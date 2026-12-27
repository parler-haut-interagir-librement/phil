<!-- phil-dev source-sha256=e31f21b880bd74f36cc9649cde0545e70708ad933bf3f38df2bb6ce7ade90cce -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/qr-code-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/), et les versions suivent le
[versionnage sémantique](https://semver.org/).

## Non publié

La prochaine version est la 0.1.7-alpha.

### Sécurité

- Refuse `phil/svg-blocks-bundle` avant la 0.1.6-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.1.6-alpha - 2026-12-26

### Sécurité

- Refuse `phil/svg-blocks` et `phil/svg-blocks-bundle` avant la 0.1.5-alpha, leur dernière version de sécurité, quand
  ils sont installés ; les versions antérieures ne sont plus acceptées.

## 0.1.5-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.4-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/qr-code` 0.1.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/qr-code` 0.1.2-alpha, qui vérifie les adresses d'un contenu courriel avec `phil/email-address` ; les
  versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-25

### Modifié

- Exige la dernière version mineure de chaque dépendance (`twig/twig` 3.31) et de chaque dépendance de développement
  (`symfony/ux-twig-component` 3.8).

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.
- Les adresses des images étaient signées par un `UriSigner` sous le secret lui-même, comme le `uri_signer` de
  FrameworkBundle signe les fragments : une signature faite pour l'un pouvait passer pour l'autre. `QrCodeUriSigner`
  construit le signataire sous une clé dérivée par HKDF-SHA256 sous `phil_qr_code.image_url`. Une adresse d'image
  signée avant la mise à jour cesse de fonctionner : produisez de nouveau la page.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `PhilQrCodeBundle` et la configuration `phil_qr_code` : `error_correction`, `quiet_zone`, `dark`, `light`, `size`,
  `png_scale`, `eci`, `kanji`, `max_bytes`, `logos` (`path`, `zone`) et `route` (`enabled`, `cache_max_age`), chacune
  vérifiée à la construction du conteneur.
- `QrCodes` : un texte, un contenu typé ou son tableau encodé avec les valeurs par défaut et dessiné en SVG, en PNG ou
  en URI `data:`, chaque appel redéfinissant `level`, `quiet_zone`, `dark`, `light`, `size`, `scale`, `logo` et
  `title` ; la charge utile bornée par `max_bytes` ; `QrCodeDefaults` et `Logos`, les logos nommés par la
  configuration, lus une fois.
- `ContentFactory` : les contenus typés à partir de tableaux — `url`, `email`, `phone`, `sms`, `geo`, `wifi`,
  `mecard`, `vcard`, `event` —, leurs clés et les types de leurs valeurs vérifiés.
- `qr_code()` comme fonction et comme filtre, SVG en ligne ou URI `data:` de SVG ou de PNG ; `qr_code_label()` ;
  `qr_code_url()`.
- `<twig:PhilQrCode:QrCode>` : le code dans une `<figure>`, ce qu'il contient dans sa `<figcaption>`, un lien pour une
  adresse web, l'image nommée par `alt` ou cachée derrière la légende.
- `QrCodeController` et `QrCodeUrls` : `/qr-code.svg` et `/qr-code.png` dans `config/routes.php`, à des adresses
  signées avec le secret de l'application, `public` et `immutable` pour `cache_max_age`, un `ETag` et un `304`,
  `nosniff` et une politique qui n'exécute rien ; une adresse non signée est introuvable.
- `QrCodeBlockRenderer` et `SvgBlocksPass` : les blocs `qrCode` des documents UJO (Universal JSON Output) dessinés avec
  les valeurs par défaut du bundle pour phil/svg-blocks-bundle ; une intégration facultative, enregistrée seulement
  quand phil/svg-blocks est installé, et seulement suggérée.
- `PdfQrCodes` : des codes dessinés dans les documents PDF de phil/paged-media, un rectangle par suite de modules
  foncés, un logo PNG ou JPEG ajusté dans sa zone ; une intégration facultative, enregistrée seulement quand
  phil/paged-media est installé, et seulement suggérée.
- Des tests unitaires et fonctionnels, ceux des intégrations facultatives sautés avec leur raison quand leur paquet est
  absent ; la documentation dans `doc/`, un fichier par sujet, indexée par le README ;
  `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
