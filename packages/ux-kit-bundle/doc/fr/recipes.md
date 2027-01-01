<!-- phil-dev source-sha256=5ae60e052cd9f981b88dd9df029087fab63ba1d11f1289ddb00836706cea6282 -->
# Recettes

Chaque recette a son propre README, avec des exemples, dans son dossier ; cette page rassemble leurs props. Chaque
composant prend aussi d'autres attributs, écrits sur son élément racine, une `class` s'ajoutant à la sienne. Le
`component.json` à côté de chaque README donne le reste : variantes, accessibilité, états, cas limites, tests et défauts
connus.

## Logo

`<twig:Logo>` : un `span`, ou un `a` avec `href`, de classe `isLogo`, qui contient une `Picture` de la recette
`image`, dont il dépend.

| Prop | Par défaut | |
|---|---|---|
| `src` | requis | L'image là où ni l'AVIF ni le WebP n'est lu, PNG ou SVG |
| `alt` | requis | Le nom qu'écrit le logo ; vide seulement quand le nom est écrit à côté |
| `webp` | `null` | Une source WebP, une URL ou un tableau de densités, offerte après l'AVIF |
| `avif` | `null` | Une source AVIF, une URL ou un tableau de densités, offerte d'abord |
| `srcset` | `null` | Les densités du repli, telles que HTML les écrit ou en tableau |
| `dark` | `null` | Le logo d'un système sombre, une URL ou un tableau de densités, offert là où `prefers-color-scheme` est sombre |
| `still` | `null` | Le logo fixe d'un logo animé, une URL ou un tableau de densités, offert là où le mouvement est réduit |
| `forced` | `null` | Le logo dessiné pour les couleurs forcées, une URL ou un tableau de densités, offert d'abord là où `forced-colors` est actif |
| `priority` | `false` | L'image principale de la page, préchargée par WebLink et demandée en premier, comme pour `Picture` |
| `layout`, `aspect`, `fit`, `position` | `null` | La disposition, le rapport, l'ajustement et le recadrage de l'image, comme pour `Image` |
| `theme` | `null` | Remplace `{theme}` dans chaque URL |
| `locale` | `null` | Remplace `{locale}` dans chaque URL |
| `href` | `null` | Un lien autour du logo |
| `width`, `height` | `null` | La taille de l'image, pour réserver sa place |
| `loading` | `eager` | `eager` au-dessus de la ligne de flottaison, `lazy` en dessous |

L'`img` prend la hauteur d'`isLogo` ; une URL refusée est laissée de côté comme dans `Picture`.

## AnimatedHeadline

`<twig:AnimatedHeadline>` : un titre de classe `isHeadline`, contrôleur `animated-headline`.

| Prop | Par défaut | |
|---|---|---|
| `words` | requis | Le mot, ou la liste des mots à jouer |
| `text` | `null` | Un texte fixe avant les mots |
| `suffix` | `null` | Un texte fixe après les mots |
| `level` | `1` | Le niveau du titre, tenu entre 1 et 6 |
| `label` | `null` | Ce que lisent les lecteurs d'écran à la place du texte, des mots et du suffixe |
| `separator` | `', '` | Ce qui joint les mots dans ce que lisent les lecteurs d'écran |
| `pause` | `2500` | Les millisecondes pendant lesquelles un mot se repose |
| `duration` | `600` | Les millisecondes que prend le découpage pour se fermer, autant pour s'ouvrir |
| `loop` | `false` | Si plusieurs mots tournent en boucle, avec un bouton de pause et de lecture, au lieu d'être joués une fois |
| `pauseLabel` | `null` | Le texte du bouton pendant que les mots tournent ; `animated_headline.pause` quand il est nul |
| `playLabel` | `null` | Le texte du bouton une fois en pause ; `animated_headline.play` quand il est nul |

Avec `loop` et plus d'un mot, le titre contient, après les mots, un `<button type="button">` de classe
`isRevealToggle`, `hidden` jusqu'à ce que le contrôleur l'affiche, et n'est nommé par `aria-labelledby` que par sa
copie visuellement cachée. Sans `loop`, ou avec un seul mot, il n'y a pas de bouton et `loop-value` vaut `false`.

Le contrôleur `animated-headline` :

| Nature | Nom | |
|---|---|---|
| Valeur | `pause`, `duration`, `loop`, `pauseLabel`, `playLabel` | Tirées des props |
| Cible | `reveal` | Le découpage autour des mots empilés |
| Cible | `word` | Chaque mot, dans l'ordre |
| Cible | `toggle` | Le bouton de pause et de lecture |
| Action | `toggle` | Met la boucle en pause, ou la relance |

Il ajoute `isRevealing` au découpage, pose `--phil-reveal-size` pour le fermer jusqu'à son curseur puis l'ouvrir sur
le mot suivant, déplace `isCurrent`, et ajoute `isPulsing` pendant qu'un mot se repose. Un seul mot est ouvert une fois,
puis le contrôleur lâche prise : le découpage revient à sa largeur naturelle. Plusieurs mots sont joués une fois,
jusqu'au mot marqué `isCurrent` par le serveur ; `timing()` raccourcit les repos et les mouvements pour que le déroulé,
entrée comprise, se termine dans `BUDGET` (4800 ms), sous les cinq secondes des WCAG 2.2.2. Avec `loop`, les durées
sont gardées, les mots tournent, et le bouton est affiché, son texte passant d'un libellé à l'autre.

La boucle se retient, le mot courant tout ouvert, pendant que le titre est survolé (`mouseenter`, `mouseleave`), garde
le focus (`focusin`, `focusout` qui le quitte), est mis en pause par le bouton, ou que le document est caché
(`visibilitychange`) ; elle reprend dès que plus rien ne la retient, et appuyer sur la lecture lâche aussitôt le
pointeur et le focus. Chaque mouvement se termine sur le `transitionend` du découpage, ou après `duration` quand
l'événement ne vient jamais. Il ne fait rien sous `prefers-reduced-motion`, s'arrête quand le lecteur active la
préférence, démarre quand elle est désactivée, mesure de nouveau le mot au redimensionnement, et retire ses écouteurs
et sa minuterie à la déconnexion.

## Illustration

`<twig:Illustration>` : une `figure` qui contient une `picture` quand la candidate choisie a une source WebP, une `img`
sinon.

| Prop | Par défaut | |
|---|---|---|
| `candidates` | requis | Une URL, ou une liste d'URL et de tableaux de `src`, `webp`, `alt`, `width`, `height` |
| `alt` | requis | Le texte de remplacement d'une candidate qui n'en a pas ; vide pour une image décorative |
| `seed` | `null` | La candidate est le germe modulo leur nombre ; `null` en tire une au hasard |
| `caption` | `null` | Un `figcaption` |
| `loading` | `lazy` | `lazy` sous la ligne de flottaison, `eager` au-dessus |
| `sizes` | `null` | Le `sizes` d'une source adaptative |

Aucune candidate ne produit rien.

## Image

La recette `image` contient deux composants, sous les noms de props de Symfony UX Image, et le contrôleur Stimulus
`image-preview`, qui peint un aperçu flou seulement quand on en donne un ; aucun style en ligne. Elle appelle
`image_origin()` et `image_check()` du bundle de `phil/ux-kit-bundle` et `preload()` de Symfony WebLink, et demande les
deux paquets et le StimulusBundle.

`<twig:Image>` : une `img` dans une `figure` avec sa `caption`, son crédit, sa licence, sa création
et sa description.

| Prop | Par défaut | |
|---|---|---|
| `src` | requis | L'URL de l'image |
| `alt` | requis | Ce que l'image montre ; vide pour une image décorative |
| `width`, `height` | requis | La taille de l'image : sa place est réservée à son rapport avant qu'elle se charge |
| `srcset` | `null` | Les candidates telles que HTML les écrit, ou un tableau de densités (`2x`), ou de largeurs avec `sizes` (`480w`), vers des URL |
| `sizes` | `null` | Écrit avec un `srcset`, après `auto,` tant que l'image se charge en différé ; calculé d'après la disposition quand il est nul |
| `layout` | `null` | `fixed`, à sa largeur (tableaux lus comme densités) ; `constrained`, jamais plus large que sa largeur, `sizes` `(min-width: <width>px) <width>px, 100vw` ; `full-width`, sur toute la largeur de son conteneur, `sizes` `100vw` ; aucune : l'image rétrécit avec son conteneur, `sizes` tel que donné |
| `aspect` | `null` | Le rapport de sa boîte : `16/9`, `4/3`, `3/2`, `1/1`, `21/9`, `3/4`, `2/3`, `9/16`, ou `custom`, lu dans `--phil-image-ratio`, qu'une classe du site pose |
| `fit` | `null` | `cover`, par défaut avec un rapport, ou `contain` |
| `position` | `null` | Où elle est rognée : `center`, `top`, `bottom`, `left` ou `right` |
| `priority` | `false` | L'image principale au-dessus de la ligne de flottaison : `loading="eager"`, `fetchpriority="high"`, aucun `decoding`, préchargée |
| `preload` | `null` | Si l'image est préchargée par Symfony WebLink, dans un en-tête `Link` ; avec `priority` quand il est nul |
| `loading` | `null` | `lazy` ou `eager`, qui l'emporte sur `priority` ; `lazy` quand il est nul sans `priority` |
| `decoding` | `null` | `async`, `sync` ou `auto`, qui l'emporte sur `priority` ; `async` quand il est nul sans `priority` |
| `caption` | `null` | Une `figcaption`, échappée : l'image est alors dans une `figure`, décorative ou non |
| `captionPosition` | `'below'` | `below`, sous l'image, ou `overlay`, sur son pied, sur un voile assez sombre pour un texte clair, la `figure` de classe `hasOverlayCaption` |
| `credit` | `null` | Qui a fait l'image, tel que le site l'écrit, dans un `small` sous la légende |
| `license`, `licenseHref` | `null` | Le nom de la licence, dans un `small`, lié à son adresse avec `rel="license"` |
| `creation` | `null` | Un code du vocabulaire IPTC Digital Source Type, ou une énumération dont la valeur en est un, dit dans un `small` marqué `data-digital-source-type` |
| `creationLabel` | `null` | Les mots qui disent la création ; `image.creation.` et le code quand il est nul, le nom du vocabulaire |
| `deferred` | `false` | Une image loin sous la ligne de flottaison, demandée après les autres : `fetchpriority="low"` ; `priority` l'emporte |
| `placeholder` | `null` | La couleur de sa boîte pendant le chargement, une teinte discrète des jetons : `neutral`, `brand`, `red`, `green`, `amber`, `blue`, `violet` (`hasPlaceholderBlue`…), ou `custom`, lue dans `--phil-image-placeholder` (`hasPlaceholder`) |
| `preview` | `null` | Une toute petite version de l'image, en ligne en base 64 (PNG, JPEG, GIF, WebP ou AVIF), peinte floue derrière elle pendant son chargement par le contrôleur `image-preview` (`hasPreview`) ; toute autre valeur laissée de côté |
| `description` | `null` | Une description longue, échappée, dans un `details` après l'image, dont le texte décrit l'image par `aria-describedby` |
| `descriptionLabel` | `null` | Les mots du `summary` de la description ; `image.description` quand il est nul |
| `frame` | `null` | Un cadre des jetons, des mots séparés par des espaces : `rounded` (`hasRounded`), `framed` (`hasFramed`), `raised` (`hasRaised`), ou `token` (`hasToken`), un disque carré dans un anneau pour un pion ou un avatar ; un mot inconnu laissé de côté |
| `pixelated` | `false` | Du pixel art, agrandi sans flouter ses pixels (`hasPixelated`) |
| `transition` | `null` | Son nom dans une transition de vue, un identifiant CSS unique dans la page, écrit dans `data-transition` avec `hasTransition`, que phil-ux lit dans `view-transition-name` ; toute autre valeur, `none`, `auto` ou `match-element` laissée de côté |

`<twig:Picture>` : une `picture` dont les éléments `source`, dans l'ordre donné, précèdent une `Image` qui porte le
repli ; l'`Image` seule quand il ne reste aucune source ; dans une `figure` avec sa `caption`.

| Prop | Par défaut | |
|---|---|---|
| Les props d'`Image` | | Portées par l'`img` de repli ; `sizes` sert aussi les sources qui n'en ont pas |
| `sources` | `[]` | Chacune `{type, srcset, sizes, media, width, height}` : `type` un type `image/*` ou absent, `srcset` comme pour `Image`, `media` et la taille de son recadrage pour la direction artistique |
| `dark` | `null` | Offerte là où `prefers-color-scheme` est sombre : des candidates comme pour `srcset`, ou des sources `{type, srcset}` |
| `still` | `null` | Offerte là où `prefers-reduced-motion` vaut reduce, en premier : des candidates comme pour `srcset`, ou des sources `{type, srcset}` |
| `forced` | `null` | Offerte là où `forced-colors` est actif, avant toute autre source : des candidates comme pour `srcset`, ou des sources `{type, srcset}` |

Les sources sont écrites dans cet ordre : la variante des couleurs forcées, l'image fixe, la variante sombre, puis
celles qui ont une requête `media`, dans l'ordre de leur première requête, puis les autres ; dans chaque groupe,
l'AVIF, puis le WebP, puis les autres types, puis les sources sans type. Un `media` qui contient `<`, `>`, `{`, `}` ou
`;` laisse sa source de côté ; un `width` ou un `height` qui n'est pas un entier positif est laissé de côté. La
disposition, le rapport, l'ajustement, le recadrage, la couleur d'attente, l'aperçu, le cadre, le pixel art et la
transition de vue sont des classes de phil-ux sur l'`img` (`hasLayoutFixed`, `hasLayoutFullWidth`, `hasRatio16x9`…,
`hasFitCover`, `hasPositionTop`…, `hasPlaceholderBlue`…, `hasPreview`, `hasRounded`…, `hasPixelated`,
`hasTransition`), jamais un style en ligne : la recette fonctionne sous une politique de sécurité du contenu stricte,
que la suite navigateur applique.

Les autres attributs vont à l'`img`, pas à une racine, et seulement `id`, `class` (ajoutée à celles de la recette),
`lang`, `title`, `crossorigin`, `referrerpolicy`, `itemprop`, `draggable`, `data-*` et `aria-*`, écrits avec
`html_attr()` de `twig/html-extra` ; une image décorative laisse aussi de côté `lang`, `title` et `aria-*`, inutiles
sans nom. Une valeur de `loading` ou de `decoding` hors de celles listées revient à la valeur par défaut. Une URL
`javascript:`, `vbscript:` ou `data:` autre que `data:image/` est refusée, quelle que soit sa casse, après des espaces
ou des caractères de contrôle, ou coupée par des tabulations et des sauts de ligne : un `src` refusé ne produit rien, un
`srcset` refusé est laissé de côté en entier, comme une source qui contient une URL refusée, n'a aucune candidate ou a
un autre type qu'`image/*`.

`lang` dit la langue des textes donnés avec l'image, quand ce n'est pas celle de la page : il va à l'`img`, à la
légende, au crédit, à la licence et à la description, pas aux mots des catalogues.

Une adresse d'un autre hôte est refusée à moins que `phil_ux_kit.image.hosts` liste son hôte, lu par `phil/url` : un
chemin relatif, un chemin `data:image/` et l'origine même de la page sont à la page. Une image d'un hôte listé est
demandée avec `referrerpolicy="no-referrer"`, à moins que la page donne une autre politique. Avec `priority`, `Image`
précharge son `src` avec son `srcset` et ses `sizes` ; `Picture` précharge sa première source avec son `type`, et rien
quand une source a une requête `media`, les variantes comprises. Tant que le noyau est en débogage, ou avec
`phil_ux_kit.image.check`, `image_check()` journalise un avertissement pour un texte de remplacement qui est le nom du
fichier, un mot qui dit seulement que c'est une image ou qui commence par le dire, et pour une largeur ou une hauteur
absente.

`image_sources('images/logo')` lit les fichiers d'une image parmi les ressources d'AssetMapper, `logo.avif`,
`logo@2x.avif`, `logo.webp`, `logo.png`…, et donne le `src`, le `srcset`, les `sources`, le `width` et le `height`
d'une `Picture` ; ses options sont `densities`, `widths`, `formats` et `fallbacks`. `image_filters('uploads/hall.jpg',
['hall_480', 'hall_960'])` donne les mêmes props à partir des jeux de filtres de LiipImagine, quand il est installé,
chaque jeu un candidat de sa largeur, ceux d'AVIF et de WebP les sources. `ux_image_props('uploads/hall.jpg', {width:
960, height: 640})` les donne à partir du moteur de Symfony UX Image, son fournisseur, ses préréglages, sa qualité et
ses formats, sans l'attribut `style` de ses propres composants. `picture_props(objet)` les demande au premier service
qui implémente `PicturePropsProvider` et prend l'objet en charge, et ne garde que celles qui décrivent l'image.

`structured` décrit l'image comme un `ImageObject` de schema.org par `phil/structured-data`, quand il est installé :
son adresse absolue, sa taille, sa légende, son crédit, l'adresse de sa licence et sa création, dans le graphe de la
page que rassemble un `NodeCollector`, ou dans un script JSON-LD à elle avant elle, sans nonce.

Les props gardent les noms et le sens de celles de Symfony UX Image, le chargement différé par défaut compris, pour
qu'une page passe de l'un à l'autre en changeant la balise ; la recette ne transforme aucune image.

## Gallery

`<twig:Gallery>` : un `div` de classe `isGallery` qui contient un `ul` nommé par `label`, chaque image une `Picture`
dans son `li`, ou une `Lightbox` ; rien sans image.

| Prop | Par défaut | |
|---|---|---|
| `label` | requis | Le nom de la liste pour les lecteurs d'écran |
| `images` | `[]` | Chacune avec les props d'une `Picture`, `src`, `alt`, `width`, `height` requis, sa `transition`, et `full` pour sa visionneuse |
| `aspect`, `fit` | `null` | Le rapport et l'ajustement de chaque image |
| `sizes` | `null` | La largeur d'une colonne, pour les candidates de largeurs |
| `lightbox` | `false` | Si chaque image s'ouvre dans une `Lightbox` |
| `id` | `null` | L'identifiant de la galerie, dont on tire ceux de ses visionneuses ; `gallery` quand il est nul |
| `openLabel`, `closeLabel` | `null` | Les mots des boutons de chaque visionneuse ; aucun pour le premier, `lightbox.close` pour le second quand il est nul |
| `deferred` | `false` | Une longue galerie : ses figures hors de l'écran sautées par `content-visibility: auto` (`isDeferred`), chaque `li` dimensionné par ses `data-width` et `data-height`, ses images demandées en dernier |
| `placeholder` | `null` | La couleur d'attente de chaque image, comme pour `Image` |
| `descriptionLabel` | `null` | Les mots du résumé de la `description` de chaque image ; `image.description` quand il est nul |
| `layout` | `null` | `carousel` : une rangée qui défile et s'aimante, que le clavier atteint (`hasLayoutCarousel`, `tabindex="0"`), ses marqueurs et ses boutons dessinés par `::scroll-marker` et `::scroll-button()` là où le navigateur les a ; une grille sinon |
| `previousLabel`, `nextLabel` | `null` | Les noms des boutons d'un carrousel, portés par la liste dans `data-previous` et `data-next`, `gallery.previous` et `gallery.next` quand ils sont nuls ; chaque marqueur est nommé par le `data-marker` de son `li`, le texte de remplacement de son image ou son rang |
| `captionPosition` | `'below'` | Où se tient la légende de chaque image, comme pour `Image` ; une visionneuse garde la sienne sous sa vignette |
| `frame`, `pixelated` | `null`, `false` | Le cadre et le pixel art de chaque image, comme pour `Image` ; dans une visionneuse, le cadre sur la vignette seule |

## Lightbox

`<twig:Lightbox>` : un `div` de classe `isLightbox`, contrôleur `lightbox`, qui contient la vignette dans un bouton de
classe `isLightboxTrigger` qui ouvre, par `command="show-modal"` et `commandfor`, un `dialog` de classe
`isLightboxDialog` avec `closedby="closerequest"`, son image entière et son bouton de fermeture `isLightboxClose`.

| Prop | Par défaut | |
|---|---|---|
| `id` | requis | Unique dans la page ; celui du dialogue est `lightbox-<id>` |
| `src`, `alt`, `width`, `height` | requis | La vignette ; `alt` nomme aussi le dialogue, la légende quand il est vide |
| `srcset`, `sizes`, `sources`, `aspect`, `fit`, `position` | | Ceux de la vignette, comme pour `Picture` |
| `full` | `null` | L'image du dialogue, `{src, width, height, srcset, sizes, sources}`, montrée entière, de `sizes` `100vw` à moins d'en avoir ; la vignette quand il est nul |
| `caption`, `credit`, `license`, `licenseHref`, `creation`, `creationLabel` | `null` | Sous la vignette et sous l'image entière |
| `openLabel` | `null` | Des mots lus après le texte de remplacement dans le bouton |
| `closeLabel` | `null` | Ce que les lecteurs d'écran lisent pour le bouton de fermeture ; `lightbox.close` quand il est nul |
| `isLightDismiss` | `false` | Si un clic en dehors ferme aussi le dialogue |
| `deferred`, `placeholder`, `preview` | `false`, `null`, `null` | Ceux de la vignette, comme pour `Image` |
| `description`, `descriptionLabel` | `null` | Une description longue après la vignette, hors de son bouton, qu'elle décrit, et les mots de son `summary`, `image.description` quand il est nul |
| `frame`, `transition` | `null` | Ceux de la vignette, comme pour `Image` ; l'image entière se montre nue |
| `pixelated` | `false` | Du pixel art, la vignette et l'image entière |

## Hotspots

`<twig:Hotspots>` : un `div` de `data-slot` `hotspots` qui contient une `Picture` de la recette `image` et, par-dessus,
un `ul` de `data-slot` `hotspots-list` nommé par `label`, chaque point un `li` de `data-slot` `hotspot` qui contient son
lien ; dans une `figure` avec sa légende, son crédit et sa licence. Une image que la recette `image` refuse ne dessine
rien.

| Prop | Par défaut | |
|---|---|---|
| `src`, `alt`, `width`, `height` | requis | L'image, comme pour `Image` |
| `label` | requis | Le nom de la liste des points pour les lecteurs d'écran |
| `spots` | `[]` | Chacun `{x, y, label, href}` : sa place en pourcentages de la largeur depuis la gauche et de la hauteur depuis le haut, ramenée à 100 au plus, ses mots et son adresse |
| `sources`, `srcset`, `sizes`, `priority`, `placeholder` | | Ceux de l'image, comme pour `Picture` |
| `caption`, `credit`, `license`, `licenseHref` | `null` | Sous l'image, dans une `figure` |
| `frame`, `pixelated` | `null`, `false` | Ceux de l'image, comme pour `Image`, mais jamais `token`, dont le recadrage déplacerait les points |

Chaque point porte les classes `hasHotspotX0` à `hasHotspotX100` et `hasHotspotY0` à `hasHotspotY100`, sa place aux
cinq pour cent près, et `data-x` et `data-y`, sa place exacte, que phil-ux lit par un `attr()` typé là où le navigateur
le fait ; jamais de `style`. Un point sans mots, sans adresse, avec une adresse `javascript:`, `vbscript:` ou `data:`,
ou dont la place n'est pas un nombre à partir de 0, est écarté ; sans point, pas de liste. `id` et `class` vont au `div`.

## Hero

`<twig:Hero>` : un `div` de classe `isHero` qui contient un `div` de classe `isHeroMedia`, sa `Picture` disposée en
`full-width` et qui couvre la boîte, puis un `div` de classe `isHeroContent`, son contenu par-dessus l'image.

| Prop | Par défaut | |
|---|---|---|
| `src`, `alt`, `width`, `height` | requis | L'image, comme pour `Image` ; `alt` vide quand elle ne fait que planter le décor |
| `sources`, `srcset`, `placeholder`, `preview`, `position` | | Ceux de l'image, comme pour `Picture` |
| `sizes` | `null` | `100vw` quand il est nul |
| `priority` | `true` | L'image principale de la page : chargée tout de suite, demandée d'abord, préchargée par WebLink |
| `size` | `'screen'` | `screen` (`hasHeroScreen`), `large` (`hasHeroLarge`) ou `auto` |
| `align` | `'end'` | Où se tient le contenu dans la hauteur : `start` (`hasHeroStart`), `center` (`hasHeroCenter`) ou `end` |

| Bloc | |
|---|---|
| `content` | Ce qui se tient par-dessus l'image, sur son voile |

Une image que la recette `image` refuse laisse le contenu seul. `id` et `class` vont à la racine.

## Video

`<twig:Video>` : une `video` de classe `isVideo` avec `controls`, `playsinline` et `preload="none"`, ses éléments
`source` et `track`, puis un lien vers la première source ; dans une `figure` avec sa transcription, sa légende, son
crédit, sa licence et sa création. Sans source restante, rien n'est dessiné.

| Prop | Par défaut | |
|---|---|---|
| `width`, `height` | requis | La taille de la vidéo, pour réserver sa place |
| `src` | `null` | Une source unique |
| `sources` | `[]` | Chacune `{src, type}`, après `src` ; une source `data:`, un type autre que `video/*` ou un hôte refusé l'écarte |
| `poster` | `null` | L'image montrée jusqu'à la lecture : une adresse que la recette `image` montrerait, ou une `data:image/` |
| `tracks` | `[]` | Chacune `{src, srclang, label, kind, default}`, un fichier WebVTT : `kind` `captions`, par défaut, `subtitles`, `descriptions` ou `chapters` ; `srclang` une étiquette BCP 47, même privée ; une piste donnée deux fois est écrite une seule fois |
| `preload` | `'none'` | `none` ou `metadata` ; toute autre valeur vaut `none` |
| `muted`, `loop` | `false` | Pour un court extrait muet |
| `label` | `null` | Le nom de la vidéo, `aria-label`, quand aucune légende ne la nomme |
| `fallbackLabel` | `null` | Les mots du lien que montre un navigateur qui ne lit aucune vidéo ; `video.download` quand il est nul |
| `caption`, `credit`, `license`, `licenseHref`, `creation`, `creationLabel` | `null` | Comme pour `Image` |
| `transcript` | `null` | Un dévoilement après la vidéo, qui la décrit par `aria-describedby` |
| `transcriptLabel` | `null` | Les mots de son résumé ; `video.transcript` quand il est nul |

Aucune lecture automatique : un attribut `autoplay` est écarté. Ses adresses sont contrôlées comme celles d'une image,
par `image_origin()`. `id` et `class` vont à la `video`.

## Figure

`<twig:Figure>` : un `div` de classe `isFigureGroup` qui contient les images de son contenu, dans une `figure` avec
une légende, un crédit, une licence et une création pour toutes ; le `div` seul sans eux.

| Prop | Par défaut | |
|---|---|---|
| `caption`, `credit`, `license`, `licenseHref`, `creation`, `creationLabel` | `null` | Comme pour `Image`, écrits une fois sous les images |
| `columns` | `null` | `2`, `3` ou `4` colonnes sur tous les écrans (`hasTwoColumns`…) ; autant que le conteneur le permet quand il est nul |

| Bloc | |
|---|---|
| `content` | Les images, chacune une `Image` ou une `Picture` sans légende à elle |

`id`, `class` et `lang` vont au `div` ; `lang` va aussi à la légende, au crédit et à la licence.

## ReactionButton

`<twig:ReactionButton>` : un `<button type="submit">` de classe `isReaction`, avec `aria-pressed` ; ou un `<span>` de
la même classe quand `interactive` est faux. L'émoji et le compteur visible sont cachés aux lecteurs d'écran, qui lisent
le libellé et `countLabel` ; la classe fait une cible de 2.75rem de large et de haut. Aucun compteur n'est écrit à zéro.

| Prop | Par défaut | |
|---|---|---|
| `label` | requis | Le nom de la réaction |
| `emoji` | `null` | L'émoji Unicode |
| `image` | `null` | L'adresse de l'image, quand la réaction n'a pas d'émoji |
| `imageAlt` | `null` | Le texte de remplacement de l'image ; `label` quand il est nul |
| `count` | `null` | Le compteur ; aucun n'est affiché quand il est nul |
| `countLabel` | `null` | Ce que lisent les lecteurs d'écran à la place du compteur |
| `pressed` | `false` | Si cette réaction est celle du lecteur |
| `interactive` | `true` | Un bouton, ou du texte simple |

## ReactionPicker

`<twig:ReactionPicker>` : un `<details>` de classe `isReactionPicker`, contrôleur `phil--reactions-bundle--picker` de
`phil/reactions-bundle`, écrit dans le formulaire qui reçoit ses boutons. Le champ de recherche reste `hidden` jusqu'à
ce que le contrôleur l'affiche ; chaque bouton fonctionne sans lui. Des `attributes` d'une option, seuls `name`, `value`,
`title`, `data-*` et `aria-*` sont écrits : un gestionnaire d'événement ou un `formaction` donné là est laissé de côté.

| Prop | Par défaut | |
|---|---|---|
| `label` | requis | Le nom du dévoilement |
| `groups` | requis | Les intertitres, `{label, options}`, chaque option `{label, emoji, image, imageAlt, attributes}`, les attributs écrits sur son bouton |
| `searchLabel` | `null` | Le nom du champ de recherche ; `reaction_picker.search` quand il est nul |
| `emptyLabel` | `null` | Ce qui s'affiche quand la recherche ne trouve rien ; `reaction_picker.empty` quand il est nul |
| `resultsLabel` | `null` | Ce que les lecteurs d'écran entendent après une recherche ; `reaction_picker.results` quand il est nul |

## AutosaveStatus

`<twig:AutosaveStatus>` : un bloc de classe `isStack`, dans un formulaire dont la balise porte le contrôleur
`phil--forms-autosave-bundle--autosave` de `phil/forms-autosave-bundle`. Il contient un paragraphe de classe `isMuted`,
`role="status"` et `aria-live="polite"`, la cible `status` ; et l'avis, de classe `isCluster`, `role="group"` et
`hidden`, la cible `notice`, avec son paragraphe `message` et trois boutons, cibles et actions `useServer` (caché),
`discard` et `dismiss`. Le contrôleur écrit les messages et affiche les boutons dont chaque avis a besoin.

| Prop | Par défaut | |
|---|---|---|
| `discardLabel` | `null` | Le bouton qui remet les valeurs affichées et oublie le brouillon ; `autosave_status.discard` quand il est nul |
| `dismissLabel` | `null` | Le bouton qui cache l'avis et garde les valeurs dans le formulaire ; `autosave_status.dismiss` quand il est nul |
| `useServerLabel` | `null` | Le bouton qui met dans le formulaire le brouillon plus récent d'un autre appareil ou onglet ; `autosave_status.use_server` quand il est nul |

## ComingSoon

`<twig:ComingSoon>` : un bloc de classe `isSplit isFullHeight`.

| Prop | Par défaut | |
|---|---|---|
| `logoSrc`, `logoAlt` | requis | L'image et le nom du logo |
| `eyebrow` | requis | Le libellé au-dessus du titre |
| `words` | requis | Le mot, ou les mots, du titre |
| `logoWebp`, `logoHref` | `null` | La source WebP et le lien du logo |
| `theme`, `locale` | `null` | Remplacent `{theme}` et `{locale}` dans les sources du logo |
| `headlineText` | `null` | Un texte fixe avant les mots du titre |
| `paragraphs` | `[]` | Des paragraphes sous le titre, échappés |
| `illustrations` | `[]` | Les candidates de l'illustration ; aucune laisse la colonne de côté |
| `illustrationAlt` | `''` | Le texte de remplacement de l'illustration |
| `seed` | `null` | Le germe de l'illustration |
| `landmarks` | `true` | `header` et `main`, ou `div` quand la mise en page les a |
| `logoWidth`, `logoHeight` | `null` | La taille du logo, pour réserver sa place |
| `logoPriority` | `false` | Le logo préchargé par WebLink et demandé en premier |
| `logoLayout`, `logoAspect`, `logoFit`, `logoPosition` | `null` | La disposition, le rapport, l'ajustement et le recadrage du logo, comme pour `Image` |
| `illustrationLoading` | `lazy` | `eager` charge l'illustration tout de suite |

| Bloc | |
|---|---|
| `content` | Plus de contenu sous les paragraphes |

## LoginForm

`<twig:LoginForm>` : une `section` de classe `isCard isLoginForm`, son formulaire d'éléments simples qui envoie les noms
de champs que lit le form login de Symfony Security. Par défaut, le focus reste au début de la page, où le lien
d'évitement est le premier arrêt du clavier (WCAG 2.4.1) ; dans une page qui n'est que le formulaire,
`:autofocus="true"` le met sur le nom d'utilisateur, ou sur le mot de passe quand le nom d'utilisateur est réécrit.
L'erreur est une alerte active, que les deux champs nomment.

| Prop | Par défaut | |
|---|---|---|
| `action` | requis | Le `check_path` du pare-feu |
| `title`, `usernameLabel`, `passwordLabel`, `submitLabel` | requis | Les textes de la carte |
| `description` | `null` | Une phrase sous le titre |
| `id` | `'login'` | Le préfixe des identifiants des champs |
| `usernameField`, `passwordField` | `'_username'`, `'_password'` | Les noms des champs |
| `usernameType` | `'username'` | `email` pour un champ de courriel et son autocomplétion |
| `lastUsername` | `''` | Le nom d'utilisateur réécrit |
| `autofocus` | `false` | Le focus dans le formulaire à l'ouverture de la page |
| `error` | `null` | Le message de la dernière tentative ratée, traduit ; vide vaut aucun |
| `csrfToken`, `csrfField` | `null`, `'_csrf_token'` | Le jeton CSRF et le nom de son champ caché |
| `rememberLabel`, `rememberField` | `null`, `'_remember_me'` | Une case « se souvenir de moi », laissée de côté sans son libellé |
| `forgotHref`, `forgotLabel` | `null` | Le lien vers un mot de passe oublié, écrit quand les deux sont donnés |
| `signupHref`, `signupLabel` | `null` | Le lien vers la page d'inscription, écrit quand les deux sont donnés |

| Bloc | |
|---|---|
| `content` | Plus de champs avant le bouton : un chemin cible caché, un captcha |

## SignupForm

`<twig:SignupForm>` : une `section` de classe `isCard isSignupForm` : un nom facultatif, l'adresse courriel, le nouveau
mot de passe et sa répétition facultative, chacun dans un `field` avec ses erreurs, que le champ nomme par
`aria-describedby`. Les valeurs sont réécrites après une soumission refusée, jamais un mot de passe.

| Prop | Par défaut | |
|---|---|---|
| `action` | requis | L'adresse à laquelle le formulaire envoie |
| `title`, `emailLabel`, `passwordLabel`, `submitLabel` | requis | Les textes de la carte |
| `description` | `null` | Une phrase sous le titre |
| `id` | `'signup'` | Le préfixe des identifiants des champs |
| `nameLabel`, `confirmLabel` | `null` | Le champ du nom et le mot de passe répété, laissés de côté sans leurs libellés |
| `passwordHint` | `null` | La règle du mot de passe, sous son champ |
| `passwordMinLength` | `12` | Le `minlength` des champs de mot de passe |
| `nameField`, `emailField`, `passwordField`, `confirmField` | `'name'`, `'email'`, `'password'`, `'password_confirmation'` | Les noms des champs |
| `values` | `{}` | Les valeurs réécrites, par nom de champ |
| `errors` | `{}` | Les messages d'erreur, par nom de champ |
| `csrfToken`, `csrfField` | `null`, `'_token'` | Le jeton CSRF et le nom de son champ caché |
| `loginHref`, `loginLabel` | `null` | Le lien vers la page de connexion, écrit quand les deux sont donnés |

| Bloc | |
|---|---|
| `content` | Plus de champs avant le bouton : l'acceptation des conditions, un consentement |

## Les recettes nommées d'après le kit Shadcn

Ces recettes gardent les noms du kit Shadcn du Toolkit, d'où elles viennent. Leur HTML est bâti sur des éléments et sur
les classes de phil-ux. Les classes des tailles et des variantes : `secondary` est `isSecondary`, `outline` `isOutline`, `ghost`
`isGhost` et `link` `isLink` ; `xs` et `sm` sont `isSmall`, `lg` `isLarge`, les tailles `icon` `hasIcon isIconOnly`.
`Button` et `Alert` prennent plutôt le vocabulaire partagé des couleurs (plus bas).
Les textes d'une recette sont des props ou des blocs. Une prop à `null` dont la ligne nomme un message, comme
`dialog.close`, le prend dans les catalogues `phil_ux_kit` du bundle, en anglais et en français, dans la langue de la
page ; l'application en remplace n'importe lequel dans son propre catalogue. Une telle recette exige le composant
Translation et le bundle enregistré, sans lequel la clé s'écrirait à la place des mots. La page donne
les autres textes, dans sa langue.

## Badge

Un court libellé : une étiquette, un état, un compte.

`<twig:Badge>`

| Prop | Par défaut | |
|---|---|---|
| `variant` | `'default'` | La variante de style visuel. |
| `as` | `'span'` | La balise HTML à produire ; employez `a` quand la pastille mène ailleurs. |
| `color` | `null` | Une couleur CSS qui remplace la couleur de la variante, dans un attribut de données que la feuille de style lit là où le navigateur type attr() ; tout ce qui n'est pas une couleur est laissé de côté. |

Aucun attribut `style` : la couleur est écrite dans `data-color`, que phil-ux lit par un `attr()` typé là où le
navigateur en lit un, Chromium 133 et suivants ; ailleurs, la pastille garde la couleur de sa variante, et une classe du
site qui pose `--phil-badge-color` fonctionne partout. Une politique de sécurité du contenu stricte la garde. La couleur
garde sa teinte, sa clarté déplacée autant qu'il le faut pour que son texte atteigne 4,5:1 dans le schéma de la page.

## Button

Un bouton, ou un lien qui en a l'air avec `as="a"`.

`<twig:Button>` : un `button` de type `button`, habillé par son élément dans phil-ux, ou un `a` de classe `isButton`
avec `as="a"`. Sa couleur vient du vocabulaire partagé : `primary`, l'apparence de l'élément, n'écrit aucune classe ;
`secondary`, `success`, `warning`, `danger` et `neutral` écrivent `isSecondary`, `isSuccess`, `isWarning`, `isDanger`
et `isNeutral`. `outline`, `ghost` et `link` sont des apparences, gardées dans `variant` jusqu'à ce qu'elles deviennent
des props à elles. `destructive` devient `danger` et `default` devient `primary`, sans alias : une valeur inconnue fait
échouer le rendu là où Twig est strict. Ni `data-variant` ni `data-size`. `loading` écrit `aria-busy="true"`, que
phil-ux habille d'un indicateur de chargement ; le bouton reste actif.

| Prop | Par défaut | |
|---|---|---|
| `variant` | `'primary'` | `primary`, `secondary`, `success`, `warning`, `danger`, `neutral` ; jusqu'au lot C, `outline`, `ghost`, `link` |
| `size` | `'default'` | La taille du bouton. |
| `as` | `'button'` | La balise HTML à produire ; employez `a` quand le bouton mène ailleurs. |
| `loading` | `false` | Si une action est en cours : `aria-busy`, jamais `disabled`. |

## ButtonGroup

Des boutons qui vont ensemble, joints : un sélecteur de vue, les périodes précédente et suivante.

Composants : `<twig:ButtonGroup>`, `<twig:ButtonGroup:Separator>`, `<twig:ButtonGroup:Text>`.

`<twig:ButtonGroup>`

| Prop | Par défaut | |
|---|---|---|
| `orientation` | `'horizontal'` | Le sens de disposition du groupe de boutons. |

`<twig:ButtonGroup:Separator>`

| Prop | Par défaut | |
|---|---|---|
| `orientation` | `'vertical'` | L'orientation du séparateur. |

`<twig:ButtonGroup:Text>`

| Prop | Par défaut | |
|---|---|---|
| `as` | `'div'` | La balise HTML à produire. |

## Card

Une carte : son image, un en-tête, son contenu et un pied.

Composants : `<twig:Card>`, `<twig:Card:Action>`, `<twig:Card:Content>`, `<twig:Card:Description>`,
`<twig:Card:Footer>`, `<twig:Card:Header>`, `<twig:Card:Title>`.

`<twig:Card>`

| Prop | Par défaut | |
|---|---|---|
| `size` | `'default'` | La variante de taille de la carte. |
| `as` | `'article'` | La balise HTML à produire. |

`<twig:Card:Title>`

| Prop | Par défaut | |
|---|---|---|
| `level` | `3` | Le niveau du titre, tenu entre 1 et 6. |

## Empty

Ce qu'une liste montre quand elle n'a rien : une image, un titre, une phrase, et quoi faire.

Composants : `<twig:Empty>`, `<twig:Empty:Content>`, `<twig:Empty:Description>`, `<twig:Empty:Header>`,
`<twig:Empty:Media>`, `<twig:Empty:Title>`.

`<twig:Empty:Media>`

| Prop | Par défaut | |
|---|---|---|
| `variant` | `'default'` | Le style d'affichage du média. |

## Popover

Un panneau ouvert par un bouton, sur l'API popover du HTML : il s'ouvre et se ferme, Échap et un clic à l'extérieur le
ferment, sans JavaScript ; la feuille de style le place contre son bouton, qu'il suit pendant que la page défile.

Composants : `<twig:Popover>`, `<twig:Popover:Content>`, `<twig:Popover:Trigger>`.

`<twig:Popover>`

| Prop | Par défaut | |
|---|---|---|
| `name` | `null` | Le nom de groupe que partagent des bulles mutuellement exclusives, pour qu'une seule soit ouverte à la fois. |
| `open` | `false` | Si la bulle est ouverte au premier rendu. |
| `id` | `null` | L'identifiant du panneau, produit quand il est omis. |

`<twig:Popover:Content>`

| Prop | Par défaut | |
|---|---|---|
| `side` | `'bottom'` | Le côté du déclencheur où le contenu apparaît, `left` étant le début du sens de lecture. |
| `align` | `'center'` | L'alignement du contenu le long de l'axe transversal. |

Les éléments déclencheur et de fermeture prennent `popover_trigger_attrs` : `<twig:Button {{ ...popover_trigger_attrs
}}>`.

Le contrôleur `popover` :

| Nature | Nom | |
|---|---|---|
| Valeur | `open`, `name` | Comme les props |
| Cible | `trigger`, `content` | Le bouton et le panneau |
| Action | `toggle`, `close` | Ouvrir et fermer ; sur un invocateur, le navigateur le fait |
| Action | `sync` | Suit l'événement `toggle` du panneau : état, focus |
| Action | `handleGroupOpen`, `handleOutsideClick`, `handleEscape` | Le groupe de bulles ; un clic à l'extérieur et Échap là où l'API popover manque |

## QrCode

Un code QR dans une figure, avec ce qu'il contient écrit à côté, un lien pour une adresse web, dessiné sur le serveur
par `phil/qr-code-bundle`.

`<twig:QrCode>`

| Prop | Par défaut | |
|---|---|---|
| `content` | requis | Un texte, ou le tableau d'un contenu typé du bundle. |
| `alt` | `''` | Le nom de l'image pour les lecteurs d'écran. |
| `caption` | `true` | Si ce que contient le code est écrit à côté. |
| `size` | `null` | La largeur et la hauteur de l'image en pixels ; la taille du bundle quand elle est nulle. |
| `level` | `null` | Le niveau de correction d'erreur, L, M, Q ou H ; le niveau du bundle quand il est nul. |
| `logo` | `''` | Le nom d'un logo de la configuration du bundle. |

## Tabs

Des onglets au-dessus de panneaux. Sans JavaScript, chaque panneau s'affiche ; avec lui, un à la fois, les flèches,
Début et Fin passant d'un onglet à l'autre.

Composants : `<twig:Tabs>`, `<twig:Tabs:Content>`, `<twig:Tabs:List>`, `<twig:Tabs:Trigger>`.

`<twig:Tabs>`

| Prop | Par défaut | |
|---|---|---|
| `defaultValue` | `''` | L'onglet ouvert au premier rendu ; le premier quand il est vide. |
| `orientation` | `'horizontal'` | L'orientation visuelle. |

`<twig:Tabs:Content>`

| Prop | Par défaut | |
|---|---|---|
| `value` | requis | Le suffixe unique qui sert à produire les identifiants internes de Tabs. |

`<twig:Tabs:List>`

| Prop | Par défaut | |
|---|---|---|
| `variant` | `'default'` | La variante de style visuel. |

`<twig:Tabs:Trigger>`

| Prop | Par défaut | |
|---|---|---|
| `value` | requis | Le suffixe unique qui sert à produire les identifiants internes de Tabs. |

Le contrôleur `tabs` :

| Nature | Nom | |
|---|---|---|
| Valeur | `activeTab` | L'onglet affiché |
| Cible | `trigger`, `tab` | Les onglets et les panneaux |
| Action | `open` | Affiche l'onglet cliqué |
| Action | `move` | Les flèches, Début et Fin |

## Accordion

Des sections qui s'ouvrent et se ferment, sur `details` et `summary`, sans script : le navigateur en garde une seule
ouverte à la fois par le `name` que partagent ses éléments.

Composants : `<twig:Accordion>`, `<twig:Accordion:Content>`, `<twig:Accordion:Item>`, `<twig:Accordion:Trigger>`.

`<twig:Accordion>`

| Prop | Par défaut | |
|---|---|---|
| `id` | requis | L'identifiant unique de l'accordéon, et le `name` que partagent ses éléments quand un seul s'ouvre à la fois. |
| `multiple` | `false` | Si plusieurs éléments peuvent être ouverts à la fois. |
| `defaultValue` | `null` | La ou les valeurs des éléments à ouvrir par défaut. |

`<twig:Accordion:Item>`

| Prop | Par défaut | |
|---|---|---|
| `value` | requis | La valeur unique de cet élément d'accordéon. |
| `open` | `false` | Si l'élément est ouvert par défaut. |
| `disabled` | `false` | Si l'élément est désactivé. |

Aucun contrôleur : Tab passe d'un résumé à l'autre, Entrée et Espace les ouvrent (DA-09). L'accordéon et ses parties
sont habillés par leur `data-slot`, sans classe.

## Dialog

Une fenêtre modale, sur l'élément natif `dialog` et ses invocateurs : le navigateur rend la page inerte, garde le focus
à l'intérieur, la ferme sur Échap et rend le focus.

Composants : `<twig:Dialog>`, `<twig:Dialog:Close>`, `<twig:Dialog:Content>`, `<twig:Dialog:Description>`,
`<twig:Dialog:Footer>`, `<twig:Dialog:Header>`, `<twig:Dialog:Title>`, `<twig:Dialog:Trigger>`.

`<twig:Dialog>`

| Prop | Par défaut | |
|---|---|---|
| `id` | requis | L'identifiant unique qui sert à produire les identifiants internes de Dialog. |
| `open` | `false` | Si le dialogue est ouvert au premier rendu. |

`<twig:Dialog:Content>`

| Prop | Par défaut | |
|---|---|---|
| `showCloseButton` | `true` | S'il faut afficher le bouton de fermeture. |
| `closeLabel` | `null` | Ce que lisent les lecteurs d'écran pour le bouton de fermeture ; `dialog.close` quand il est nul. |
| `isLightDismiss` | `false` | Si un clic en dehors le ferme aussi ; pour celui qui ne contient rien à perdre. |

Les éléments déclencheur et de fermeture prennent `dialog_close_attrs`, `dialog_trigger_attrs` : `<twig:Button {{
...dialog_close_attrs }}>`.

Le contrôleur `dialog` :

| Nature | Nom | |
|---|---|---|
| Valeur | `open` | Comme la prop |
| Cible | `trigger`, `dialog` | Le bouton et l'élément |
| Action | `open`, `close` | L'afficher et le fermer, en modal |
| Action | `closeOnClickOutside`, `closed` | Un clic sur l'arrière-plan, avec `isLightDismiss` ; le déclencheur averti quand le navigateur l'a fermé |

## Sheet

Un panneau qui glisse depuis un bord de l'écran : un `Dialog` qui se tient d'un côté, avec le même contrôleur.

Composants : `<twig:Sheet>`, `<twig:Sheet:Close>`, `<twig:Sheet:Content>`, `<twig:Sheet:Description>`,
`<twig:Sheet:Footer>`, `<twig:Sheet:Header>`, `<twig:Sheet:Title>`, `<twig:Sheet:Trigger>`.

`<twig:Sheet>`

| Prop | Par défaut | |
|---|---|---|
| `id` | requis | L'identifiant unique qui sert à produire les identifiants internes de Sheet. |
| `side` | `'right'` | Le bord depuis lequel le panneau glisse. |
| `open` | `false` | Si le panneau est ouvert au premier rendu. |

`<twig:Sheet:Content>`

| Prop | Par défaut | |
|---|---|---|
| `showCloseButton` | `true` | S'il faut afficher le bouton de fermeture. |
| `closeLabel` | `null` | Ce que lisent les lecteurs d'écran pour le bouton de fermeture ; `sheet.close` quand il est nul. |
| `isLightDismiss` | `false` | Si un clic en dehors le ferme aussi ; pour celui qui ne contient rien à perdre. |

Les éléments déclencheur et de fermeture prennent `sheet_close_attrs`, `sheet_trigger_attrs` : `<twig:Button {{
...sheet_close_attrs }}>`.

## Switch

Un contrôle marche-arrêt : une case à cocher au rôle `switch`, que le navigateur coche et soumet sans JavaScript.

`<twig:Switch>`

| Prop | Par défaut | |
|---|---|---|
| `size` | `'default'` | La taille de l'interrupteur. |
| `checked` | `false` | Si l'interrupteur est coché au départ. |

## Tooltip

Une courte description d'un contrôle, affichée au survol et au focus : on peut la survoler, elle reste jusqu'à ce qu'on
la quitte, et Échap la ferme (WCAG 1.4.13).

Composants : `<twig:Tooltip>`, `<twig:Tooltip:Content>`, `<twig:Tooltip:Trigger>`.

`<twig:Tooltip>`

| Prop | Par défaut | |
|---|---|---|
| `id` | requis | L'identifiant unique de l'infobulle. |
| `delayDuration` | `0` | Le délai en millisecondes avant d'afficher l'infobulle. |

`<twig:Tooltip:Content>`

| Prop | Par défaut | |
|---|---|---|
| `side` | `'top'` | Le côté préféré pour afficher l'infobulle, `left` étant le début du sens de lecture. |
| `sideOffset` | `0` | La distance en pixels au déclencheur. |

Les éléments déclencheur et de fermeture prennent `tooltip_trigger_attrs` : `<twig:Button {{ ...tooltip_trigger_attrs
}}>`.

Le contrôleur `tooltip` :

| Nature | Nom | |
|---|---|---|
| Valeur | `delayDuration`, `wrapperSelector` | Le délai ; le conteneur quand il est sorti du contrôleur |
| Cible | `trigger`, `wrapper` | Le contrôle et le popover qui contient l'infobulle |
| Action | `show`, `hide` | Au survol et au focus, et sur l'infobulle elle-même |

## Pagination

Les liens entre les pages d'une liste.

Composants : `<twig:Pagination>`, `<twig:Pagination:Content>`, `<twig:Pagination:Ellipsis>`, `<twig:Pagination:Item>`,
`<twig:Pagination:Link>`, `<twig:Pagination:Next>`, `<twig:Pagination:Previous>`.

Ses mots viennent des messages `pagination.*` du domaine `phil_ux_kit`, dans la langue de la page ; une prop laissée à
`null` prend son message. `Pagination:Previous` et `Pagination:Next` sans `href`, ou avec un `href` nul ou vide, gardent
leur place avec `role="link"` et `aria-disabled="true"`, hors du focus.

`<twig:Pagination>`

| Prop | Par défaut | |
|---|---|---|
| `label` | `null` | Le nom de la navigation pour les lecteurs d'écran ; `pagination.label` quand il est nul. |

`<twig:Pagination:Ellipsis>`

| Prop | Par défaut | |
|---|---|---|
| `text` | `null` | Ce que lisent les lecteurs d'écran à la place des points de suspension ; `pagination.more` quand il est nul. |

`<twig:Pagination:Link>`

| Prop | Par défaut | |
|---|---|---|
| `active` | `false` | Si c'est la page courante. |
| `size` | `'icon'` | La taille du bouton. |

`<twig:Pagination:Next>`

| Prop | Par défaut | |
|---|---|---|
| `text` | `null` | Le texte du libellé ; `pagination.next` quand il est nul. |
| `label` | `null` | Ce que lisent les lecteurs d'écran pour le lien, qui contient le texte du libellé ; `pagination.next_label` quand il est nul. |

`<twig:Pagination:Previous>`

| Prop | Par défaut | |
|---|---|---|
| `text` | `null` | Le texte du libellé ; `pagination.previous` quand il est nul. |
| `label` | `null` | Ce que lisent les lecteurs d'écran pour le lien, qui contient le texte du libellé ; `pagination.previous_label` quand il est nul. |

## Carousel

Des diapositives en rangée, sur l'aimantation native du défilement : elles défilent au toucher, au pavé tactile et au
clavier sans JavaScript ; le contrôleur ajoute les boutons, les flèches et, sur demande, la lecture automatique.
`::scroll-button()` n'étant que dans un seul moteur, les boutons ne s'y fient pas.

Composants : `<twig:Carousel>`, `<twig:Carousel:Content>`, `<twig:Carousel:Item>`, `<twig:Carousel:Next>`,
`<twig:Carousel:Previous>`.

`<twig:Carousel>`

| Prop | Par défaut | |
|---|---|---|
| `orientation` | `'horizontal'` | L'axe le long duquel défilent les diapositives. |
| `align` | `'center'` | L'alignement de la diapositive choisie dans la zone visible. |
| `loop` | `false` | Si le carrousel reprend au début après la dernière diapositive. |
| `options` | `{}` | Des options en plus lues par le contrôleur, fusionnées par-dessus `align` et `loop`. |
| `autoplay` | `0` | Le délai en millisecondes entre deux changements automatiques de diapositive. Zéro désactive la lecture automatique. |
| `label` | `null` | Le nom accessible de la région du carrousel ; `carousel.label` quand il est nul. |
| `roleDescription` | `null` | Ce que le carrousel est annoncé comme étant ; `carousel.role` quand il est nul. |
| `pauseLabel` | `null` | Le texte du bouton pendant que les diapositives défilent ; `carousel.pause` quand il est nul. |
| `playLabel` | `null` | Le texte du bouton une fois en pause ; `carousel.play` quand il est nul. |
| `slideLabel` | `null` | Le nom de chaque diapositive, `{index}` et `{count}` remplacés : sa position à partir de 1 et le nombre de diapositives ; `carousel.slide` quand il est nul. |

`<twig:Carousel:Item>`

| Prop | Par défaut | |
|---|---|---|
| `roleDescription` | `null` | Ce que la diapositive est annoncée comme étant ; `carousel.slide_role` quand il est nul. |
| `index` | `null` | La position de la diapositive à partir de 1, avec `count` ; sans elle, le contrôleur numérote les diapositives. |
| `count` | `null` | Le nombre de diapositives, avec `index`. |
| `label` | `null` | Le nom de la diapositive, à la place de sa position. |

Chaque diapositive est nommée par sa position, « 2 of 5 », comme les WAI-ARIA Authoring Practices le demandent d'un
carrousel : par le gabarit quand l'élément a `index` et `count`, sinon par le contrôleur une fois connecté ; `label`, ou
un `aria-label` écrit par l'application, l'emporte. `slideLabel="{index} sur {count}"` les nomme en français. Les
diapositives défilent dans un groupe qui porte le nom du carrousel et prend le focus : les flèches le font défiler, même
sans script.

`<twig:Carousel:Next>`

| Prop | Par défaut | |
|---|---|---|
| `variant` | `'outline'` | La variante de style du bouton. |
| `size` | `'icon-sm'` | La taille du bouton. |
| `text` | `null` | Le libellé accessible du bouton ; `carousel.next` quand il est nul. |

`<twig:Carousel:Previous>`

| Prop | Par défaut | |
|---|---|---|
| `variant` | `'outline'` | La variante de style du bouton. |
| `size` | `'icon-sm'` | La taille du bouton. |
| `text` | `null` | Le libellé accessible du bouton ; `carousel.previous` quand il est nul. |

Le contrôleur `carousel` :

| Nature | Nom | |
|---|---|---|
| Valeur | `orientation`, `options`, `autoplay`, `pauseLabel`, `playLabel` | Comme les props, `loop` lu dans `options` |
| Cible | `viewport`, `previous`, `next`, `toggle` | La zone qui défile, les boutons, le bouton de pause |
| Action | `scrollPrev`, `scrollNext`, `handleKeydown`, `update` | Une diapositive à la fois, les flèches, les boutons `aria-disabled` aux extrémités, où ils gardent le focus |
| Action | `hold`, `release`, `toggleAutoplay` | La lecture automatique retenue ou en pause |
| Événement | `carousel:select` | `{index, count}` quand la diapositive change |

## Spinner

Ce qui s'affiche pendant que quelque chose se charge ; phil-ux l'immobilise sous `prefers-reduced-motion`.

`<twig:Spinner>`

| Prop | Par défaut | |
|---|---|---|
| `label` | `null` | Le libellé accessible annoncé aux technologies d'assistance ; `spinner.label` quand il est nul. |

## Skeleton

Un espace réservé pour un contenu en route, caché aux lecteurs d'écran ; phil-ux l'immobilise sous
`prefers-reduced-motion`.

## SkipLink

Un lien qui passe les blocs répétés sur chaque page, premier du corps, caché jusqu'à ce que le clavier l'atteigne
(WCAG 2.4.1).

`<twig:SkipLink>`

| Prop | Par défaut | |
|---|---|---|
| `target` | `'main'` | L'identifiant de l'élément vers lequel mène le lien, d'habitude l'élément `main`. |
| `text` | `null` | Le texte du lien, que remplace le contenu du composant ; `skip_link.text` quand il est nul. |

## Alert

Un message qui se démarque : une erreur, une confirmation.

Composants : `<twig:Alert>`, `<twig:Alert:Action>`, `<twig:Alert:Description>`, `<twig:Alert:Title>`.

`<twig:Alert>` : un `div` de `data-slot="alert"`, ses parties de `data-slot` `alert-title`, `alert-description` et
`alert-action`, habillés par phil-ux par leurs emplacements, sans classe. Sa couleur vient du vocabulaire partagé :
`neutral` et `secondary` n'écrivent aucune classe, `primary`, `success`, `warning` et `danger` une tonalité de phil-ux.
`destructive` devient `danger` et `default` devient `neutral`, sans alias : une valeur inconnue fait échouer le rendu là
où Twig est strict. Elle ne prend **aucun rôle d'elle-même** : un avis rendu avec la page se lit dans son fil ; donnez
`role="status"` à un avis écrit plus tard, et `role="alert"` seulement à un avis urgent, qui interrompt.

| Prop | Par défaut | |
|---|---|---|
| `variant` | `'neutral'` | `neutral`, `primary`, `secondary`, `success`, `warning` ou `danger` |

## Avatar

L'image d'une personne, par-dessus les initiales qui s'affichent quand elle manque ou est brisée, sans script.

Composants : `<twig:Avatar>`, `<twig:Avatar:Badge>`, `<twig:Avatar:Fallback>`, `<twig:Avatar:Group>`,
`<twig:Avatar:GroupCount>`, `<twig:Avatar:Image>`.

`<twig:Avatar>`

| Prop | Par défaut | |
|---|---|---|
| `size` | `'default'` | La taille de l'avatar. |

## Input

Un champ de texte ; tout attribut atteint l'élément.

## Label

Le nom d'un contrôle de formulaire.

## Select

L'élément `select` du navigateur, pour choisir une option dans une liste, soumise avec le formulaire sous son `name`. Là
où le navigateur lit `appearance: base-select`, phil-ux habille son bouton et sa liste au thème, et une option peut
contenir du balisage comme une icône ; ailleurs, c'est le `select` du système. Aucun JavaScript : la liste, les
touches, la recherche par frappe et les annonces sont celles du navigateur. Un `select` `multiple`, ou qui a un `size`,
reste une zone de liste native. Dans un `Field` avec `for`, il prend cet identifiant et les liens du champ, sauf s'il a
les siens.

Composants : `<twig:Select>`, `<twig:Select:OptGroup>`, `<twig:Select:Option>`.

| Prop | Par défaut | |
|---|---|---|
| `size` | `'default'` | `default` ou `sm`, sur `<twig:Select>`, écrit en `data-size` |
| `label` | requis | Le nom du groupe, sur `<twig:Select:OptGroup>` |

## Separator

Une ligne entre deux parties d'une page.

`<twig:Separator>`

| Prop | Par défaut | |
|---|---|---|
| `orientation` | `'horizontal'` | L'orientation du séparateur. |
| `decorative` | `true` | Si le séparateur est purement décoratif (sans sens). |

## Textarea

Un champ de plusieurs lignes.

## Checkbox

Une case à cocher, dessinée par phil-ux.

## Breadcrumb

Où la page se situe dans le site.

Composants : `<twig:Breadcrumb>`, `<twig:Breadcrumb:Ellipsis>`, `<twig:Breadcrumb:Item>`, `<twig:Breadcrumb:Link>`,
`<twig:Breadcrumb:List>`, `<twig:Breadcrumb:Page>`, `<twig:Breadcrumb:Separator>`.

`<twig:Breadcrumb>`

| Prop | Par défaut | |
|---|---|---|
| `label` | `null` | Le nom de la navigation pour les lecteurs d'écran ; `breadcrumb.label` quand il est nul. |

`<twig:Breadcrumb:Ellipsis>`

| Prop | Par défaut | |
|---|---|---|
| `text` | `null` | Ce que lisent les lecteurs d'écran à la place des points de suspension ; `breadcrumb.more` quand il est nul. |

## DropdownMenu

Un menu d'actions ouvert par un bouton, sur l'API popover : Échap et un clic à l'extérieur le ferment et le focus
retourne au bouton.

Le clavier suit WAI-ARIA et diffère du kit Shadcn de deux façons : un sous-menu s'ouvre à la flèche vers son côté de fin
(la flèche droite, ou la gauche de droite à gauche) et pas seulement à Entrée ; et Échap sur un dialogue est laissé au
navigateur, qui ne ferme que celui du dessus quand des dialogues sont imbriqués, au lieu de tous les fermer. Échap dans
un sous-menu ferme ce sous-menu et rend le focus à l'élément qui l'a ouvert.

Composants : `<twig:DropdownMenu>`, `<twig:DropdownMenu:CheckboxItem>`, `<twig:DropdownMenu:Content>`,
`<twig:DropdownMenu:Group>`, `<twig:DropdownMenu:Item>`, `<twig:DropdownMenu:Label>`, `<twig:DropdownMenu:RadioGroup>`,
`<twig:DropdownMenu:RadioItem>`, `<twig:DropdownMenu:Separator>`, `<twig:DropdownMenu:Shortcut>`,
`<twig:DropdownMenu:Sub>`, `<twig:DropdownMenu:SubContent>`, `<twig:DropdownMenu:SubTrigger>`,
`<twig:DropdownMenu:Trigger>`.

`<twig:DropdownMenu>`

| Prop | Par défaut | |
|---|---|---|
| `id` | requis | L'identifiant unique qui sert à produire les identifiants internes de DropdownMenu. |
| `open` | `false` | Si le menu est ouvert au premier rendu. |
| `side` | `'bottom'` | Le côté du déclencheur où le menu apparaît, `left` étant le début du sens de lecture. |
| `align` | `'start'` | L'alignement du menu le long de l'axe transversal. |

`<twig:DropdownMenu:CheckboxItem>`

| Prop | Par défaut | |
|---|---|---|
| `checked` | `false` | Si la case est cochée au départ. |
| `disabled` | `false` | Si l'élément est désactivé. |
| `closeOnSelect` | `false` | Si choisir l'élément ferme le menu. |

`<twig:DropdownMenu:Item>`

| Prop | Par défaut | |
|---|---|---|
| `as` | `'button'` | La balise HTML à produire. |
| `disabled` | `false` | Si l'élément est désactivé. |
| `inset` | `false` | Si l'élément est en retrait, avec un remplissage de début en plus. |
| `variant` | `'default'` | La variante de style visuel. |
| `closeOnSelect` | `true` | Si choisir l'élément ferme le menu. |

`<twig:DropdownMenu:Label>`

| Prop | Par défaut | |
|---|---|---|
| `inset` | `false` | Si le libellé est en retrait, avec un remplissage de début en plus. |

`<twig:DropdownMenu:RadioGroup>`

| Prop | Par défaut | |
|---|---|---|
| `value` | `null` | La valeur actuellement choisie. |

`<twig:DropdownMenu:RadioItem>`

| Prop | Par défaut | |
|---|---|---|
| `value` | requis | La valeur soumise quand ce bouton radio est choisi. |
| `checked` | `false` | Si ce bouton radio est coché au départ. |
| `disabled` | `false` | Si l'élément est désactivé. |
| `closeOnSelect` | `false` | Si choisir l'élément ferme le menu. |

`<twig:DropdownMenu:Sub>`

| Prop | Par défaut | |
|---|---|---|
| `openDelay` | `0` | Le délai en millisecondes avant d'afficher le sous-menu. |
| `closeDelay` | `0` | Le délai en millisecondes avant de cacher le sous-menu. |

`<twig:DropdownMenu:SubTrigger>`

| Prop | Par défaut | |
|---|---|---|
| `inset` | `false` | Si le déclencheur est en retrait, avec un remplissage de début en plus. |

Les éléments déclencheur et de fermeture prennent `dropdown_menu_trigger_attrs` : `<twig:Button {{
...dropdown_menu_trigger_attrs }}>`.

Le contrôleur `dropdown-menu, dropdown-menu-sub` :

| Nature | Nom | |
|---|---|---|
| Valeur | open ; openDelay, closeDelay | Comme les props |
| Cible | `trigger`, `content`, `item` | Le menu ; `trigger` et `content` pour un sous-menu |
| Action | `toggle`, `sync`, `closeFromItem`, `toggleCheckbox`, `selectRadio`, `onTriggerKeydown`, `onContentKeydown` | Le menu et les rôles de ses éléments |
| Action | `show`, `hide`, `sync` | Le sous-menu |

## Table

Un tableau de données, qui défile de côté dans sa propre boîte sur un petit écran.

Composants : `<twig:Table>`, `<twig:Table:Body>`, `<twig:Table:Caption>`, `<twig:Table:Cell>`, `<twig:Table:Footer>`,
`<twig:Table:Head>`, `<twig:Table:Header>`, `<twig:Table:Row>`.

## AlertDialog

Une question qui interrompt, dans une fenêtre modale sur l'élément natif `dialog` au rôle `alertdialog` : Échap la
ferme, comme une demande de fermeture (`closedby="closerequest"`), un clic sur l'arrière-plan non, et le focus commence
sur le bouton d'annulation. Elle tourne sur le contrôleur `dialog`, que la recette installe avec la recette `Dialog`.

Composants : `<twig:AlertDialog>`, `<twig:AlertDialog:Action>`, `<twig:AlertDialog:Cancel>`,
`<twig:AlertDialog:Content>`, `<twig:AlertDialog:Description>`, `<twig:AlertDialog:Footer>`,
`<twig:AlertDialog:Header>`, `<twig:AlertDialog:Title>`, `<twig:AlertDialog:Trigger>`.

`<twig:AlertDialog>`

| Prop | Par défaut | |
|---|---|---|
| `id` | requis | L'identifiant unique qui sert à produire les identifiants internes d'AlertDialog. |
| `open` | `false` | Si le dialogue d'alerte est ouvert au premier rendu. |

`<twig:AlertDialog:Action>` et `<twig:AlertDialog:Cancel>` : des boutons qui ferment le dialogue d'alerte, de variante
`primary` et `outline` ; tout autre attribut atteint le bouton, comme `type="submit"` et `form`.

L'élément déclencheur prend `alert_dialog_trigger_attrs` : `<twig:Button {{ ...alert_dialog_trigger_attrs }}>`.

## AspectRatio

Une boîte tenue à un rapport, son image ou sa vidéo la couvrant.

`<twig:AspectRatio>`

| Prop | Par défaut | |
|---|---|---|
| `ratio` | `1` | Le rapport de la largeur à la hauteur, un nombre ou un quotient comme `"16 / 9"` ; tout le reste donne un carré |

Aucun attribut `style` : un rapport courant, `16 / 9`, `4 / 3`, `3 / 2`, `1`, `21 / 9`, `3 / 4`, `2 / 3` ou `9 / 16`,
est une classe, `hasRatio16x9` et les autres, que tout navigateur lit ; tout autre est écrit dans `data-ratio-width` et
`data-ratio-height`, que phil-ux lit par un `attr()` typé là où le navigateur en lit un, Chromium 133 et suivants, et
ailleurs `--phil-aspect-ratio`, posé par une classe du site, ou un carré. Une politique de sécurité du contenu stricte
le garde.

## Collapsible

Une partie de la page qui s'ouvre et se ferme, sur `details` et `summary`, sans JavaScript : le résumé est le
déclencheur.

Composants : `<twig:Collapsible>`, `<twig:Collapsible:Content>`, `<twig:Collapsible:Trigger>`.

`<twig:Collapsible>`

| Prop | Par défaut | |
|---|---|---|
| `open` | `false` | Si le repliable est ouvert au premier rendu. |
| `disabled` | `false` | Si le repliable est désactivé. |

## Field

Un champ de formulaire — son libellé, son contrôle, son aide et ses erreurs — et des ensembles de champs sous une
légende.

Composants : `<twig:Field>`, `<twig:Field:Content>`, `<twig:Field:Description>`, `<twig:Field:Error>`,
`<twig:Field:Group>`, `<twig:Field:Label>`, `<twig:Field:Legend>`, `<twig:Field:Separator>`, `<twig:Field:Set>`,
`<twig:Field:Title>`.

`<twig:Field>`

| Prop | Par défaut | |
|---|---|---|
| `orientation` | `'vertical'` | `vertical`, `horizontal`, ou `responsive`, horizontal sur un conteneur de 40rem ou plus |
| `invalid` | `false` | Si le champ contient une valeur invalide : il prend `isDanger` et `data-invalid` |
| `for` | `null` | L'identifiant du contrôle, qui lui relie les parties |
| `described` | `false` | Si un `Field:Description` suit, que le contrôle nomme alors |

Avec `for`, un `Field:Label` pointe vers le contrôle, un `Field:Description` et un `Field:Error` prennent les
identifiants `<for>-description` et `<for>-error`, et un `Input`, un `Textarea`, un `Select`, un `Checkbox` ou un
`Switch` à l'intérieur prend l'identifiant, `aria-describedby` nommant la description quand `described` est vrai et
l'erreur tant que `invalid`, et `aria-invalid="true"` tant que `invalid` (WCAG 1.3.1, 3.3.1). Le champ d'un
`NumberInput`, d'un `ColorPicker`, d'un `FileInput` ou d'un `DatePicker`, les deux champs d'une plage de même, et le
déclencheur d'un `Select` font pareil, sauf si leur `id` est donné. Un `RadioGroup` prend `aria-describedby` et
`aria-invalid`, et chacun de ses boutons radio sans `id` prend `<for>-<value>` : celui du premier est la clé d'un
`ErrorSummary`. Nommez un tel groupe par un `Field:Set` et sa `Field:Legend` autour du champ plutôt que par un
`Field:Label`, qui pointe vers un seul contrôle. Ce que l'application y écrit l'emporte. Un champ relie un contrôle ; un
champ dans un autre ne relie rien de celui qui l'entoure.

`<twig:Field:Error>` : écrit seulement quand il y a une erreur : un paragraphe pour une, une liste pour plusieurs, son
bloc à la place de `errors`. Il n'a aucun rôle : une page qui en écrit un plus tard lui donne `role="alert"`.

| Prop | Par défaut | |
|---|---|---|
| `errors` | `[]` | Les messages d'erreur, chacun échappé |

`<twig:Field:Legend>`

| Prop | Par défaut | |
|---|---|---|
| `variant` | `'legend'` | `legend`, ou `label` pour la taille d'un libellé |

## ErrorSummary

Les erreurs d'un formulaire réunies au-dessus de lui, chacune un lien vers son contrôle, écrites seulement quand il y en
a une ; son bloc est un texte entre le titre et la liste. Il prend le focus une fois affiché, et son alerte est
annoncée. Un lien met le focus sur son contrôle et fait défiler jusqu'à la légende de son ensemble, sinon son libellé,
ou jusqu'au contrôle quand les deux ne tiennent pas à l'écran. Le résumé porte la classe `isErrorSummary` de phil-ux,
son titre `isErrorSummaryTitle`.

Composant : `<twig:ErrorSummary>`. Contrôleur : `error-summary`.

| Prop | Par défaut | |
|---|---|---|
| `title` | | Le titre, comme « Il y a un problème » |
| `errors` | `{}` | Les messages, un ou une liste, par identifiant du contrôle ; pour un groupe de boutons radio, le premier |
| `id` | `'error-summary'` | L'identifiant du résumé ; celui de son titre est `<id>-title` |
| `level` | `2` | Le niveau du titre, de 2 à 6 |
| `focus` | `true` | Si le résumé prend le focus une fois affiché |

## Item

Une entrée d'une liste : son média, son titre et sa description, ses actions.

Composants : `<twig:Item>`, `<twig:Item:Actions>`, `<twig:Item:Content>`, `<twig:Item:Description>`,
`<twig:Item:Footer>`, `<twig:Item:Group>`, `<twig:Item:Header>`, `<twig:Item:Media>`, `<twig:Item:Separator>`,
`<twig:Item:Title>`.

`<twig:Item>`

| Prop | Par défaut | |
|---|---|---|
| `variant` | `'default'` | `default`, `outline` ou `muted` |
| `size` | `'default'` | `default` ou `sm` |
| `as` | `'div'` | `div`, `a`, ou `li` dans un `Item:Group`, qui est une liste |

`<twig:Item:Media>`, caché aux lecteurs d'écran

| Prop | Par défaut | |
|---|---|---|
| `variant` | `'default'` | `default`, `icon` ou `image` |

## Kbd

Une touche du clavier, sur l'élément natif `kbd`, et les touches d'un raccourci.

Composants : `<twig:Kbd>`, `<twig:Kbd:Group>`.

## Progress

La progression d'une tâche, sur l'élément natif `progress`.

`<twig:Progress>`

| Prop | Par défaut | |
|---|---|---|
| `value` | `null` | La progression, tenue entre 0 et le maximum ; nulle tant qu'elle est inconnue |
| `max` | `100` | La valeur d'une tâche terminée ; 100 quand elle n'est pas au-dessus de 0 |

## RadioGroup

Des boutons radio qui partagent un nom, dans un élément de rôle `radiogroup` : le navigateur en coche un à la fois,
passe de l'un à l'autre avec les flèches et le soumet.

Composants : `<twig:RadioGroup>`, `<twig:RadioGroup:Item>`.

`<twig:RadioGroup>`

| Prop | Par défaut | |
|---|---|---|
| `name` | requis | Le nom du champ de formulaire que partagent les boutons radio |
| `value` | `null` | La valeur cochée au premier rendu |
| `orientation` | `'vertical'` | `vertical` ou `horizontal` |
| `disabled`, `required` | `false` | Posé sur chaque bouton radio |

`<twig:RadioGroup:Item>` : un `input` de type `radio`, nommé par un `Label` ; `value` requis, `disabled`.

## ScrollArea

Une boîte dont le contenu défile à l'intérieur, avec des barres de défilement fines.

`<twig:ScrollArea>`

| Prop | Par défaut | |
|---|---|---|
| `orientation` | `'vertical'` | `vertical`, `horizontal` ou `both` |
| `label` | `null` | Le nom de la région ; donné, la boîte est une région que le clavier atteint |

## Toggle

Un bouton qui reste enfoncé, sur une case à cocher dans son libellé : le navigateur l'enfonce et le soumet avec le
formulaire, sans JavaScript.

`<twig:Toggle>`

| Prop | Par défaut | |
|---|---|---|
| `variant` | `'default'` | `default` ou `outline` |
| `size` | `'default'` | `default`, `sm` ou `lg` |
| `pressed`, `disabled` | `false` | L'état au premier rendu |
| `name` | `null` | Le nom du champ de formulaire |
| `value` | `'on'` | La valeur soumise tant qu'il est enfoncé |

## ToggleGroup

Des boutons à bascule qui vont ensemble : des boutons radio pour un choix, des cases à cocher pour plusieurs, dans un
groupe nommé par `label`.

Composants : `<twig:ToggleGroup>`, `<twig:ToggleGroup:Item>`.

`<twig:ToggleGroup>`

| Prop | Par défaut | |
|---|---|---|
| `name`, `label` | requis | Le nom de champ que partagent les boutons à bascule et le nom du groupe |
| `type` | `'single'` | `single`, ou `multiple`, dont le nom de champ se termine par `[]` |
| `value` | `null` | La valeur, ou les valeurs, enfoncées au premier rendu |
| `variant`, `size` | `'default'` | Comme sur `Toggle` |
| `disabled` | `false` | Posé sur chaque bouton à bascule |

`<twig:ToggleGroup:Item>` : `value` requis, `disabled`.

## Les recettes de ce kit seulement

`Logo`, `AnimatedHeadline`, `Illustration`, `Gallery`, `Lightbox`, `Hotspots`, `Hero`, `Video`, `Figure`,
`AutosaveStatus`, `ReactionButton`, `ReactionPicker`, `QrCode`, les blocs `ComingSoon`, `LoginForm` et `SignupForm`,
les deux graphiques et les recettes ci-dessous n'ont pas d'équivalent dans le kit Shadcn.

## Avec le kit Common

Les recettes du kit Common du Toolkit (`clipboard`, `closeable`, `password-visibility`, `post-link`, `logout-link`,
`sortable`, `tooltip`) s'emploient telles quelles, depuis ce kit ; ce kit-ci ne les copie pas.

```sh
php bin/console ux:install clipboard --kit=common
```

## ColorPicker

`<twig:ColorPicker>` : un `div` de `data-slot` `color-picker` : le sélecteur de couleur, son texte et ses pastilles.
Contrôleur `color-picker` : les actions `pick`, `type` et `choose`, les cibles `well`, `text` et `swatch`.

| Prop | Par défaut | |
|---|---|---|
| `label` | requis | Le nom par lequel le sélecteur de couleur est lu |
| `id` | `null` | L'identifiant du champ ; le `for` d'un `Field` autour quand il est nul |
| `name` | `null` | Le nom du champ |
| `value` | `#000000` | La couleur, en `#rrggbb` ; tout le reste donne du noir |
| `swatches` | `[]` | Les couleurs parmi lesquelles choisir : `#rrggbb`, ou des tableaux de `value` et `label` |
| `valueLabel` | `null` | Le nom du champ de texte ; `color_picker.value` quand il est nul |
| `swatchesLabel` | `null` | Le nom du groupe de pastilles ; `color_picker.swatches` quand il est nul |
| `disabled` | `false` | Si le champ ne peut pas être changé pour l'instant |

## DatePicker

`<twig:DatePicker>` : un `div` de `data-slot` `date-picker` : le champ de date, son bouton et le mois dans une bulle.
Contrôleur `date-picker` : les actions `toggled`, `navigate`, `choose`, `previous` et `next`, les cibles `input`,
`trigger`, `panel`, `heading`, `weekdays` et `weeks`. Le script donne aux cellules qu'il crée le `data-slot`
`date-picker-day` et `date-picker-weekday`.

Avec `range`, un `div` de `data-slot` `date-picker`, de classe `hasRange` et de rôle `group` : deux champs de date,
chacun dans une étiquette `date-picker-part`, et deux mois côte à côte dans `date-picker-months`, chacun un
`date-picker-calendar` avec son titre et sa grille. Le contrôleur ajoute les actions `limit`, sur le début, qui écrit le
`min` de la fin, et `hover`, les cibles `end` et `status`, une région active, et les valeurs `rangeStartLabel` et
`rangeEndLabel` ; il montre autant de mois qu'il y a de cibles `weeks`. Un jour de la plage porte `data-range`, `start`,
`within` ou `end`, et sa cellule `aria-selected`. La fin n'est jamais avant le début dans le navigateur ; l'application
revérifie la plage sur le serveur.

| Prop | Par défaut | |
|---|---|---|
| `id` | `null` | L'identifiant du champ, d'où sont faits ceux du panneau ; le `for` d'un `Field` autour quand il est nul, sinon `date-picker` |
| `name` | `null` | Le nom du champ |
| `value` | `null` | La date, en `YYYY-MM-DD` |
| `min` | `null` | La première date qui peut être choisie |
| `max` | `null` | La dernière date qui peut être choisie |
| `label` | `null` | Ce que les lecteurs d'écran appellent le champ, sans `label` à côté |
| `locale` | `null` | La langue du mois ; celle de la page quand elle est nulle |
| `firstDay` | `null` | Le premier jour de la semaine, 0 pour dimanche ; celui de la langue quand il est nul |
| `openLabel` | `null` | Le nom du bouton qui ouvre le mois ; `date_picker.open` quand il est nul |
| `previousLabel` | `null` | Le nom du bouton qui recule d'un mois ; `date_picker.previous` quand il est nul |
| `nextLabel` | `null` | Le nom du bouton qui avance d'un mois ; `date_picker.next` quand il est nul |
| `required` | `false` | Si une date doit être donnée |
| `disabled` | `false` | Si le champ ne peut pas être changé pour l'instant |
| `range` | `false` | Si deux champs donnent le début et la fin d'une plage, choisie sur deux mois côte à côte |
| `endName` | `null` | Le nom du champ de la fin de la plage |
| `endValue` | `null` | La fin de la plage, en `YYYY-MM-DD` |
| `startLabel` | `null` | L'étiquette du champ du début de la plage ; `date_picker.start` quand il est nul |
| `endLabel` | `null` | L'étiquette du champ de la fin de la plage ; `date_picker.end` quand il est nul |
| `rangeStartLabel` | `null` | Ce par quoi finit le nom du premier jour de la plage ; `date_picker.range_start` quand il est nul |
| `rangeEndLabel` | `null` | Ce par quoi finit le nom du dernier jour de la plage ; `date_picker.range_end` quand il est nul |

Avec `range`, `id`, `name` et `value` sont ceux du début, `label` nomme le groupe des deux champs, et `min`, `max`,
`required` et `disabled` valent pour les deux.

## CopyButton

`<twig:CopyButton>` : un `span` de classe `isCopyButton` : le bouton et sa région active. Contrôleur `copy-button` :
l'action `copy`, l'événement `copy-button:copied`.

| Prop | Par défaut | |
|---|---|---|
| `text` | `null` | Le texte à copier |
| `source` | `null` | Le sélecteur CSS de l'élément dont la valeur ou le texte est copié, quand `text` est nul |
| `label` | `null` | Le nom du bouton ; `copy_button.label` quand il est nul |
| `copiedLabel` | `null` | Ce que dit le bouton une fois le texte copié ; `copy_button.copied` quand il est nul |
| `failedLabel` | `null` | Ce que dit le bouton quand le navigateur refuse ; `copy_button.failed` quand il est nul |
| `duration` | `2000` | Combien de temps le résultat s'affiche, en millisecondes |

## Celebration

`<twig:Celebration>` : un `div` de classe `isCelebration` : ce qui la joue, dans son bloc `content`, le paragraphe de
classe `isCelebrationMessage`, une région active polie, et le `template` de son canvas, de classe
`isCelebrationCanvas`, caché aux lecteurs d'écran ; avec `sounds`, un bouton de classe `isCelebrationSound` avant le message, `aria-pressed`
tant que les sons sont activés. Contrôleur `celebration` : l'action `play`, dont les paramètres `message`, `effect`,
`focus` et `reaction` remplacent les props, et l'action `toggleSound` ; l'événement DOM `celebrate`, émis sur n'importe
quel élément ou sur la fenêtre, dont le `detail` peut donner un `message`, un `effect`, un `focus`, sélecteur ou élément,
et une `reaction` ; un `<turbo-stream action="celebrate">`, qu'écrit `celebrate()` ; les événements `celebration:start` et `celebration:end`.
Là où le mouvement est réduit, par le système ou par `data-motion="reduce"` sur un ancêtre, ou quand la personne a choisi
`data-celebrations="none"`, le message seul ; `data-celebrations="discreet"` dessine 30 % des pièces pendant 60 % de la
durée, tout comme les célébrations d'une session après la sixième, celles après la troisième dessinant la moitié des
pièces pendant 80 % de la durée. Un appareil de quatre cœurs ou moins, de deux gigaoctets ou moins, ou qui économise les
données dessine moins de pièces. Une seule animation à la fois sur la page ; le canvas posé sur la page par le CSSOM,
sans prendre de clic, peint dans un worker sur un `OffscreenCanvas` là où le navigateur le permet, sur la page sinon,
suspendu tant que l'onglet est caché, et retiré à la fin ou quand l'élément quitte la page ; les couleurs celles de
`--phil-color-brand-fill-loud`, `--phil-color-success-fill-loud`, `--phil-color-warning-fill-loud`,
`--phil-color-danger-fill-loud` et `--phil-color-info-fill-loud`, résolues là où se trouve le canvas, puis résolues de
nouveau quand le schéma de couleurs ou un attribut de la racine change pendant qu'elle joue. La `wave` ne dessine rien :
elle soulève les enfants de son focus, ou de `main`, 24 au plus, par des animations de l'API Web Animations ajoutées à
leurs transformations. Un `drum-roll` dit son message quand son roulement finit, à 70 % de la durée. Les
messages qui arrivent pendant qu'un autre attend sont dits avec lui. Les images de
`shapes` et de `mascot` sont chargées à la connexion, et dessinées en images matricielles de 128 pixels de large ;
`autoplay` les attend. Ses sons, produits par l'API Web Audio, jouent une fois que la personne les a activés, gardés sous
`phil-celebrations-sound` dans le stockage local, et jamais avant un geste sur la page ; avec `vibrate`,
`navigator.vibrate()` là où il existe, quand quelque chose est dessiné.

| Prop | Par défaut | |
|---|---|---|
| `message` | `''` | Les mots de la victoire, dits quand elle joue, et affichés là où le mouvement est réduit |
| `messages` | `[]` | Des mots dits à tour de rôle quand il n'y a pas de `message`, un au hasard chaque fois, différent du dernier ; `celebration_messages()` en donne un ensemble en anglais ou en français |
| `effect` | `confetti` | Ce qui est dessiné : `confetti`, `fireworks`, `lasers`, `balloons`, `shooting-stars`, `streamers`, `coins`, `bubbles`, `aurora`, `spotlight`, `trophy`, `wave`, `rocket`, `rainbow`, `drum-roll`, `applause`, `reactions`, `shapes` ou `mascot` ; `confetti` pour tout autre nom |
| `autoplay` | `false` | Si elle joue dès que la page l'affiche, le message, ou le premier des messages, écrit dans la page dès le départ |
| `duration` | `2500` | La durée de l'animation, en millisecondes, que le contrôleur garde entre 600 et 4000 |
| `focus` | `''` | Le sélecteur de ce qu'éclaire `spotlight`, de l'endroit où se pose `trophy`, où décolle `rocket` et où roule `drum-roll`, et dont `wave` soulève les enfants ; le milieu de l'écran, ou `main` pour la vague, sans lui |
| `reaction` | `''` | Ce que fait pleuvoir `reactions`, un émoji ou un mot court, huit caractères au plus ; 🎉 sans lui |
| `shapes` | `[]` | Les adresses des images dans lesquelles tombe `shapes`, huit au plus ; des bandes de papier sans elles |
| `mascot` | `''` | L'adresse de l'image que `mascot` fait sauter à travers l'écran ; un petit personnage au chapeau pointu sans elle |
| `vibrate` | `false` | Si un appareil qui le peut vibre brièvement quand quelque chose est dessiné |
| `sounds` | `false` | Si le bouton des sons est affiché ; muette jusqu'à ce que la personne les active |
| `soundLabel` | `null` | Le libellé du bouton des sons ; `celebration.sounds` quand il est nul |

| Fonction Twig | |
|---|---|
| `celebrate(message, effect, focus, reaction)` | Un `<turbo-stream action="celebrate">` avec les valeurs données, chacune échappée, un effet inconnu écrit `confetti` ; dans une réponse Turbo Stream, sur un sujet Mercure ou dans la page, il joue la `Celebration` de la page |
| `celebration_messages(locale)` | Les mots de louange d'une locale, ou de la requête, en anglais ou en français, l'anglais pour toute autre langue |

## SeasonalDecor

`<twig:SeasonalDecor>` : rien pour un décor inconnu ; sinon un `div` de `data-slot` `seasonal-decor`, qui ne prend
aucune place : le coquelicot, un `svg` de `data-slot` `seasonal-decor-poppy` fixé dans un coin, pour le décor `poppy` ;
le `template` de son canvas, de `data-slot` `seasonal-decor-canvas`, et celui d'un œuf, un bouton de `data-slot`
`seasonal-decor-egg` ; le paragraphe de `data-slot` `seasonal-decor-counter`, une région active polie ; le bouton de
`data-slot` `seasonal-decor-close`, caché jusqu'à ce que le contrôleur le montre. Contrôleur `seasonal-decor` : l'action
`close`, et un clic sur chaque œuf, qui écoute lui-même, les nids se trouvant hors du contrôleur ; les événements
`seasonal-decor:closed`, `seasonal-decor:found`, dont le `detail` donne `found` et `total`, `seasonal-decor:hunted` et
`seasonal-decor:code` ; l'événement DOM `celebrate` sur la fenêtre quand le dernier œuf est trouvé et quand le code est
tapé. Les pièces bougent pendant la `duration` et s'estompent pendant ses 1,5 dernières secondes ; une image fixe là où
le mouvement est réduit, par le système ou par `data-motion="reduce"` sur un ancêtre, ou un jour sobre ; rien quand la
personne a choisi `data-celebrations="none"`, sauf un décor sobre. La fermeture et les œufs trouvés sont retenus dans le
stockage local sous `phil-seasonal-decor:closed:<holiday>` et `phil-seasonal-decor:eggs:<holiday>`.

| Prop | Par défaut | |
|---|---|---|
| `decor` | `''` | Ce qui est dessiné : `snow`, `hearts`, `clovers`, `eggs`, `bats`, `leaves`, `petals`, `lanterns`, `maple-leaves`, `fleurs-de-lis` ou `poppy` ; rien pour tout autre nom |
| `holiday` | `''` | Sous quoi la fermeture et les œufs trouvés sont retenus, en règle générale `seasonal_decor().id` ; pour la page seule sans lui |
| `sober` | `false` | Un jour du souvenir : une image fixe, pas de chasse, pas de code ; toujours pour le coquelicot |
| `closeLabel` | `null` | Le nom du bouton qui le ferme ; `seasonal_decor.close` quand il est nul |
| `eggs` | `0` | Combien d'œufs se cachent dans les éléments marqués `data-egg-nest`, dans le décor sans eux |
| `eggLabel` | `null` | Le nom de chaque œuf ; `seasonal_decor.egg` quand il est nul |
| `counter` | `null` | Ce que dit la chasse à chaque œuf trouvé ; `seasonal_decor.counter` quand il est nul |
| `hunted` | `null` | Ce qui est dit, et célébré, quand le dernier œuf est trouvé ; `seasonal_decor.hunted` quand il est nul |
| `code` | Le code Konami | Les touches du code secret, séparées par des espaces, comme les nomme `KeyboardEvent.key` ; aucune quand il est vide |
| `codeMessage` | `null` | Ce que dit la `Celebration` de la page quand le code est tapé ; `seasonal_decor.code` quand il est nul |
| `codeEffect` | `fireworks` | L'effet qu'elle joue alors, et quand le dernier œuf est trouvé |
| `duration` | `12000` | Combien de temps le décor bouge, en millisecondes, que le contrôleur garde entre 2000 et 15000 |

| Fonction Twig | |
|---|---|
| `seasonal_decor(at)` | La fête où tombe un moment, l'heure du service `clock` sans argument (`Clock::get()` de Symfony sans ce service), une date ou un texte lu dans le fuseau horaire de `phil_ux_kit.seasonal.time_zone` : ses `key`, `title`, `decor`, `sober`, `start` et `id`, la clé et le premier jour ; une fête sobre d'abord, puis la première de la liste ; null un jour sans fête, ou tant que `phil_ux_kit.seasonal.enabled` est false, ce qu'il est par défaut |

## Podium

`<twig:Podium>` : un `div` de `data-slot` `podium` : la liste ordonnée de `data-slot` `podium-places`, nommée par
`label`, des trois premiers de `places`, chacun un `podium-place` avec son `data-place`, son nom, `podium-name`, son
score, `podium-score`, quand il en a un, et sa marche, `podium-step`, cachée aux lecteurs d'écran ; ce qui suit, dans
son bloc `content` ; le paragraphe de `data-slot` `podium-message`, une région active polie. Contrôleur `podium` :
l'action `rise` ; `data-state` sur le podium, `waiting`, puis `rising`, puis `risen` 1,2 seconde plus tard pour trois
places, la troisième montant la première ; l'événement `podium:risen` et, avec un `effect`, l'événement DOM `celebrate`
sur la fenêtre. Là où le mouvement est réduit, par le système ou par `data-motion="reduce"` sur un ancêtre, les places
sont debout dès le départ.

| Prop | Par défaut | |
|---|---|---|
| `places` | `[]` | Les trois premiers du classement, dans leur ordre, chacun un `name` et un `score` facultatif ; les suivants laissés de côté |
| `label` | `null` | Le nom de la liste, pour les lecteurs d'écran ; `podium.label` quand il est nul |
| `message` | `''` | Ce qui est dit une fois qu'ils sont debout sur leurs marches |
| `effect` | `''` | L'effet que joue la `Celebration` de la page une fois qu'ils sont debout ; aucun quand il est vide |
| `autoplay` | `true` | Si elles montent dès que le podium entre dans la vue ; sinon par l'action `podium#rise` |

## ScratchCard

`<twig:ScratchCard>` : un `div` de `data-slot` `scratch-card` : le prix, dans son bloc `content`, dans un `div` de
`data-slot` `scratch-card-prize` ; le `template` de sa couverture, un canvas de `data-slot` `scratch-card-cover` ; le
bouton de `data-slot` `scratch-card-button`, caché jusqu'à ce que le contrôleur le montre ; le paragraphe de `data-slot`
`scratch-card-message`, une région active polie. Contrôleur `scratch-card` : les actions `press`, `scratch` et `release`
du pointeur sur la couverture, et `reveal` ; l'événement `scratch-card:revealed` et, avec un `effect`, l'événement DOM
`celebrate` sur la fenêtre. Tant qu'il est couvert, le prix est `aria-hidden` et `inert` ; la part grattée est comptée
sur une grille de 12 par 8 cellules ; une fois révélée, la couverture s'estompe en 300 millisecondes, d'un coup là où le
mouvement est réduit, et le focus passe au prix quand il était sur le bouton. La couverture est peinte en
`--phil-color-neutral-fill-loud`.

| Prop | Par défaut | |
|---|---|---|
| `label` | `null` | Les mots du bouton qui révèle le prix d'un coup ; `scratch_card.reveal` quand il est nul |
| `message` | `''` | Ce qui est dit une fois le prix révélé ; son texte quand il est vide |
| `threshold` | `50` | La part de la couverture, en pourcentage, qui révèle le prix une fois grattée, gardée entre 10 et 90 |
| `effect` | `''` | L'effet que joue la `Celebration` de la page une fois le prix révélé ; aucun quand il est vide |

## AnimatedButton

`<twig:AnimatedButton>` : un `button`, ou un `a` avec `href`, de classe `isAnimatedButton` ; aucun contrôleur.

| Prop | Par défaut | |
|---|---|---|
| `effect` | `shine` | Comment il bouge |
| `href` | `null` | Où mène le lien ; un bouton quand il est nul |
| `type` | `button` | Le type du bouton |
| `loading` | `false` | Si ce qu'il a lancé est encore en cours |

## Stepper

`<twig:Stepper>` : un `ol` de `data-slot` `stepper`, qui contient des `<twig:Stepper:Item>`, un `li` de `data-slot`
`stepper-item`.

| Prop | Par défaut | |
|---|---|---|
| `label` | `null` | Ce que les lecteurs d'écran appellent la liste des étapes |

`<twig:Stepper:Item>` :

| Prop | Par défaut | |
|---|---|---|
| `state` | `upcoming` | Où en est le processus à cette étape |
| `href` | `null` | Où mène l'étape, quand on peut y revenir |
| `doneLabel` | `null` | Ce que lisent les lecteurs d'écran avant le nom d'une étape terminée |

## ActivityCalendar

`<twig:ActivityCalendar>` : un `div` de `data-slot` `activity-calendar`, qui contient le `ol` de `data-slot`
`activity-calendar-days` et la légende.

| Prop | Par défaut | |
|---|---|---|
| `days` | requis | Les jours dans l'ordre, chacun un tableau de `level`, de 0 à 4, et de `label` |
| `label` | requis | Ce que les lecteurs d'écran appellent le calendrier |
| `offset` | `0` | Les cases vides avant le premier jour, de 0 à 6, pour qu'il tombe sur son jour de la semaine |
| `lessLabel` | `null` | Le mot du bas de la légende, qui demande les deux bouts |
| `moreLabel` | `null` | Le mot du haut de la légende, qui demande les deux bouts |

## Tree

`<twig:Tree>` : un `ul` de `data-slot` `tree`, qui contient des `<twig:Tree:Item>`, un `li` de `data-slot` `tree-item`.
Contrôleur `tree` : les actions `navigate` et `activate`, les cibles `item`, `toggle` et `link`, l'événement
`tree:select`, dont le `detail.value` est la valeur de l'élément.

| Prop | Par défaut | |
|---|---|---|
| `label` | requis | Ce que les lecteurs d'écran appellent l'arbre |

`<twig:Tree:Item>` :

| Prop | Par défaut | |
|---|---|---|
| `label` | requis | Le nom de l'élément |
| `value` | `null` | Ce que porte l'événement `tree:select` ; le nom quand il est nul |
| `branch` | `false` | Si l'élément en contient d'autres, écrits comme son contenu |
| `expanded` | `false` | Si la branche montre ce qu'elle contient au départ |
| `selected` | `false` | Si l'élément est celui qui est choisi |
| `href` | `null` | Où mène l'élément |

## Rating

`<twig:Rating>` : un `fieldset` de boutons radio avec un `name`, un `span` de `role="img"` sans lui, tous deux de
`data-slot` `rating` ; aucun contrôleur.

| Prop | Par défaut | |
|---|---|---|
| `label` | requis | Ce qui est noté |
| `name` | `null` | Le nom du champ ; en lecture seule quand il est nul |
| `value` | `0` | La valeur |
| `max` | `5` | Combien d'étoiles, jusqu'à dix |
| `starLabel` | `null` | Ce que lisent les lecteurs d'écran pour une note, `{value}` et `{max}` remplacés ; `rating.star` quand il est nul |
| `clearLabel` | `null` | Le choix d'aucune étoile, qui rend la note facultative ; aucun quand il est nul, ou quand une note est requise |
| `required` | `false` | Si une note doit être donnée ; l'emporte sur `clearLabel` |
| `disabled` | `false` | Si la note ne peut pas être changée pour l'instant |

Dans un formulaire, une note entre deux étoiles reste un choix à part, en mots, jusqu'à ce qu'une étoile soit choisie.
`required` l'emporte sur `clearLabel`. En lecture seule, les étoiles sont dessinées à la demie la plus proche, et la
note exacte est lue.

## NumberInput

`<twig:NumberInput>` : un `div` de `data-slot` `number-input`. Contrôleur `number-input` : les actions `decrement`,
`increment` et `refresh`. Un bouton qui n'a plus de pas à donner est `aria-disabled` et garde le focus ; les deux sont
`disabled` avec le champ. Avec `step` à `any`, chacun ajoute ou retire un, jusqu'à la limite.

| Prop | Par défaut | |
|---|---|---|
| `id` | `null` | L'identifiant du champ, pour un `label` à côté ; le `for` d'un `Field` autour quand il est nul |
| `name` | `null` | Le nom du champ |
| `value` | `null` | La valeur |
| `min` | `null` | La plus petite valeur |
| `max` | `null` | La plus grande valeur |
| `step` | `1` | Le pas, ou `any` |
| `label` | `null` | Ce que les lecteurs d'écran appellent le champ, sans `label` à côté |
| `decrementLabel` | `null` | Le nom du bouton qui baisse la valeur ; `number_input.decrement` quand il est nul |
| `incrementLabel` | `null` | Le nom du bouton qui monte la valeur ; `number_input.increment` quand il est nul |
| `required` | `false` | Si une valeur doit être donnée |
| `disabled` | `false` | Si le champ ne peut pas être changé pour l'instant |

## FileInput

`<twig:FileInput>` : un `div` de `data-slot` `file-input`. Contrôleur `file-input` : les actions `over`, `leave`,
`drop`, `list` et `clear`, la classe `dragging` ; chaque fichier qu'il liste est un `li` de `data-slot`
`file-input-item`. Ses limites servent le lecteur ; le serveur valide ce qu'il reçoit.

| Prop | Par défaut | |
|---|---|---|
| `name` | requis | Le nom du champ |
| `label` | requis | Ce que dit la zone |
| `hint` | `null` | Une seconde ligne dans la zone : les types et la taille attendus |
| `id` | `null` | L'identifiant du champ ; le `for` d'un `Field` autour quand il est nul |
| `accept` | `null` | Les types acceptés, tels que l'attribut `accept` les écrit |
| `multiple` | `false` | Si plusieurs fichiers peuvent être donnés |
| `maxSize` | `0` | Le plus gros fichier accepté, en octets ; 0 pour aucune limite |
| `rejectedLabel` | `null` | Ce qui est dit des fichiers laissés de côté, `{count}` remplacé ; `file_input.rejected` quand il est nul |
| `clearLabel` | `null` | Le bouton qui vide le champ ; `file_input.clear` quand il est nul |
| `required` | `false` | Si un fichier doit être donné |
| `disabled` | `false` | Si le champ ne peut pas être changé pour l'instant |

## Tag

`<twig:Tag>` : un `span` de `data-slot` `tag`. Contrôleur `tag`, quand elle peut être retirée : l'action `remove`,
l'événement `tag:remove`, qui peut être annulé et dont le `detail.name` est la valeur de l'étiquette.

| Prop | Par défaut | |
|---|---|---|
| `label` | requis | Ce que dit l'étiquette |
| `removable` | `false` | Si elle peut être retirée |
| `name` | `null` | Le nom d'un champ caché qui porte l'étiquette dans un formulaire |
| `value` | `null` | Ce que portent le champ et l'événement ; le libellé quand il est nul |
| `removeLabel` | `null` | Le nom du bouton, `{label}` remplacé ; `tag.remove` quand il est nul |

## RelativeTime

`<twig:RelativeTime>` : un `time` sans classe, le moment écrit en entier par ICU, puis comme le temps écoulé depuis
maintenant par le contrôleur `relative-time`, sur une seule minuterie, relancée quand la page revient. La date suit en
texte caché, jamais dans un `title`. Les mots viennent du noyau `relative_time_core.js`.

| Prop | Par défaut | |
|---|---|---|
| `datetime` | `null` | Le moment ; rien n'est écrit quand il est nul ou vide |
| `dateStyle` | `medium` | Comment le serveur écrit la date : `short`, `medium`, `long` ou `full` |
| `timeStyle` | `short` | Comment le serveur écrit l'heure : `none`, `short` ou `medium` |
| `timezone` | `null` | Le fuseau dans lequel le serveur écrit le moment ; celui de Twig quand il est nul |
| `locale` | `null` | La langue du texte, écrite dans `lang` ; celle de la page quand elle est nulle |
| `length` | `long` | La longueur des mots |
| `limit` | `0` | Jusqu'à quel âge un moment reste relatif, en secondes ; 0 pour toujours |

## Link

`<twig:Link>` : un `a`, sans classe dans une phrase.

| Prop | Par défaut | |
|---|---|---|
| `href` | requis | L'adresse où mène le lien |
| `isInline` | `true` | Si le lien fait partie d'une phrase, souligné ; faux pour un lien seul, de classe `isStandalone` |
| `isExternal` | `false` | Une nouvelle fenêtre, `rel="external noopener"`, et les mots cachés `link.external` |
| `isWanted` | `false` | Une page encore à créer : la classe `isWanted` et les mots cachés `link.wanted` |

## Highlight

`<twig:Highlight>` : un texte dont les mots cherchés sont dans des éléments `mark`, écrit par le filtre
`highlight_terms`. Un script fait de même avec `highlight()` de `highlight_core.js`, qui donne des morceaux de texte,
jamais de HTML.

| Prop | Par défaut | |
|---|---|---|
| `text` | `null` | Le texte, échappé ; rien n'est écrit quand il est nul ou vide |
| `terms` | `null` | Les mots à marquer, séparés par des espaces, ou une liste de mots et d'expressions ; la casse, les accents et les ligatures ne comptent pas |
| `isWholeWord` | `true` | Si un terme n'est marqué que comme mot entier |

## Les filtres de nombres et de textes

Des filtres du bundle, pour ce que Twig et `twig/intl-extra` n'écrivent pas. ICU les écrit dans la langue donnée en
dernier, ou dans celle de la page ; une valeur absente n'écrit rien.

| Filtre | Exemple | |
|---|---|---|
| `signed` | `{{ -5\|signed }}` : `−5` | Le signe toujours, le moins en vrai signe, U+2212 |
| `value_change` | `{{ 12\|value_change(7) }}` : `12 ➜ 7 (−5)` | La flèche est lue comme un mot, `value_change.becomes` |
| `number_compact` | `{{ 1234\|number_compact }}` : `1,2 k` | L'unité dans un `abbr` qui la dit en entier |
| `bytes` | `{{ 3400000\|bytes }}` : `3,4 Mo` | Des unités décimales, un kilooctet valant 1 000 octets, dans un `abbr` |
| `duration_long` | `{{ 5400\|duration_long }}` : `1 h 30 min` | À partir de secondes, jusqu'aux jours ; une durée négative échoue |
| `highlight_terms` | `{{ title\|highlight_terms(query) }}` | Le texte de `Highlight` |

## Time

`<twig:Time>` : un `time` sans classe, habillé par la base de `phil/ux-css`, son texte écrit par `format_datetime` de `twig/intl-extra`, son
`datetime` l'instant avec son décalage, ou le jour pour une date seule ; rien pour un moment manquant. Avec `isLocal`,
contrôleur `time`, qui réécrit le moment une fois dans le fuseau du navigateur, par son noyau `time_core.js`. Le fuseau
et l'heure du lecteur sont dits par les messages `time.zone` et `time.local` du domaine `phil_ux_kit`.

| Prop | Par défaut | |
|---|---|---|
| `datetime` | `null` | Le moment ; rien n'est écrit quand il est nul ou vide |
| `dateStyle` | `medium` | `none`, `short`, `medium`, `long` ou `full` |
| `timeStyle` | `none` | `none`, `short` ou `medium` |
| `timezone` | `null` | Le fuseau dans lequel le serveur écrit le moment ; celui de Twig quand il est nul |
| `hasZone` | `false` | Si le fuseau est nommé après l'heure |
| `zoneStyle` | `short` | `short` ou `long` |
| `locale` | `null` | La langue du texte, écrite dans `lang` ; celle de la page quand elle est nulle |
| `isLocal` | `false` | Si le contrôleur réécrit le moment dans le fuseau du navigateur |

## ProgressRing

`<twig:ProgressRing>` : un `div` de `role="progressbar"` et de `data-slot` `progress-ring` ; aucun contrôleur.

| Prop | Par défaut | |
|---|---|---|
| `label` | requis | Ce qui progresse |
| `value` | `null` | Où il en est ; inconnu quand il est nul |
| `max` | `100` | La valeur à la fin |
| `text` | `null` | Ce que dit le centre à la place du pourcentage |

## Sparkline

`<twig:Sparkline>` : un `svg` de `role="img"` et de `data-slot` `sparkline`, dessiné par le serveur ; rien n'est écrit
sans valeurs. Les 365 dernières valeurs sont gardées.

| Prop | Par défaut | |
|---|---|---|
| `values` | requis | Les valeurs, les plus anciennes d'abord |
| `label` | requis | Ce que dit la ligne, lu par les lecteurs d'écran |
| `width` | `96` | La largeur du dessin |
| `height` | `24` | La hauteur du dessin |
| `area` | `false` | Si l'aire sous la ligne est remplie |

## BeforeAfter

`<twig:BeforeAfter>` : un `div` de `data-slot` `before-after`, avec les blocs `before` et `after`. Contrôleur
`before-after` : l'action `move`, les cibles `range` et `before`.

| Prop | Par défaut | |
|---|---|---|
| `label` | requis | Ce que déplace le curseur, lu par les lecteurs d'écran |
| `position` | `50` | Où commence la coupe, en pourcentage |

## Chart

`<twig:Chart>` : une `figure` de `data-slot` `chart`, sa légende, le dessin en SVG caché aux lecteurs d'écran, une
légende des séries quand il y en a plusieurs, et le tableau des valeurs. L'échelle est arrondie à des pas de 1, 2 ou 5
fois une puissance de dix, de quatre à six quelles que soient les valeurs ; une valeur absente coupe la ligne, une
valeur seule entre deux absentes est un point. Les 366 dernières étiquettes et les six premières séries sont gardées.
Chaque série prend une tonalité, `isPrimary`, `isInfo`, `isSuccess`, `isWarning`, `isDanger` puis `isNeutral`, et à
partir de la deuxième, sa ligne un tiret à elle.

| Prop | Par défaut | |
|---|---|---|
| `label` | requis | Ce que montre le graphique, sa légende |
| `labels` | requis | Les étiquettes le long de l'axe horizontal, les plus anciennes d'abord |
| `series` | requis | Les séries, chacune un tableau de son `label` et de ses `values` |
| `type` | `'bar'` | `bar` ou `line` |
| `width`, `height` | `640`, `320` | La taille du dessin, qui rétrécit à sa boîte |
| `tableLabel` | `null` | Le résumé d'un dévoilement qui montre le tableau ; sans lui, seuls les lecteurs d'écran le lisent |

## ThemeSwitcher

`<twig:ThemeSwitcher>` : un `fieldset` de classe `isThemeSwitcher` et de `data-slot` `toggle-group`, caché jusqu'à ce
que son contrôleur démarre, sa légende lue par les lecteurs d'écran seuls et trois étiquettes `toggle` autour de leurs
boutons radio, `light`, `dark` et `system`, le dernier coché. Contrôleur `theme-switcher` : l'action `choose`, les
cibles `option`, l'événement `theme-switcher:change`, dont `detail.theme` est le choix. Le choix est gardé dans le
`localStorage` du navigateur sous `storageKey` et écrit sur la racine comme `data-theme`, que phil-ux lit ; `system`
retire les deux, et la page suit de nouveau `prefers-color-scheme`. Un choix fait dans un autre onglet est suivi, comme un stockage qu'on y vide. Là où
le stockage est refusé, le choix ne vaut que pour la page.

| Prop | Par défaut | |
|---|---|---|
| `label` | `null` | Ce que les lecteurs d'écran appellent le groupe ; `theme_switcher.label` quand il est nul |
| `lightLabel` | `null` | Le nom du schéma clair ; `theme_switcher.light` quand il est nul |
| `darkLabel` | `null` | Le nom du schéma sombre ; `theme_switcher.dark` quand il est nul |
| `systemLabel` | `null` | Le nom du schéma du système ; `theme_switcher.system` quand il est nul |
| `name` | `theme` | Le nom des boutons radio, unique dans la page |
| `storageKey` | `theme` | La clé du choix dans le stockage du navigateur, la même que celle du script |
| `isScoped` | `false` | S'il change une partie de la page, claire ou sombre, et ne garde rien |
| `scope` | `null` | L'identifiant de cette partie ; sans lui, le rendu échoue quand `isScoped` est vrai |
| `theme` | `light` | Le schéma coché au départ avec `isScoped`, `light` ou `dark` |

Avec `isScoped`, il n'y a pas de choix du système, `data-theme` s'écrit sur l'élément de la page dont l'identifiant est
`scope`, et le stockage n'est ni lu ni écrit. L'événement porte cet identifiant dans `detail.scope`, ce qui le distingue
d'un changement de toute la page. Le groupe reste caché tant que l'élément n'est pas dans la page.

`<twig:ThemeSwitcher:Script>`, dans le `head` avant les feuilles de style : un script en ligne classique, exécuté avant
la première peinture, qui écrit le schéma gardé sur la racine, pour que la page ne clignote jamais dans l'autre. Son
texte ne change jamais : une politique de sécurité du contenu l'autorise par son empreinte,
`'sha256-H4rtu+mjeozEL6qbMxmp6ImhtKrOXaaLCG7dH9fc88E='` dans `script-src`, ou par le nonce de la requête.

| Prop | Par défaut | |
|---|---|---|
| `storageKey` | `theme` | La clé du choix dans le stockage du navigateur, la même que celle du sélecteur |
| `nonce` | `null` | Le nonce de la politique de sécurité du contenu de la requête |

## Playground

`<twig:Playground>` : un formulaire des propriétés que le lecteur peut changer, au-dessus d'un `Preview` dont le
contenu est l'exemple rendu avec ses choix. Le formulaire part en GET vers `action`, une page qui rend le même bac à
sable : avec le contrôleur, seuls la scène et le code de cette page remplacent ceux de l'écran ; sans script, un
bouton l'ouvre. L'état dit que l'exemple est à jour, ou qu'il n'a pas pu l'être. Contrôleur `playground` : l'action
`update`, les cibles `form` et `status`.

| Prop | Par défaut | |
|---|---|---|
| `id` | `required` | Un identifiant unique, le même dans la page d'`action` |
| `title` | `required` | Le titre de l'exemple, qui le nomme |
| `action` | `required` | L'URL, sans paramètres, de la page qui rend ce bac à sable avec les choix, `props[nom]` dans ses paramètres |
| `controls` | `[]` | Les contrôles, chacun un tableau de `name`, `type`, `bool` ou `choice`, `values`, les textes d'un choix, et `value`, la valeur courante |
| `code` | `null` | Le code de l'exemple tel que choisi ; aucun quand il est nul |
| `theme` | `light` | Le schéma de la scène au départ, `light` ou `dark` |
| `level` | `3` | Le niveau du titre, de 1 à 6 |
| `lang` | `null` | La langue de la scène, là où elle n'est pas celle de la page |

Un choix est un texte du lecteur : la page doit garder les valeurs qu'elle offre et ignorer toute autre.

## Preview

`<twig:Preview>` : une `section` nommée par son titre, `data-slot="preview"`, pour les pages qui montrent des composants.
Son contenu est la scène, dans le schéma `theme`, qu'un `ThemeSwitcher` limité à elle change à part de la page. `code`
s'affiche comme du texte dans un `Collapsible` replié, avec un `CopyButton` ; le filtre `highlight` de
`phil/highlight-bundle` le colore là où il est installé. Avec `src`, la scène est une page du site dans un `iframe`, dont
le lecteur change la largeur : trois boutons, 320 pixels, 768 pixels et toute la largeur, et un `separator` que déplacent
les flèches, Début et Fin, ou le glissement. Contrôleur `preview`, avec `src` seulement : les actions `size`, `press`,
`grab`, `drag`, `drop` et `paint`, les cibles `stage`, `frame`, `handle` et `sizes`.

| Prop | Par défaut | |
|---|---|---|
| `id` | `required` | Un identifiant unique, valide dans un sélecteur CSS, par lequel commencent tous les autres de l'exemple |
| `title` | `required` | Le titre de l'exemple, qui le nomme ainsi que le cadre |
| `code` | `null` | Le code à montrer et à copier ; aucun quand il est nul |
| `language` | `twig` | La langue du code, pour ses couleurs |
| `theme` | `light` | Le schéma de la scène au départ, `light` ou `dark` |
| `isOpen` | `false` | Si le code est déplié au départ |
| `level` | `3` | Le niveau du titre, de 1 à 6 |
| `src` | `null` | L'URL d'une page du site à montrer dans un cadre que le lecteur redimensionne, à la place du contenu |
| `lang` | `null` | La langue de la scène, là où elle n'est pas celle de la page |

La page du cadre doit laisser le site l'encadrer : `frame-ancestors 'self'`, ou `X-Frame-Options: SAMEORIGIN`. Le schéma
de la scène s'écrit sur sa racine quand elle vient de la même origine ; une page d'ailleurs garde le sien.

## StickyHeader

`<twig:StickyHeader>` : un `header` de classe `isStickyHeader`, gardé en haut de l'écran pendant que la page défile, son
bloc `content` contenant la marque, la navigation et les actions. Contrôleur `sticky-header` : il garde
`--phil-sticky-header-size` sur la racine à la hauteur de l'en-tête, que lit le remplissage de défilement de la racine,
de sorte qu'un lien vers une ancre et le focus déplacé par le clavier s'arrêtent sous l'en-tête (critère de succès
2.4.11). Quand l'en-tête grandit par-dessus l'élément qui a le focus, la page défile pour le montrer. Avec
`hideOnScroll`, de classe `hasHideOnScroll`, l'en-tête glisse hors de l'écran pendant que le lecteur défile vers le bas
au-delà de lui et revient quand il remonte ou atteint le haut. Caché, il est `inert` et marqué `data-hidden` : ses liens
ne s'atteignent pas au clavier et ne sont pas lus par les lecteurs d'écran. Il ne glisse jamais là où le mouvement est
réduit, par le système ou par `data-motion="reduce"` sur un ancêtre, ni pendant qu'il a le focus.

| Prop | Par défaut | |
|---|---|---|
| `hideOnScroll` | `false` | S'il glisse hors de l'écran pendant que le lecteur défile vers le bas |
| `threshold` | `8` | De combien la page défile, en pixels CSS, avant que l'en-tête glisse ou revienne |

## Timeline

`<twig:Timeline>` : un `ol` de `data-slot` `timeline`, contenant des `<twig:Timeline:Item>`, un `li` de `data-slot`
`timeline-item` : sa date, un `time` de `data-slot` `timeline-date`, puis son bloc `content` dans un `div` de
`data-slot` `timeline-content`. Les entrées gardent l'ordre où elles sont données ; la ligne et les marqueurs sont
dessinés par la feuille de style.

| Prop | Par défaut | |
|---|---|---|
| `label` | `null` | Ce que les lecteurs d'écran appellent la liste des entrées |

`<twig:Timeline:Item>` :

| Prop | Par défaut | |
|---|---|---|
| `datetime` | requis | Le moment de l'entrée, un `DateTimeInterface` ou une chaîne que lit le filtre `date` |
| `format` | `Y-m-d` | La date écrite, dans le format du filtre `date` |
| `dateLabel` | `null` | La date écrite à la place, comme une saison ou une année |
| `allDay` | `true` | Si le `datetime` du `time` est le jour seul, `Y-m-d`, plutôt que le moment avec son décalage |
