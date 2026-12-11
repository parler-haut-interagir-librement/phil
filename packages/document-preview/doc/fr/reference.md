<!-- phil-dev source-sha256=690b9451a9ec6eb4b7928be42e9a633b4eed82429333cc12b1555b3d2c7bc748 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Document` | Un document à prévisualiser : son adresse, son titre, son format et sa taille. |
| `DocumentFormat` | PDF, DOCX ou ODT : le type de média de chacun, son libellé, et s'il s'ouvre tel quel dans la page. |
| `FormatSniffer` | Le format d'un fichier téléversé, quand ses premiers octets s'accordent avec son nom. |
| `DocumentPreviewRenderer` | Écrit le HTML d'un aperçu : la visionneuse de PDF avec les images des pages et le bouton de la visionneuse scriptée dans son repli, et le lien dessous ; ou le lien seul. |
| `PreviewAssets` | Ce qu'un aperçu gardé ajoute à la page : l'adresse du PDF converti et les images des pages. |
| `PageImage` | Une page dessinée en image, à l'adresse où l'application la sert, avec sa taille. |
| `PreviewLabels` | Les mots d'un aperçu et la façon d'écrire une taille, en anglais, en français, ou ceux de l'application. |
| `Preview\DocumentPreviews` | L'aperçu d'un document, calculé une fois par le générateur et gardé dans le magasin ; retrouvé, ou oublié avec son média. |
| `Preview\PreviewGenerator` | Convertit un document en PDF quand il n'en est pas un, et dessine ses premières pages. |
| `Preview\ThumbnailOptions` | Quelles premières pages sont dessinées, à quelle résolution, en PNG ou en JPEG. |
| `Preview\ImageFormat` | PNG ou JPEG : le type de média et l'extension de chacun. |
| `Preview\ImageSize` | Le format et la taille d'un PNG ou d'un JPEG, lus dans son en-tête. |
| `Preview\GeneratedPreview` | Ce que le générateur a produit : le nombre de pages, le PDF converti, les images des pages. |
| `Preview\RenderedPage` | Une image de page dessinée par le générateur, avec sa taille. |
| `Preview\PreviewStore` | Où les aperçus sont gardés avec leurs médias. |
| `Preview\FilesystemPreviewStore` | Des aperçus gardés sur disque, un dossier par média et par clé, écrits en entier ou pas du tout. |
| `Preview\InMemoryPreviewStore` | Des aperçus gardés le temps du processus. |
| `Preview\PreviewKey` | Ce par quoi un aperçu gardé se retrouve : le média, le SHA-256 du fichier, les options. |
| `Preview\StoredPreview` | Un aperçu gardé : son nombre de pages et les noms de ses fichiers. |
| `Preview\Thumbnail` | Une image de page gardée : sa page, son nom, son format et sa taille. |
| `Gotenberg\GotenbergPreviewGenerator` | Le générateur sur Gotenberg 9, par le client de `phil/paged-media`. |
| `InvalidDocument` | Un document, une page, des libellés, des options ou une clé inutilisables tels quels. |
| `PreviewFailed` | Un aperçu qui n'a pu être calculé, gardé ou relu. |

Le contrôleur Stimulus `phil--document-preview--pdf-viewer`, dans `assets/src/pdf_viewer_controller.js`, charge PDF.js
à la demande ; `assets/src/viewer.js` tient ce qu'il décide sans DOM.
