<!-- phil-dev source-sha256=d9690dd1ef4d7367ed9cc5df089d0d97bcf0de54cd6f1a17892ed8a5a641f3a0 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/barcode-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.1-alpha - 2026-12-16

### Modifié

- Exige `phil/barcode` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/validator` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/validator` `CVE-2026-151738` (élevé).

## 0.1.0-alpha - 2026-12-08

### Ajouté

- `PhilBarcodeBundle` et sa configuration `phil_barcode` : la largeur de module, la hauteur de barre, les zones de
  silence, la légende, la taille de police et les couleurs de chaque code ; le préfixe, le suffixe, le substitut du
  séparateur de groupe et la touche de suffixe des lecteurs à main, et si la caméra est proposée.
- `Barcodes`, le service `phil_barcode.barcodes` : un code en SVG avec les options configurées, chacune remplaçable pour
  un code, et une lecture interprétée avec le lecteur configuré.
- `barcode()` dans Twig, comme fonction et comme filtre, et `barcode_scanner()`, le champ de lecture avec son libellé,
  son bouton de caméra et sa région active, dans `templates/scanner.html.twig`.
- Les contraintes `Gtin`, `Upc`, `Code128` et `Gs1`, avec leurs validateurs, leurs codes et leurs messages en français.
- Le contrôleur Stimulus `phil--barcode-bundle--scanner` : un lecteur à main lu comme un clavier, la caméra par l'API
  Barcode Detection du navigateur là où elle existe, chaque code mis dans le champ, annoncé et diffusé, le formulaire
  envoyé sur demande, Échap et le bouton arrêtant la caméra.
- La recette Flex, dans `recipe/0.1`.
- La suite du navigateur, dans `tests/Browser` : les codes et le champ de lecture à 375 pixels de large, vérifiés par
  axe-core, et un code tapé comme le tape un lecteur, lu par le contrôleur.
- La documentation dans `doc/` : installation, configuration, Twig, validation, champ de lecture, points d'extension,
  tests et référence.
- `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php` ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
