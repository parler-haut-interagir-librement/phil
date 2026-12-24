<!-- phil-dev source-sha256=c1282a4e03048c267a64a33584dcf89f1d2c47350f162399eab92021878345b6 -->
# Utilisation

## Vérifier un téléversement

Quand l'application reçoit un fichier, `FormatSniffer::sniff($fileName, $head)` donne son format d'après l'extension
de son nom, confirmée par ses premiers octets — `FormatSniffer::HEAD_LENGTH` d'entre eux, ou le fichier entier quand il
est plus court. Elle donne null quand ils ne s'accordent pas ; l'application garde alors le fichier sans aperçu.

| Format | Les octets qui le confirment |
|---|---|
| PDF | Un en-tête `%PDF-1.n` ou `%PDF-2.n` dans les 1024 premiers octets, là où les lecteurs le cherchent |
| ODT | Une archive ZIP dont la première entrée est `mimetype`, stockée sans compression ni champ supplémentaire, qui contient exactement `application/vnd.oasis.opendocument.text`, comme l'exige ODF 1.2 ; un modèle ou un document maître ODT n'est pas un ODT |
| DOCX | Une archive ZIP |

La vérification empêche un fichier d'arriver au navigateur sous un type de média qu'il n'a pas, comme du HTML téléversé
sous le nom `slides.pdf`. Elle ne distingue pas un fichier sain d'un fichier abîmé et ne l'analyse pas : cela reste à
l'application.

## Décrire un document

Un `Document` garde l'adresse où le fichier est servi, son titre, son format et, quand elle est connue, sa taille en
octets.

- L'adresse est une adresse `http(s)` ou un chemin du site, jamais `javascript:` ou `data:`, et n'a pas de fragment :
  l'aperçu écrit le sien.
- Le titre nomme la visionneuse pour les lecteurs d'écran et paraît dans le lien ; il est exigé.
- La taille est montrée à côté du lien, pour qu'un lecteur à la connexion mesurée sache ce que coûte son ouverture.

## Calculer et garder l'aperçu

`DocumentPreviews::preview($mediaId, $path, $format)` donne l'aperçu d'un fichier reçu sous un média de l'application :
son PDF converti quand c'est un DOCX ou un ODT, son nombre de pages, et ses premières pages en images. Il est calculé
une fois et gardé avec le média :

- sa clé est l'identifiant du média, le SHA-256 du fichier et les options des vignettes, si bien qu'une nouvelle
  version du fichier, ou d'autres options, donnent un nouvel aperçu, et que le même fichier n'est jamais converti deux
  fois ;
- `kept($mediaId, $path)` donne l'aperçu déjà gardé, ou null, sans en calculer : ce qu'une page affiche pendant qu'une
  file le calcule ;
- `forget($mediaId)` retire tous les aperçus d'un média, à appeler quand le média est supprimé.

Calculer un aperçu prend des secondes : appelez `preview()` à la réception du fichier, depuis une file, jamais pendant
le rendu d'une page. Elle lève `PreviewFailed` quand le fichier ne peut être converti, dessiné ou gardé ; la page montre
alors le lien seul, comme avant.

`ThumbnailOptions` choisit les pages dessinées : les trois premières par défaut, jusqu'à vingt, moins quand le document
est plus court, en PNG à 72 dpi — environ 600 pixels de large pour une page A4 ou Lettre — ou en JPEG avec une qualité.

### Gotenberg

`GotenbergPreviewGenerator` passe par le client Gotenberg 9 de `phil/paged-media` : LibreOffice convertit un DOCX ou un
ODT en PDF, les pages du PDF sont comptées, puis les premières dessinées par l'étape `render`. Cela fait trois requêtes
pour un DOCX ou un ODT et deux pour un PDF, dessiné tel quel : Gotenberg refuse de dessiner une page après la dernière,
et le compte n'est connu qu'après la conversion. Les `LibreOfficeOptions`, données au générateur, règlent la
conversion : format du papier, orientation, pages.

### Où les aperçus sont gardés

`FilesystemPreviewStore` garde chaque aperçu dans `<root>/<media>/<key>/` : `manifest.json`, `document.pdf` pour un
document converti, et `page-1.png` et les suivantes. Un aperçu est écrit dans un dossier à lui, puis renommé à sa place
d'un seul coup, si bien qu'un lecteur trouve l'aperçu entier ou rien, même pendant qu'un autre processus calcule le
même. `read($key, $name)` donne les octets d'un fichier et `pathOf($key, $name)` son chemin, pour une réponse diffusée ;
les deux ne lisent que les noms que tient le manifeste. `InMemoryPreviewStore` les garde le temps du processus, pour les
tests.

L'identifiant du média nomme un dossier : il se limite aux lettres, aux chiffres, à `.`, `_` et `-`, et commence par
une lettre ou un chiffre.

### Les adresses de l'aperçu

L'application sert les fichiers de l'aperçu aux adresses qu'elle choisit, derrière les mêmes règles d'accès que le
document lui-même. `PreviewAssets::of($preview, $url)` fait d'un aperçu gardé ce dont la page a besoin, à partir d'une
fermeture qui donne l'adresse de chaque fichier par son nom ; `PreviewAssets` peut aussi se construire à la main, d'une
`PageImage` pour chacune des premières pages, dans l'ordre.

## Le HTML

`DocumentPreviewRenderer::render($document, $page, $assets)` écrit l'aperçu ; `$page`, 1 par défaut, est la page où
s'ouvre la visionneuse, et `$assets` l'aperçu gardé avec le média, quand il y en a un. Chaque texte et chaque adresse
sont échappés ; l'UTF-8 invalide est remplacé par U+FFFD plutôt qu'abandonné.

Un PDF, ou un DOCX ou un ODT dont l'aperçu tient un PDF converti, reçoit une `figure` :

- un `object` de type `application/pdf`, nommé par le titre du document avec `aria-label`, à l'adresse du PDF — celle
  du PDF converti pour un DOCX ou un ODT —, qui finit par `#page=n` après la première page (RFC 8118) ;
- en lui, ce qu'un navigateur sans visionneuse de PDF montre à sa place — la plupart des téléphones : les images des
  pages, chacune nommée par sa page et le titre du document, avec sa largeur et sa hauteur pour que la page ne bouge pas
  à leur arrivée, puis un message ;
- sous lui, dans la `figcaption`, le lien vers le document lui-même, avec son format et sa taille, montré dans tous les
  navigateurs.

Un DOCX ou un ODT dont l'aperçu tient des images de pages sans PDF reçoit les images et le lien dans une `figure`. Un
document sans aperçu reçoit le seul paragraphe de son lien.

## PDF.js à la demande

Avec l'adresse du worker de PDF.js, `new DocumentPreviewRenderer($labels, '/assets/pdf.worker.min.mjs')`, la figure
est reliée au contrôleur Stimulus du paquet, `phil--document-preview--pdf-viewer`, et le contenu de repli de l'`object`
tient un bouton, écrit `hidden` :

- là où le navigateur affiche lui-même les PDF (`navigator.pdfViewerEnabled`), le contrôleur ne fait rien ;
- ailleurs, il montre le bouton ; un clic charge PDF.js, seulement alors, et dessine les pages à la place des images,
  depuis la page d'ouverture, cinquante au plus, chacune un `canvas` nommé comme les images ;
- quand PDF.js échoue, les images restent et le bouton revient ; sans JavaScript, le bouton ne paraît jamais.

Le contrôleur ne fait que dessiner les pages sur un `canvas` et n'active jamais les scripts d'un PDF. Gardez
`pdfjs-dist` à 6.2.108 ou plus récent : avant, PDF.js avec ces scripts actifs laissait un PDF piégé exécuter du code
dans la page (CVE-2026-16633).

Le contrôleur est livré dans `assets/` et déclare `pdfjs-dist` dans son importmap. Le worker est à servir par
l'application, `pdfjs-dist/build/pdf.worker.min.mjs` de la même version ; la Content-Security-Policy de la page demande
alors `worker-src` pour son adresse, et `connect-src` pour celle du PDF.

## Les mots

`PreviewLabels` garde le texte du lien, avec `{title}` et `{details}` (le format, puis la taille quand elle est
connue), le message d'un navigateur sans visionneuse, les quatre unités d'une taille, le séparateur décimal, le texte de
remplacement d'une image de page, avec `{page}` et `{title}`, et le texte du bouton qui ouvre la visionneuse scriptée.
`PreviewLabels::english()` est le défaut et `PreviewLabels::french()` le français ; une application donne les siens pour
une autre langue.

Une taille s'écrit en unités SI, comme les comptent le stockage et les réseaux : en octets entiers sous 1000, puis en
kilo, méga ou giga avec une décimale, arrondie avant le choix de l'unité, si bien que 999 950 octets se lisent 1,0 Mo.
Une espace insécable garde le nombre avec son unité.

## Le CSS nécessaire

L'`object` n'a pas de hauteur propre. Donnez à la visionneuse celle qui convient aux documents de la page, pour des
diapositives en 16:9 avec la place de la barre d'outils de la visionneuse, et gardez en elle les images des pages et les
pages que dessine PDF.js :

```css
.document-preview__viewer { display: block; inline-size: 100%; aspect-ratio: 4 / 3; border: 0; }
.document-preview__pages > * { display: block; max-inline-size: 100%; block-size: auto; }
```

Sans PDF.js, la page n'a besoin d'aucun script, et aucun attribut `style` n'est écrit : une Content-Security-Policy
stricte la permet telle quelle, pourvu que ses `object-src` et `img-src` laissent passer les adresses de l'aperçu.
