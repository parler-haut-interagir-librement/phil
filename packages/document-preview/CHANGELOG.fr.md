<!-- phil-dev source-sha256=205156d87d36c60fb96aa37b1bd44c6da7a6f67603d2c5a7306d267c03def143 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/document-preview` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

### Modifié

- Les dépendances de développement prennent `phil/paged-media` 0.2, la version mineure publiée le 2026-12-16, et aucune
  plus ancienne.

## 0.1.1-alpha - 2026-12-16

### Sécurité

- `GotenbergPreviewGenerator` garde le ZIP des images de pages qu'envoie Gotenberg dans un fichier que `tempnam()` crée
  lisible par son propriétaire seul (mode 0600) avant le premier octet, quels que soient le masque (*umask*) et la
  version de `phil/paged-media`. Avant, la copie dans le répertoire temporaire du système prenait le mode du masque, et
  un autre compte local pouvait lire les pages d'un document privé pendant qu'elles étaient extraites.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `Document` : l'adresse où un document est servi — seulement des adresses `http(s)` et des chemins du site, sans
  fragment —, son titre, son `DocumentFormat` et sa taille ; `InvalidDocument` pour ce qui ne peut être prévisualisé.
- `DocumentFormat` : PDF, DOCX et ODT, leurs types de média et libellés ; seul un PDF s'ouvre tel quel dans la page.
- `FormatSniffer` : le format d'un téléversement quand ses premiers octets s'accordent avec son nom — un en-tête PDF
  dans les 1024 premiers octets, l'entrée `mimetype` non compressée d'un ODT, une archive ZIP pour un DOCX —, ou null.
- `DocumentPreviewRenderer` : un PDF, ou le PDF en lequel un DOCX ou un ODT a été converti, dans la visionneuse du
  navigateur, un `object` nommé par son titre, ouvert à une page choisie (`#page=`) ; là où il n'y a pas de
  visionneuse, les premières pages en images, dimensionnées et nommées par leur page, et un message ; le lien vers le
  document lui-même dessous dans tous les navigateurs ; un document sans PDF en lien seul ; chaque texte échappé.
- `PreviewAssets` et `PageImage` : les adresses du PDF et des images de pages d'un aperçu gardé, d'après une fermeture
  que donne l'application.
- PDF.js à la demande : avec l'adresse de son worker, le rendu relie la figure au contrôleur Stimulus
  `phil--document-preview--pdf-viewer`, qui, seulement là où le navigateur n'a pas de visionneuse de PDF, montre un
  bouton qui charge PDF.js et dessine jusqu'à cinquante pages à la place des images, avec `isEvalSupported: false`.
- `Preview\DocumentPreviews` : l'aperçu calculé une fois et gardé avec le média, sous le média, le SHA-256 du fichier
  et les options des vignettes ; `kept()` sans en calculer, `forget()` avec le média ; `PreviewFailed` quand il ne peut
  être calculé, gardé ou relu.
- `Gotenberg\GotenbergPreviewGenerator` : un DOCX ou un ODT converti en PDF par LibreOffice dans Gotenberg 9, les pages
  comptées, puis les premières dessinées par l'étape `render`, par le client de `phil/paged-media`, suggéré.
- `Preview\ThumbnailOptions` : de 1 à 20 premières pages, en PNG ou en JPEG, à une résolution choisie ;
  `Preview\ImageSize` lit la taille d'un PNG ou d'un JPEG dans son en-tête.
- `Preview\FilesystemPreviewStore`, écrit en entier ou pas du tout et lu seulement par les noms que tient son
  manifeste, et `Preview\InMemoryPreviewStore`.
- `PreviewLabels` : le texte du lien, le message, les unités d'une taille, le texte d'une image de page et celui du
  bouton, en anglais et en français ou donnés par l'application ; les tailles en unités SI avec une décimale.
- Les cibles de fuzz `document-preview-format` et `document-preview-image-size`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
