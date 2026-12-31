<!-- phil-dev source-sha256=28ee90915760a2fc16f9a1e624af89ea3239cfd7063a77c3fc08d0ee408b696a -->
# Formats et URL

## Formats

Un format est une variation d'une image que l'application déclare par nom : les transformations appliquées l'une après
l'autre, la qualité des types de fichiers avec perte, de 1 à 100, et les largeurs plus étroites auxquelles il est aussi
rendu, pour un `srcset`. Le nom `original` est réservé au fichier lui-même, converti en entier vers un autre type.

```yaml
phil_media:
    formats:
        thumbnail: { width: 320, height: 320 }                     # a box: one thumbnail transformation, crop
        hero:      { width: 1600, height: 900, mode: fit, quality: 70, widths: [480, 960] }
        card:
            quality: 75
            widths: [320, 640]
            transformers:
                - { type: crop, width: 1200, height: 800 }          # around the focal point
                - { type: widen, width: 960 }
                - { type: expand, width: 960, height: 720, background: '#ffffff' }
    original:
        quality: 80
        widths: [640, 1280]
```

Une boîte, `width` et `height` avec un `mode` facultatif, est une seule transformation `thumbnail`. Avec
`transformers`, la boîte est ignorée et la liste est appliquée dans l'ordre. Chaque transformation voit l'image telle
que l'a laissée la précédente, son point focal suivant le mouvement, et chaque taille va de 1 à 8000 pixels :

| `type` | Clés | L'image |
|---|---|---|
| `thumbnail` | `width`, `height`, `mode` | `crop` couvre la boîte et coupe ce qui dépasse autour du point focal ; `fit` reste entière à l'intérieur |
| `crop` | `width`, `height`, `x`, `y` | Une partie de l'image, sans mise à l'échelle, à `x`, `y` ou centrée sur le point focal ; jamais plus grande que l'image |
| `resize` | `width`, `height`, `upscale` | L'image entière à cette taille, ses proportions non gardées |
| `widen` | `width`, `upscale` | L'image entière à cette largeur, ses proportions gardées |
| `heighten` | `height`, `upscale` | L'image entière à cette hauteur, ses proportions gardées |
| `expand` | `width`, `height`, `x`, `y`, `background` | L'image sur un canevas au moins aussi grand, sans mise à l'échelle, à `x`, `y` ou centrée ; la marge transparente, ou `#rrggbb` |

Aucune transformation n'agrandit une image sauf si elle dit `upscale: true` : une image de 40 × 40 dans une vignette de
100 × 100 sort en 40 × 40. En PHP, les mêmes formats sont `ImageFormat::of()` pour une boîte et
`ImageFormat::transforming()` pour une liste de `Transform\Transformer` (`Thumbnail`, `Crop`, `Resize`, `Widen`,
`Heighten`, `Expand`), que `Transformers::fromDefinition()` lit aussi depuis un tableau. `ImageFormat::apply()` calcule
la taille et le point focal qu'un format donne à une image sans la dessiner.

Les `widths` d'un format sont aussi rendues sur demande : `atWidth(480)` est le format suivi d'un `widen` à 480 pixels,
jamais agrandi. La qualité est celle du WebP, de l'AVIF et du JPEG ; le PNG est sans perte.

## Le point focal

```php
$library->focus($media, 0.3, 0.4);   // 0 to 1, across and down; 0.5, 0.5 by default
```

`MediaLibrary::focus()` enregistre le média et, quand le point se déplace d'un centième ou plus, supprime les rendus
produits autour du point précédent. `Media::focus()` seul ne change que l'entité : les rendus autour de l'ancien point
restent alors dans le stockage jusqu'à la suppression du média.

Une `thumbnail` qui recadre et un `crop` sans position gardent le point focal aussi près de leur centre que l'image le
permet ; `RenderBox::fill()` calcule la partie que garde une vignette et la taille qu'elle rend.

## Le rendu

`MediaLibrary::rendered($media, 'thumbnail', 'avif')` rend un format à la première demande et le garde sous
`formats/{id}/{version}/{format}-{x}-{y}-{fingerprint}.{type}`, où `x` et `y` sont le point focal en centièmes :
déplacer le point focal produit un nouveau rendu. Un rendu est gardé sous l'empreinte de son format, ses transformations
et sa qualité : un format changé dans la configuration est donc rendu de nouveau à la demande suivante ; une largeur de
plus n'en refait aucun autre. Une largeur plus étroite est gardée sous `{format}-{x}-{y}-{fingerprint}@{width}.{type}`.
Les rendus d'un ancien format restent dans le stockage jusqu'au remplacement du média, à sa suppression ou au
déplacement de son point focal. `MediaController` rend un rendu manquant quand son URL est demandée pour la première
fois : rien n'est donc rendu d'avance. `MediaLibrary::replace()` supprime les rendus de la version précédente, dont les
URL répondent `404`, et `MediaLibrary::focus()` ceux autour du point focal précédent. Un document qui n'est pas une
image, un format qui n'est pas déclaré, une largeur que le format ne liste pas, ou un type autre que `webp`, `avif`,
`jpeg` et `png` est refusé.

Chaque rendu est dessiné à partir de l'original, jamais à partir d'un autre rendu : un WebP ou un AVIF n'est pas un JPEG
compressé deux fois. `GdImageProcessor` dessine chaque transformation avec GD, transparence gardée, et encode le
résultat. Pour le WebP et l'AVIF, il confie un PNG sans perte aux encodeurs de référence, `cwebp` et `avifenc`, quand ils
sont installés : ils compressent mieux que GD à qualité égale.

```yaml
phil_media:
    encoders:
        webp: auto      # cwebp when found on the PATH, else GD
        avif: /opt/homebrew/bin/avifenc   # this binary; "gd" for GD
```

`BinaryEncoder` lance le binaire sans shell sur deux fichiers d'un répertoire temporaire privé, une minute au plus, et
les retire ensuite ; un encodeur qui échoue donne une `InvalidMedia`, et son URL un `404`.

`GdImageProcessor` lit les dimensions d'une image avant de la décoder, et refuse celle dont la largeur multipliée par la
hauteur dépasse `max_pixels`, 25 millions par défaut : un PNG de quelques centaines de kilooctets peut contenir une
image dont le décodage prend des gigaoctets. Une telle image est quand même téléversée et servie telle quelle ; ses
formats répondent `404`. De même pour un format dont les étapes dessineraient un canevas plus grand que `max_pixels`,
refusé avant que l'image soit décodée : un mince filet d'image élargi avec `upscale`, ou posé sur un grand canevas
`expand`, est petit à téléverser et grand à dessiner.

### Le rendu par libvips

```yaml
phil_media:
    processor: auto        # libvips when found on the PATH, else GD; "vips" requires it; "gd", the default
    vips_binary: ~         # the path of vips, with vipsheader beside it; ~, searched on the PATH
```

`VipsImageProcessor` rend avec libvips par ses outils en ligne de commande, `vips` et `vipsheader`, selon les mêmes
étapes que GD : libvips lit une image par tuiles au lieu de la décoder en entier, et une grande photo prend une
fraction de la mémoire. Chaque étape est un recadrage (`extract_area`), une mise à l'échelle (`resize`) et un placement
sur un canevas (`embed`), sur des fichiers au format natif de libvips dans un répertoire temporaire privé, retirés
ensuite ; le résultat est enregistré à la qualité du format, sans métadonnées ([ce qui est réécrit](#métadonnées-des-rendus)). Seule une image
JPEG, PNG, GIF, WebP ou AVIF qui respecte `max_pixels`, elle-même et chaque canevas que dessine son format, atteint libvips, pour qu'aucun de ses autres lecteurs ne lise un
téléversement ; chaque outil tourne sans shell, avec `VIPS_BLOCK_UNTRUSTED`, une minute au plus. Avec `processor: vips`
et aucun `vips` trouvé, le traitement échoue à sa première utilisation avec `InvalidMedia`.

## Orientation

Un téléphone garde une photo telle que son capteur l'a lue et note comment il était tenu. Un rendu est l'image droite :
son format, son recadrage et le point focal se comptent tous sur cette image, jamais sur les pixels tels que le fichier
les garde.

| Type | Où l'orientation est lue |
|---|---|
| JPEG, PNG, WebP | l'étiquette `Orientation` de son EXIF, de 1 à 8 ; toute autre valeur vaut une image droite |
| AVIF | les propriétés `irot` et `imir` de son image principale ; l'orientation de son EXIF n'est pas appliquée, comme le format le demande |

Les photos gardées par une version antérieure à 0.8.0 sont corrigées par une commande : voyez [Les photos gardées
couchées](library.md#les-photos-gardées-couchées).

## Métadonnées des rendus

Un rendu ne porte aucune métadonnée de l'original : l'EXIF, sa position GPS et le numéro de série de l'appareil, le XMP
et l'IPTC de l'original, et les commentaires sont tous écartés, par GD, par libvips (`strip`) et par `cwebp` et
`avifenc`.

Une propriété est réécrite. Quand `phil/creation-disclosure` est installé et qu'un média déclare comment il a été
fait — `Media::disclose()` —, chacun de ses rendus porte ce type de source numérique dans son XMP,
`Iptc4xmpExt:DigitalSourceType`, et rien d'autre :

```xml
<rdf:Description rdf:about=""
    xmlns:Iptc4xmpExt="http://iptc.org/std/Iptc4xmpExt/2008-02-29/"
    Iptc4xmpExt:DigitalSourceType="http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia"/>
```

La raison est le marquage des médias générés et retouchés : l'article 50(2) du règlement de l'Union européenne sur
l'intelligence artificielle demande au fournisseur d'un système génératif de marquer ses images synthétiques dans un
format lisible par machine, et un marquage que la première vignette retire ne marque rien. Le type déclaré est celui
qui est écrit ; un type retiré est écrit comme son remplaçant ; un média qui ne déclare rien, ou qui ne déclare qu'une
`AiDisclosure` par `license()`, ne reçoit aucune métadonnée.

| Type de fichier | Où va le paquet |
|---|---|
| JPEG | Un segment `APP1` après l'en-tête `JFIF` ; les autres segments `APP1`, `APP13` et les commentaires retirés ; le profil ICC gardé |
| PNG | Un bloc `iTXt` non compressé de mot-clé `XML:com.adobe.xmp` après `IHDR` ; `eXIf`, `tIME` et les autres blocs de texte retirés |
| WebP | Un bloc `XMP` dans le format étendu (`VP8X`), que reçoit une image simple avec perte ou sans perte ; les blocs `EXIF` retirés |
| AVIF | Un élément de métadonnées de type `application/rdf+xml` qui décrit l'image principale, comme HEIF porte le XMP |

Le paquet est écrit après l'encodage, en PHP, quel que soit le traitement d'images, et pèse environ 400 octets. Un
fichier dont l'écrivain ne lit pas la structure est gardé tel qu'il a été rendu, sans la propriété et sans échec : une
image AVIF dont une boîte est dimensionnée jusqu'à la fin du fichier, ou dont les étendues n'ont pas de champ de
décalage, ce que n'écrivent ni `avifenc`, ni libvips, ni GD. Les minuscules aperçus de `placeholder` restent sans
métadonnées : ce sont des substituts flous insérés dans la page, pas l'image.

L'activer demande d'installer `phil/creation-disclosure` : le bundle câble alors `CreationDisclosureSourceType` derrière
le port `DeclaredSourceType` ([points d'extension](extension-points.md#declaredsourcetype)). Un rendu marqué d'un type
est gardé sous une clé à lui, de sorte que déclarer un type, ou le changer, produit de nouveau le rendu des formats à
leur prochaine requête ; les rendus faits avant restent en stockage jusqu'à ce que la prochaine version ou le prochain
point focal du média les supprime.

### Fouille de données

La réserve de la fouille de textes et de données d'un média, article 4 de la directive européenne 2019/790, rejoint le
type de source dans le même paquet quand l'application met un service derrière le port `DeclaredDataMining`
([points d'extension](extension-points.md#declareddatamining)) : la propriété IPTC « Data Mining », `plus:DataMining`,
l'adresse d'un terme du vocabulaire PLUS, et, quand elles sont données, les « Other Constraints »,
`plus:OtherConstraints`, une alternative de langue en `x-default` :

```xml
<rdf:Description rdf:about=""
    xmlns:Iptc4xmpExt="http://iptc.org/std/Iptc4xmpExt/2008-02-29/"
    xmlns:plus="http://ns.useplus.org/ldf/xmp/1.0/"
    Iptc4xmpExt:DigitalSourceType="http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia">
  <plus:DataMining>http://ns.useplus.org/ldf/vocab/DMI-PROHIBITED-SEECONSTRAINT</plus:DataMining>
  <plus:OtherConstraints><rdf:Alt><rdf:li xml:lang="x-default">Ask first.</rdf:li></rdf:Alt></plus:OtherConstraints>
</rdf:Description>
```

Un média qui réserve sa fouille sans déclarer comment il a été fait porte la réserve seule. L'original public porte le
même paquet. Les contraintes sont écrites jusqu'à 4 000 caractères, ceux que garde `phil/licensing-bundle`, sans les
caractères que XML ne peut pas contenir. Déclarer une réserve, ou la changer, produit de nouveau le rendu comme un type
de source ; un média qui n'a qu'un type de source garde la clé qu'il avait.

## URL signées

```twig
{{ media_url(media) }}                       {# the file itself #}
{{ media_url(media, 'thumbnail') }}          {# WebP #}
{{ media_url(media, 'thumbnail', 'avif') }}
{{ media_url(media, 'thumbnail', 'avif', 480) }}   {# one of the format's narrower widths #}
{{ media_url(media, 'original', 'webp') }}         {# the file itself, converted #}
```

| Route | Chemin |
|---|---|
| `phil_media_original` | `/{id}/{version}/original` |
| `phil_media_format` | `/{id}/{version}/{format}.{type}` |
| `phil_media_format_width` | `/{id}/{version}/{format}@{width}.{type}` |

Une URL porte une signature HMAC-SHA256, sous une clé dérivée du secret par HKDF-SHA256 sous
`phil_media.url_signature`, de son chemin et, avec `url_ttl`, du moment où elle expire. Ce moment est
arrondi vers le haut à un palier, un dixième de `url_ttl` et une heure au plus : chaque page rendue pendant un même
palier donne la même URL, qu'un navigateur ou un CDN peut alors garder, et une URL reste valide de `url_ttl` à
`url_ttl` plus un palier. `MediaController` répond `404` à une URL qui n'est pas signée, qui a été signée avec un autre
secret, qui a expiré, qui nomme une ancienne version ou un média inconnu, ou qui demande un format non déclaré :
personne n'atteint un fichier que l'application n'a pas donné.

Le paramètre `r` termine l'adresse d'un format, jamais celle du fichier lui-même. Il change avec le format et avec le
point focal, pour qu'un navigateur demande la nouvelle image ; il n'est pas signé, et le serveur l'ignore : les adresses
déjà données marchent encore. L'adresse donnée par Symfony UX Image suit le format, pas le point focal. Videz le cache
des pages HTML après avoir changé un format, pour que les nouvelles adresses servent.

Puisque la version est dans le chemin, une réponse est gardée : elle est envoyée avec
`Cache-Control: public, max-age=31536000, immutable, s-maxage=0` et un `ETag` de son chemin, de son point focal et du
type de source déclaré, de l'empreinte du format ou, pour le fichier lui-même, du type sous lequel il est servi, si bien
qu'un navigateur la garde un an. Une URL qui expire n'est gardée que jusqu'à son expiration : son `max-age` est le
nombre de secondes qui lui restent, et `must-revalidate` interdit à un cache de la servir périmée après ce moment, entre
autres sur une erreur de l'origine (RFC 9111, 5.2.2.2). Un cache placé devant l'application doit respecter les
directives : le `HttpCache` de Symfony le fait.

Un cache partagé (un CDN, le `HttpCache` de Symfony) garde le fichier, mais redemande chaque fois à l'application, avec
l'`ETag` (`s-maxage=0`, qui emporte `proxy-revalidate`, RFC 9111, 5.2.2.10). L'application répond `304` après avoir
vérifié la signature, le format et le média, sans lire le fichier, ou `404` quand l'un d'eux n'est plus là : un média
supprimé, remplacé ou mis à la corbeille est coupé aussitôt de toutes ses URL, formats, largeurs et URL qui expirent
compris, au lieu d'être servi un an par le cache. Un navigateur qui a déjà téléchargé le fichier garde sa copie.
L'expiration d'une URL est lue telle que le signataire l'écrit, des chiffres sans signe ni zéro de tête : `+17` ou
`017` est un `404`, pas une autre URL de la même signature.

Le fichier lui-même est servi sous le nom sous lequel il a été envoyé, dans `filename*`, avec son slug ASCII dans
`filename` pour les navigateurs qui ignorent `filename*`, tels que les écrit `HeaderUtils::makeDisposition()`. Un
navigateur ne le montre que si son type n'exécute aucun script sur l'origine du site : AVIF, GIF, JPEG, PNG, WebP, PDF,
et l'audio et la vidéo des navigateurs, listés dans `MediaController::INLINE_TYPES`. Un autre nom du même type, comme
`audio/x-wav`, part sous son nom usuel, `audio/wav`. Tout autre fichier, dont une page HTML, est envoyé en
`application/octet-stream` avec `Content-Disposition: attachment`, pour qu'il soit téléchargé. Chaque réponse porte
`X-Content-Type-Options: nosniff`, et chacune sauf un PDF porte `Content-Security-Policy: sandbox`, que la visionneuse
PDF d'un navigateur n'ouvre pas.

L'audio, la vidéo, les PDF et les autres fichiers sont lus en flux, jamais gardés en entier en mémoire, et un morceau
demandé par `Range` reçoit un `206` : un lecteur avance donc dans une piste sans la redemander en entier. `If-Range` est
comparé à l'`ETag` ; un morceau après la fin du fichier est un `416` ; plusieurs morceaux à la fois reçoivent le fichier
entier. Un proxy ou un CDN placé devant l'application doit laisser passer `Range`. Le `HttpCache` de Symfony ne garde
aucune réponse en flux : il redemande ces fichiers à chaque fois.

Une image SVG est servie en `image/svg+xml` quand la médiathèque purifie les images SVG (`phil/svg-sanitizer` installé
et `svg.purify` activé, comme il l'est par défaut), pour qu'un logo ou une illustration s'affiche dans un `<img>`. Elle
est purifiée de nouveau la première fois qu'elle est servie, si bien qu'une image gardée avant l'activation du
purificateur est servie aussi sûrement que les autres, et le résultat est gardé à côté des formats de sa version,
`formats/{id}/{version}/purified.svg`, puis relu : une illustration de quelques milliers de tracés prend une fraction de
seconde à purifier, une seule fois. Une image que le purificateur refuse répond `404`. Elle est envoyée avec
`Content-Disposition: attachment` et le bac à sable : dans un `<img>`, un navigateur n'exécute jamais un script d'une
image SVG et ne charge pas ce qu'elle référence, et la pièce jointe est ignorée ; ouvert directement, le fichier est
enregistré, non affiché comme une page du site. Sans purificateur, une image SVG est une pièce jointe
`application/octet-stream` comme tout autre fichier.

### Sous la politique « contenu d'usager »

Quand `phil/browser-security-bundle` est activé, sa politique « contenu d'usager » décide à la place, pour le fichier
lui-même et pour ses formats. Les types qu'elle affiche dans le navigateur (par défaut les images matricielles, l'audio
et la vidéo des navigateurs, et le texte brut) sont affichés ; tout autre fichier, un PDF compris sauf si la politique
le liste, est envoyé en `application/octet-stream` et téléchargé. Une image SVG purifiée garde `image/svg+xml`, en pièce
jointe : la politique n'affiche jamais un SVG dans le navigateur. Chaque réponse porte les en-têtes de la politique :
sa propre `Content-Security-Policy`, `default-src 'none'; …; sandbox` par défaut, `X-Content-Type-Options: nosniff`, la
disposition avec le nom envoyé, `Cross-Origin-Resource-Policy`, `Referrer-Policy: no-referrer`,
`X-Permitted-Cross-Domain-Policies: none` et `X-Frame-Options: DENY`. Les en-têtes de cache restent ceux ci-dessus. La
politique se configure sous `phil_browser_security.user_content` ; rien n'est à configurer dans ce bundle.

## schema.org

`media_schema(media)` donne le média sous forme de données schema.org (un `ImageObject` pour une image, un
`MediaObject` sinon), construites par `MediaSchema` :

| Propriété | Valeur |
|---|---|
| `contentUrl` | l'URL signée de l'original, absolue |
| `name`, `description`, `creditText` | le titre (sinon le nom du fichier), le texte de remplacement, le crédit |
| `license` | `https://spdx.org/licenses/<id>` ; absente quand tous les droits sont réservés |
| `encodingFormat`, `width`, `height`, `dateModified` | le type de média, les dimensions, la dernière modification |
| `digitalSourceType` | le code IPTC de la divulgation de l'IA : `trainedAlgorithmicMedia` quand le média est généré, `compositeWithTrainedAlgorithmicMedia` quand il est assisté ; absente sinon |

```twig
<script type="application/ld+json">{{ media_schema(media)|json_encode(constant('JSON_UNESCAPED_SLASHES') b-or constant('JSON_HEX_TAG'))|raw }}</script>
```
