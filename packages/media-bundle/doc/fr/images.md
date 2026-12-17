<!-- phil-dev source-sha256=4abf3cddcd5d2d71843af11a8137178b7beaff81a5ce2ea5724715d952554309 -->
# Images adaptatives

Avec `symfony/ux-twig-component`, le bundle enregistre deux composants Twig qui affichent un média dans un format,
dimensionné avant que l'image n'arrive et offert aux largeurs plus étroites du format.

## `Img`

```twig
<twig:PhilMedia:Img :media="post.cover" format="card" sizes="(min-width: 60em) 50vw, 100vw" class="cover"/>
```

```html
<img src="/media/…/card.webp?signature=…"
     srcset="/media/…/card@320.webp?signature=… 320w, /media/…/card.webp?signature=… 640w" sizes="(min-width: 60em) 50vw, 100vw"
     width="640" height="427" alt="People dancing under paper lanterns" loading="lazy" decoding="async" class="cover">
```

| Propriété | Par défaut | |
|---|---|---|
| `media` | — | Un `Media`, un `MediaId` (ce que contient une colonne `phil_media`) ou le texte de l'identifiant |
| `format` | `original` | Un format déclaré, ou le fichier lui-même converti |
| `type` | `webp` | `webp`, `avif`, `jpeg` ou `png` |
| `alt` | le texte de remplacement du média | `''` pour une image décorative |
| `sizes` | aucun | Affiché avec le `srcset` |
| `priority` | `false` | `true` pour l'image principale au-dessus de la ligne de flottaison ; voir [Priorité](#priorité) |
| `loading` | `lazy`, `eager` avec `priority` | `lazy` ou `eager` |
| `decoding` | `async`, aucun avec `priority` | `async`, `sync` ou `auto` |
| `placeholder` | `true` | `false` pour laisser de côté l'aperçu minuscule du média |

Tout autre attribut, `class` ci-dessus, est affiché sur l'`<img>` tel quel. Un `data-controller` propre au composant est
gardé à côté du contrôleur `placeholder` du bundle.

## `Picture`

```twig
<twig:PhilMedia:Picture :media="post.cover" format="card" sizes="100vw"/>
```

```html
<picture>
    <source type="image/avif" srcset="…/card@320.avif?… 320w, …/card.avif?… 640w" sizes="100vw">
    <source type="image/webp" srcset="…/card@320.webp?… 320w, …/card.webp?… 640w" sizes="100vw">
    <img src="…/card.jpeg?…" srcset="…" sizes="100vw" width="640" height="427" alt="…" loading="lazy" decoding="async">
</picture>
```

Les `<source>` offrent les `types`, `['avif', 'webp']` par défaut, dans l'ordre ; l'`<img>` se replie sur le PNG pour un
original qui peut être transparent (PNG, GIF, WebP, AVIF), et sur le JPEG sinon. Les autres propriétés sont celles
d'`Img`.

## Priorité

```twig
<twig:PhilMedia:Picture :media="page.hero" format="hero" sizes="100vw" priority/>
```

L'image qu'un visiteur voit en premier, au-dessus de la ligne de flottaison, est celle que le navigateur doit récupérer
en premier. Avec `priority`, l'`<img>` est chargée sans délai et récupérée avant les autres, et son décodage est laissé
au navigateur :

```html
<img src="…/hero.jpeg?…" … loading="eager" fetchpriority="high">
```

Avec `symfony/web-link`, l'image est aussi préchargée : la réponse porte
`Link: <…/hero.avif?…>; rel="preload"; as="image"; fetchpriority="high"`, avec `imagesrcset` et `imagesizes` quand
l'image a un `srcset`, et le `type` de la première `<source>` d'un `Picture`, celle que prend un navigateur qui lit
l'AVIF. Le serveur Web peut envoyer cet en-tête plus tôt, en `103 Early Hints`. Un `loading` ou un `decoding` donné à
côté de `priority` l'emporte sur lui. Donnez `priority` à une image par page, deux au plus : une image récupérée en
premier retarde les autres.

## Ce qui est affiché

`ResponsiveImages` calcule, sans rien rendre, la taille que le format donne à l'original (ses transformations
appliquées à la taille et au point focal de l'original par `ImageFormat::apply()`), et liste dans le `srcset` les
largeurs plus étroites du format qui sont plus petites que cette taille, puis le format lui-même. Un format sans largeur
plus étroite n'a pas de `srcset`. Les URL sont celles de `media_url()`, signées et expirant selon la configuration, et
les fichiers sont rendus quand un navigateur les demande pour la première fois.

Un média qui ne peut pas être rendu (un PDF, un SVG, une image dont la taille est inconnue) est affiché comme son
fichier, sans taille ni `srcset`, et un `Picture` n'a alors aucune `<source>`. Une image SVG purifiée s'y affiche comme
une image : voir [Formats et URL](formats.md#url-signées). Un média qui n'existe plus n'affiche rien : un enregistrement dont la colonne a été laissée avec `keep` ne casse pas sa page.

## Aperçus

```yaml
phil_media:
    placeholder:
        enabled: true
        width: 16      # the box the preview fits in, 4 to 64 pixels
        quality: 40
```

Avec `placeholder` actif, chaque version d'une image JPEG, PNG, GIF, WebP ou AVIF reçoit un aperçu minuscule : l'image
entière tenue dans une boîte de `width` pixels, encodée en WebP par le traitement d'images, et gardée sur le média comme
une URL `data:` de 4 096 caractères au plus, quelques centaines en pratique. Il est calculé une fois, quand le fichier
est téléversé ou remplacé ; une nouvelle version le vide et le calcule de nouveau. Une image qui ne peut pas être
rendue, ou dont l'aperçu sort plus grand, n'en a pas, et son téléversement réussit quand même.

Les médias gardés avant l'activation de l'option reçoivent le leur de la commande, jamais d'une page :

```sh
bin/console phil:media:placeholders              # every image without a preview
bin/console phil:media:placeholders --limit=500  # at most 500 in this run
bin/console phil:media:placeholders --dry-run    # how many are missing
```

Elle lit la médiathèque collection par collection, une page de 100 à la fois, et donne un aperçu à chaque image JPEG,
PNG, GIF, WebP ou AVIF de taille connue qui n'en a pas, par `MediaLibrary::placeholder($media)` ; une image qui ne peut
pas être rendue est comptée et laissée sans aperçu. Relancée, elle ne rend que ce qui manque encore : une grande
médiathèque peut donc être remplie en plusieurs passes. Elle échoue quand les aperçus sont désactivés.

Les composants `Img` et `Picture` confient l'aperçu au contrôleur Stimulus `placeholder` du bundle, avec le point focal,
et n'écrivent aucun attribut `style` :

```html
<img src="…/card.webp?…" width="640" height="427" alt="…" loading="lazy" decoding="async"
     data-controller="phil--media-bundle--placeholder"
     data-phil--media-bundle--placeholder-src-value="data:image/webp;base64,UklGR…"
     data-phil--media-bundle--placeholder-position-value="30% 40%">
```

Le contrôleur peint l'aperçu derrière l'image par le CSSOM (il couvre la boîte de l'image, centré sur le point focal),
et le retire une fois l'image chargée ou en échec ; une image déjà dans le cache est laissée telle quelle. La
`Content-Security-Policy` par défaut de `phil/browser-security-bundle`, dont `style-src` refuse les styles en ligne, le
permet, là où un attribut `style` serait retiré. Le contrôleur ne peint qu'une image WebP, AVIF, JPEG ou PNG en ligne
en base 64, de 4 096 caractères au plus, à une position en pourcentages entiers ; toute autre valeur est ignorée. Sans
JavaScript, la page montre les images à mesure qu'elles arrivent. `:placeholder="false"` laisse l'aperçu de côté.

## Symfony UX Image

Quand `symfony/ux-image` est installé et son bundle inscrit, la médiathèque est l'un de ses fournisseurs. Choisissez-la
dans la configuration :

```yaml
# config/packages/ux_image.yaml
ux_image:
    provider: 'phil-media://default'
    formats: [avif, webp, jpeg]
```

Donnez ensuite `media_source()` comme source d'une image : le média et le format où il est rendu.

```twig
{{ ux_picture(media_source(post.cover, 'card'), post.cover.alt, {width: 640, height: 427}) }}
{{ ux_image_url(media_source(post.cover, 'card'), {width: 320, format: 'avif'}) }}
```

`media_source(media, format)` vaut `{id}/{version}/{format}`, `original` par défaut. Elle n'est donnée que pour une
image JPEG, PNG, GIF, WebP ou AVIF, et lève `InvalidMedia` pour tout autre média ou pour un nom qui n'est pas un nom de
format. La version en fait partie : un nouveau fichier reçoit de nouvelles URL.

Le fournisseur `phil-media` change chaque URL que Symfony UX Image demande en une URL signée de `media_url()`, qui expire
avec `url_ttl` comme les autres :

- **Largeur :** la largeur demandée est ramenée à la plus étroite des `widths` du format qui soit au moins aussi large.
  Quand aucune ne l'est assez, c'est le format lui-même qui est servi. Une page ne choisit jamais une taille que
  l'application n'a pas déclarée : personne ne fait rendre au serveur une image à mille tailles.
- **Hauteur, recadrage, qualité :** le format seul en décide. La hauteur, le `fit` et la `quality` que donne un gabarit
  sont ignorés, et le fournisseur n'accepte aucune `operations`.
- **Type :** celui qui est demandé, WebP, AVIF, JPEG ou PNG, chacun à son URL. Le fournisseur ne choisit jamais un type
  d'après la requête : `ux_picture()` écrit donc une `<source>` par type de `ux_image.formats`.
- **Erreurs :** une source qui n'est pas celle de `media_source()`, ou un format qui n'est pas déclaré, lève
  l'`InvalidArgumentException` de Symfony UX Image au rendu de la page. Une URL non signée, ou expirée, répond toujours
  `404`, ce qui ne dit pas si le média existe.

Les candidats d'un `srcset` portent les largeurs que demande Symfony UX Image, alors que le fichier servi est la largeur
déclarée égale ou supérieure à chacune. Quand un format ne déclare aucune largeur assez grande, plusieurs candidats
pointent vers le même fichier : déclarez des `widths` qui suivent les mises en page.

Les composants `<twig:ux:image>` et `<twig:ux:picture>` et les fonctions `ux_image()` et `ux_picture()` écrivent
toujours un attribut `style`, qu'une `Content-Security-Policy` dont `style-src` refuse les styles en ligne retire. Les
recettes d'images de `phil/ux-kit-bundle` lisent le même moteur par `ux_image_props()` et gardent leur balisage fait de
classes ; employer directement les composants de Symfony demande `style-src-attr 'unsafe-inline'`. Les composants
`Img` et `Picture` du bundle n'ont besoin de rien de cela.

`symfony/ux-image` est expérimental : son API peut changer d'une version mineure à l'autre.
