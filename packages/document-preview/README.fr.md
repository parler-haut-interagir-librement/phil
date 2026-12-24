<!-- phil-dev source-sha256=2bcd30ca3c7f27b93193322477ad9f141483ac86de038f40b43eef33306039d8 -->
# phil/document-preview

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/document-preview/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/document-preview)

**Aperçu dans la page d'un document (PDF, DOCX, ODT) sans le télécharger.**

phil/document-preview est une bibliothèque PHP.

Les diapositives d'une conférence, un livre de règles ou une lettre se lisent dans la page qui les présente. Un PDF
s'ouvre dans la visionneuse du navigateur, nommée par son titre pour les lecteurs d'écran, à la page que choisit
l'application ; le lien vers le fichier reste sous elle, avec son format et sa taille, pour qui veut le fichier. Un DOCX
ou un ODT s'ouvre de la même façon une fois que Gotenberg l'a converti en PDF.

Là où le navigateur n'affiche aucun PDF dans une page, comme sur la plupart des téléphones, les premières pages
paraissent en images, et un bouton charge PDF.js, seulement alors, pour dessiner tout le document dans la page. L'aperçu
est calculé une fois, à la réception du fichier, et gardé avec le média sous l'empreinte de son fichier.

Un fichier téléversé n'est montré sous le type de média de son format que si ses premiers octets s'accordent avec son
nom : un `.pdf` qui contient du HTML, ou une archive renommée, n'a pas de format et n'est pas prévisualisé.

## État

| Partie | État |
|---|---|
| Un PDF dans la visionneuse du navigateur, à une page choisie, avec son lien dessous | Implémenté |
| Un DOCX ou un ODT offert en lien, avec son format et sa taille, tant qu'il n'est pas converti | Implémenté |
| Le format d'un téléversement, confirmé par ses premiers octets | Implémenté |
| Les mots de l'aperçu en anglais et en français, ou ceux de l'application | Implémenté |
| Un DOCX ou un ODT converti en PDF par Gotenberg | Implémenté |
| Des images des premières pages, pour un aperçu sans visionneuse | Implémenté |
| PDF.js chargé à la demande, là où le navigateur n'a pas de visionneuse | Implémenté |
| L'aperçu calculé une fois et gardé avec le média | Implémenté |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Utilisation](doc/fr/usage.md) | Vérifier un téléversement, calculer et garder un aperçu, et le HTML, le CSS et le script de la page. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, et les serveurs que lisent ses tests d'intégration. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/document-preview
```

```php
use Phil\DocumentPreview\{Document, DocumentFormat, DocumentPreviewRenderer, FormatSniffer, PreviewAssets, PreviewLabels};
use Phil\DocumentPreview\Gotenberg\GotenbergPreviewGenerator;
use Phil\DocumentPreview\Preview\{DocumentPreviews, FilesystemPreviewStore};
use Phil\PagedMedia\Gotenberg\Gotenberg;
use Symfony\Component\HttpClient\HttpClient;

// When the file is received: PDF, DOCX or ODT, or null when its first bytes do not agree with its name.
$format = FormatSniffer::sniff('rules.docx', $firstBytes);

// Then, from a queue: converted, its first pages drawn, kept with the media.
$previews = new DocumentPreviews(
    new GotenbergPreviewGenerator(new Gotenberg(HttpClient::create(), 'http://gotenberg:3000')),
    new FilesystemPreviewStore('/var/media/previews'),
);
$preview = $previews->preview('42', '/var/media/42/rules.docx', $format);

// In the page of the rulebook, opened at its third page.
$assets = PreviewAssets::of($preview, fn (string $name): string => '/media/42/preview/'.$name);
$rules = new Document('/media/42/rules.docx', 'Rules of the game', DocumentFormat::Docx, 48_000);
echo new DocumentPreviewRenderer(PreviewLabels::english(), '/assets/pdf.worker.min.mjs')->render($rules, page: 3, assets: $assets);
```

## Prérequis

PHP 8.5 ou une version plus récente. Le générateur Gotenberg demande aussi `phil/paged-media`, `symfony/http-client`,
`ext-zip` et un service Gotenberg 9.13 ; la visionneuse scriptée demande `pdfjs-dist` 6.2.108 ou plus récent et
Stimulus.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
