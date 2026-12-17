<!-- phil-dev source-sha256=d8c81e2ceaa372be341bca5347b175d0cc59f90e3b5de1679468336ecc73c870 -->
# phil/pdf-watermark

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/pdf-watermark/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/pdf-watermark)

**Marquer chaque PDF vendu du nom de son acheteur et de sa commande, en PHP pur : une ligne discrète par page, muette
pour les lecteurs d'écran, gardée dans les métadonnées.**

phil/pdf-watermark appose une **marque** — le nom de l'acheteur et la commande, `Zoé Côté · A-1042` — sur chaque page
d'un PDF. La marque dissuade, elle ne verrouille pas : elle dit à qui ouvre une copie partagée qui l'a achetée, et le
fichier s'ouvre, s'imprime et se copie comme avant.

- **Une mise à jour incrémentale** : les octets d'origine restent tels quels ; la mise à jour ajoute une ligne de texte
  gris le long du bord inférieur ou supérieur de chaque page, et le même texte dans les informations du document, sous
  `/Watermark`. Le même PDF et la même marque donnent toujours les mêmes octets : le résultat se met en cache.
- **Accessible** : la ligne est un artefact de pagination (`/Artifact <</Type /Pagination /Subtype /Watermark>>`), que
  les lecteurs d'écran et la structure balisée laissent de côté ; le texte du livre n'est pas touché, et ses balises
  s'appliquent toujours.
- **Chaque page, telle qu'elle s'affiche** : la ligne suit la zone de recadrage et la rotation de la page (0, 90, 180 ou
  270 degrés), et s'ajoute au contenu et aux ressources de la page sans en retirer.
- **PHP pur** : aucun programme externe, aucune extension que `ctype`, `mbstring` et `zlib`. L'analyseur lit les
  références croisées classiques et compressées, les flux d'objets et les fichiers hybrides, dans des bornes de
  profondeur, de taille, d'entrées de références croisées et de pages ; un PDF chiffré, abîmé ou vide est refusé par
  `UnreadablePdf`, jamais livré sans marque.

Le texte est écrit dans l'Helvetica standard, en Windows-1252 : un caractère qu'elle ne peut montrer s'imprime `?` sur
la page, et reste entier, en UTF-16, dans les informations du document.

## État

| Partie | État |
|---|---|
| La marque, vérifiée, et ses deux encodages | Implémenté et testé |
| L'apposition sur chaque page, par mise à jour incrémentale, rotation et zone de recadrage comprises | Implémenté, testé et soumis au fuzzing |
| L'analyseur des références croisées classiques et compressées et des flux d'objets | Implémenté, testé et soumis au fuzzing |
| Les métadonnées XMP et les fichiers PDF/A (la police n'est pas incorporée) | Non pris en charge |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, une première apposition. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut régler ou remplacer, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests, la cible de fuzzing, tester du code qui marque. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/pdf-watermark
```

```php
use Phil\PdfWatermark\Edge;
use Phil\PdfWatermark\Mark;
use Phil\PdfWatermark\Watermarker;

$stamped = new Watermarker()->stamp($pdf, Mark::forBuyer('Zoé Côté', 'A-1042'));

// Larger, darker, at the top of each page.
$stamped = new Watermarker(size: 9, margin: 24.0, grey: 0.3)->stamp($pdf, Mark::of('Licensed to Zoé Côté'), Edge::Top);
```

## Prérequis

PHP 8.5 ou une version plus récente avec les extensions `ctype`, `mbstring` et `zlib`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
