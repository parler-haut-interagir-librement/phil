<!-- phil-dev source-sha256=4b238e07c7d25afd2672ea66ac99621df9d76e63b7219b4ee401837098b5cdb5 -->
# Composants

Ce que la base sans classe ne peut pas deviner, dans la couche `phil.components`, et les utilitaires, en tout dernier.
Chaque classe dit ce qu'est l'élément ou ce qu'il a ; les recettes du kit PHIL UX écrivent ces noms, et seuls Twig et
Stimulus viennent avec elles.

Un nom qui commence par `is` ou `has` est une classe. Tout autre, comme `tabs` ou `date-picker-day`, est une valeur de
`data-slot`, qui nomme un composant ou l'une de ses parties : `<div data-slot="tabs">`. Ses règles sont sous
`:where()` : une seule classe d'un site suffit à les remplacer.

## Tonalités et tailles

Une tonalité est une classe qui définit six couleurs — le remplissage, la bordure et la couleur sur ce remplissage,
chacun discret ou fort — sur tout composant qui les lit. Elle fonctionne aussi bien sur un bouton, une pastille et une
alerte, et un bouton dans un avis coloré garde la sienne.

| Tonalité | Rôle de la grille |
|---|---|
| `isPrimary` | brand |
| `isNeutral` | neutral |
| `isDanger` | danger |
| `isSuccess` | success |
| `isWarning` | warning |
| `isInfo` | info |

`isSmall` et `isLarge` définissent la hauteur du contrôle (`--phil-control-sm` ou `-lg`), son remplissage et la taille
de son texte. Elles s'héritent : sur un formulaire ou une barre d'outils, elles dimensionnent chaque contrôle qu'il
contient.

## Boutons

Un `button`, un champ de soumission et un élément de `role="button"` sont pleins et dans la marque sans classe ;
`isButton` donne la même apparence à un lien ou à un `summary`. Les classes se combinent : `isDanger isOutline` est un
contour rouge.

| Classe | Ce qu'elle fait |
|---|---|
| `isButton` | L'apparence d'un bouton, sur un élément qui n'en est pas un |
| `isPrimary` | Le plein de la marque, le défaut dit tout haut |
| `isSecondary` | Le remplissage discret de la tonalité, neutre par défaut |
| `isGhost` | Aucun remplissage tant que le pointeur n'est pas dessus, neutre par défaut |
| `isOutline` | Une bordure forte et aucun remplissage, dans la tonalité du bouton |
| `isLink` | Ni remplissage ni bordure, souligné dans la couleur des liens ; sur une pastille aussi |
| `isDanger` | La tonalité de danger, pour ce qui détruit |
| `isSmall`, `isLarge` | Un contrôle de 2rem ou de 3.25rem ; le défaut est la cible tactile de 2.75rem |
| `isLoading` | Un indicateur de chargement par-dessus le contenu, qui garde sa place ; pas de pointeur. Sur toute boîte positionnée, les boutons cachant leur libellé ; un bouton marqué `aria-busy="true"` le prend sans classe |
| `hasIcon` | Dimensionne un `svg` ou une `img` enfant à 1.25em |
| `isIconOnly` | Un bouton carré, son nom dans `aria-label` |

`aria-pressed="true"` et `aria-current` font passer un bouton au remplissage discret avec une bordure forte, quelle que
soit son apparence. Un survol ou un appui mêle le remplissage vers la couleur du texte, ce qui élève son contraste avec
le libellé. Les propriétés personnalisées `--phil-button-fill`, `--phil-button-fill-hover`, `--phil-button-fill-active`,
`--phil-button-on` et `--phil-button-border` changent un bouton.

`button-group` joint des boutons côte à côte, qui partagent leurs bordures, celui qui a le focus ou qui est enfoncé
au-dessus de ses voisins ; `isVertical` les empile. `button-group-text` est du texte simple parmi eux, à leur hauteur.

## Pastilles et alertes

`isBadge` : un état court, neutre et discret par défaut ; `isLoud` le rend plein et `isOutline` ne garde que sa
bordure. Sa couleur et celle de sa bordure sont `--phil-badge-color`, posée par une classe, ou la couleur de son
`data-color`, lue par un `attr()` typé là où le navigateur en lit un, Chromium 133 et suivants : aucun attribut `style`.
La couleur de `data-color` garde sa teinte, assombrie dans le schéma clair ou éclaircie dans le sombre autant qu'il le
faut pour que son texte atteigne 4,5:1 ; celle de la classe sert comme elle est écrite.

Une alerte, `data-slot="alert"` : un avis dans la page, discret, avec un filet fort sur son côté de début et des liens
dans sa propre couleur ; ses parties sont `data-slot="alert-title"`, `"alert-description"` et `"alert-action"`, toutes
sous `:where()`, pour qu'un site les surcharge sans lutte. Une classe de tonalité la colore, `isLoud` la rend pleine,
et une icône placée en premier se met dans une colonne à elle, sans classe. Son `role` est celui de la page : aucun
pour un avis rendu avec la page, `status` pour un avis écrit plus tard, `alert` seulement pour un avis urgent.

```html
<div data-slot="alert" class="isWarning">
    <svg aria-hidden="true">…</svg>
    <p>The payment is late.</p>
</div>
```

`isErrorSummary` : les erreurs d'un formulaire réunies au-dessus de lui, dans la tonalité du danger quelle que soit la
classe de tonalité qu'il porte, son `isErrorSummaryTitle` au-dessus d'une liste de liens, un vers chaque contrôle. Un
script lui donne le focus dès qu'il paraît : son anneau de focus suit donc `:focus`, pas seulement `:focus-visible`,
qu'un navigateur peut taire après un clic. Il lui faut `tabindex="-1"` et un `role="alert"` intérieur, qu'écrit la
recette `ErrorSummary` du kit PHIL UX.

```html
<div class="isErrorSummary" id="error-summary" tabindex="-1" aria-labelledby="error-summary-title">
    <div role="alert">
        <h2 class="isErrorSummaryTitle" id="error-summary-title">There is a problem</h2>
        <ul><li><a href="#email">Enter an email address</a></li></ul>
    </div>
</div>
```

## Cartes et états vides

Un `article` est une carte, une surface avec une bordure et une ombre ; `isCard` en fait une d'une `section`, d'un
`aside` ou d'un `li`. Son image `isCardMedia` prend le rapport de `--phil-card-media-ratio` (4 / 3), son
`data-slot="card-content"` l'espace qui reste, et un `header` et un `footer` directs d'une Card ou d'un `isCard` sont
séparés par un filet. Un `isCardLink` couvre toute la carte et y déplace l'anneau de focus.

`empty` : un cadre en tirets, un titre et ce qu'il faut faire, centrés.

## Onglets

`tabs` contient un élément de `role="tablist"`, ses boutons `role="tab"` et ses panneaux `role="tabpanel"` ;
`aria-selected` marque l'onglet, et la barre défile quand elle ne tient pas. Le clavier est celui du contrôleur.

## Panneaux latéraux

`isSheet`, sur un `dialog` : un panneau contre un bord, le côté de fin par défaut, `isStart`, `isTop` ou `isBottom`
sinon, qui glisse là où le navigateur sait animer la couche supérieure. `--phil-dialog-size` est sa largeur. De côté, il est
haut comme l'écran et suit les barres du navigateur d'un téléphone, en `dvh` ; en haut ou en bas, sa hauteur ne bouge
jamais avec elles, en `svh`.

## Interrupteurs

Un `input type="checkbox"` de `role="switch"` : une piste et un curseur, dans la marque quand il est coché, qui suivent
le sens d'écriture et sont repeints sous les couleurs forcées.

## Infobulles

`tooltip-content` : la bulle, inversée. Dans un `popover` qui est un `tooltip-wrapper`, un contrôleur l'affiche et la
feuille de style la place (voir [Les panneaux placés contre un bouton](#les-panneaux-placés-contre-un-bouton)). Dans une
boîte `hasTooltip`, elle s'affiche au survol et au focus sans JavaScript ; la fermer avec Échap demande le contrôleur.

## Menus

`dropdown-menu`, sur un `details` ou un conteneur, contient un `dropdown-menu-content` qui s'ouvre sous son bouton, ou
un `popover` [placé contre lui](#les-panneaux-placés-contre-un-bouton). Ses liens, ses boutons et ses `role="menuitem"`
sont des cibles de pleine largeur ; un `hr` les sépare. Une liste de liens prend `role="list"`, un menu de
`role="menuitem"` le rôle `menu` (voir [Les listes sans puces](elements.md#les-listes-sans-puces)).

```html
<details data-slot="dropdown-menu">
    <summary class="isButton isSecondary">Actions</summary>
    <ul role="list" data-slot="dropdown-menu-content"><li><a href="/edit">Edit</a></li></ul>
</details>
```

## Les panneaux placés contre un bouton

Un `popover-content`, un `dropdown-menu-content`, un `date-picker-panel` ou un `tooltip-wrapper` qui a l'attribut
`popover` se tient contre ce qui l'a ouvert, par le seul CSS d'ancrage, et le suit pendant que la page défile. L'ancre
est le bouton qui nomme le panneau dans `popovertarget`, ou la `source` qu'un script donne à `showPopover()`.

| Classe, sur le panneau | Où il va |
|---|---|
| aucune | Sous son bouton ; une infobulle, au-dessus ; un sous-menu dans un `dropdown-menu-sub`, à côté de son élément |
| `isTop`, `isBottom` | Au-dessus, au-dessous (`isBottom` pour une infobulle) |
| `isStart`, `isEnd` | À côté, du côté du début ou de la fin du sens de lecture |
| `isAlignedStart`, `isAlignedCenter`, `isAlignedEnd` | Son bord de début sur celui du bouton, son milieu sur le milieu, son bord de fin sur la fin ; pas pour une infobulle, toujours au milieu |

Un panneau sans place là où il va est repoussé dans l'écran, puis passe de l'autre côté ; là où aucun côté ne le
contient, et dans un navigateur sans CSS d'ancrage, il se pose au bas de l'écran.

```html
<button type="button" popovertarget="filters">Filtres</button>
<div id="filters" data-slot="popover-content" class="isAlignedStart" popover>…</div>
```

## Accordéons

Un élément marqué `data-slot="accordion"` contient des `details` qui se lisent comme un tout, séparés par des filets. Un
`name` partagé entre eux en garde un seul ouvert à la fois, nativement.

## Parcours dans les pages

`breadcrumb`, sur un `nav` qui contient une liste : un séparateur entre les éléments, dessiné et caché aux lecteurs
d'écran.

`pagination`, sur un `nav` qui contient une liste de liens ou de boutons, chacun une cible tactile ; `aria-current`
marque la page et `aria-disabled="true"` un lien qui ne mène nulle part.

`stepper`, sur un `ol role="list"` : des étapes numérotées reliées par une ligne, la courante `aria-current="step"`, les
terminées `isDone` ; elles se lisent de haut en bas sur un téléphone. `stepper-item` et `stepper-label` sont les parties
d'une étape. Le rôle garde le nombre d'étapes dans Safari, qui le perd avec les puces.

```html
<ol role="list" data-slot="stepper" aria-label="Order">
    <li data-slot="stepper-item" class="isDone"><span data-slot="stepper-label">Cart</span></li>
    <li data-slot="stepper-item" aria-current="step"><span data-slot="stepper-label">Delivery</span></li>
    <li data-slot="stepper-item"><span data-slot="stepper-label">Payment</span></li>
</ol>
```

## Attentes et espaces réservés

`spinner` : un anneau de la taille du texte qui l'entoure ; donnez-lui `role="status"` et un nom. `skeleton` : la
place pulsante de ce qui se charge encore. Sous le mouvement réduit, les deux restent immobiles.

## Avatars, séparateurs, carrousels

`avatar` : une image ronde, ou des initiales sur le neutre discret, à la taille d'un contrôle : `isSmall` et `isLarge`
s'appliquent.

Un séparateur est un `hr` ; `isSeparator`, sur un `div`, trace un filet de part et d'autre d'un court libellé.
`isVertical` dresse l'un ou l'autre dans une rangée.

`isCarousel` : des diapositives en rangée, aimantées, chacune de largeur `--phil-carousel-item` (100 %), avec
`--phil-carousel-gap` entre elles. Le gabarit le rend focalisable, pour que le clavier puisse le faire défiler.

## Le calendrier d'activité

`activity-calendar-days` : une case par jour, sept rangées, autant de colonnes qu'il y a de semaines. Chaque enfant dit
son niveau par `data-level`, de 0 à 4, et son sens par un titre ou un libellé : deux niveaux d'écart atteignent 3:1, la
couleur n'est donc jamais seule. `activity-calendar-day` est un jour et `activity-calendar-blank` une case vide avant le
premier ; `activity-calendar` contient le calendrier et `activity-calendar-legend`, les cinq niveaux entre deux mots.

## Tableaux

`isStriped` raye les rangées d'un tableau, `hasHover` éclaire celle qui est sous le pointeur, et `isScrollable` est la
boîte qui fait défiler un tableau trop large pour la page, quand un `figure` ne convient pas. Une rangée sélectionnée,
`aria-selected="true"`, garde son propre remplissage parmi les rayures et sous le pointeur. Les classes supposent un
tableau de données à un seul niveau d'en-têtes de colonne, aucun fusionné : voir
[Tableaux de données](elements.md#tableaux-de-données).

## Codes QR et code coloré

`isQrCode` contient le dessin et son `isQrCodeCaption`.

Les classes `hl-*` qu'écrit un colorateur (`hl-keyword`, `hl-string`, `hl-number`, `hl-comment`, `hl-function`, `hl-tag`
et leurs semblables) prennent chacune un rôle de couleur lu sur une surface, par `--phil-hl-keyword`,
`--phil-hl-string`, `--phil-hl-number`, `--phil-hl-comment`, `--phil-hl-name` et `--phil-hl-markup`.

## Les médias UJO sur papier

UJO (Universal JSON Output) produit un cadre, une vidéo ou un son suivi de `.ujo-print-fallback` : son affiche, son
titre, son adresse et un code QR. La feuille de style cache ce repli partout sauf sur papier, et sur papier l'affiche à
la place du lecteur.

## Le surtitre

`isEyebrow` : un court libellé au-dessus d'un titre — « Bientôt », une catégorie, une date —, petit, atténué et jamais
un titre à lui seul. Avec son titre dans un `hgroup`, il se lit comme une partie du titre.

```html
<hgroup>
    <p class="isEyebrow">Coming soon</p>
    <h1 class="isHeadline">Studio</h1>
</hgroup>
```

## Le titre et son dévoilement par découpage

`isHeadline` : un titre d'affichage, fluide de la taille de texte `2xl` à `4xl`.

`isReveal` : les mots d'un titre empilés dans une boîte, celui marqué `isCurrent` affiché. Sans JavaScript, il reste
immobile. Le contrôleur `animated-headline` du kit PHIL UX le pilote :

| État ou propriété | Posé par | Effet |
|---|---|---|
| `isRevealing` | Le contrôleur, pendant qu'il pilote le découpage | Le curseur s'affiche du côté de fin |
| `isPulsing` | Le contrôleur, pendant qu'un mot se repose entre deux mouvements | Le curseur clignote |
| `isCurrent` | Le gabarit sur le premier mot, puis le contrôleur | Le mot affiché |
| `--phil-reveal-size` | Le contrôleur | La largeur du découpage, en transition |
| `--phil-reveal-duration` | Le contrôleur, d'après sa valeur | La durée de la transition |
| `--phil-reveal-caret` | La feuille de style, 0.06em | La largeur du curseur |

Une fois les mots joués, le contrôleur retire `isRevealing`, `isPulsing` et `--phil-reveal-size` : le découpage revient
à sa largeur naturelle. `isRevealToggle` est le bouton de pause et de lecture d'un titre en boucle : un petit texte dans
la ligne du titre, sur la surface surélevée avec une bordure, caché tant qu'il a l'attribut `hidden`.

Sous `prefers-reduced-motion`, le découpage garde sa largeur naturelle, le curseur est caché et rien n'est en
transition. Les mots animés sont faits pour être `aria-hidden`, le titre entier dans une copie `isVisuallyHidden`.

```html
<h1 class="isHeadline">
    <span class="isVisuallyHidden">We make sites, apps, games</span>
    <span aria-hidden="true">We make <span class="isReveal" aria-live="off">
        <span class="isCurrent">sites</span><span>apps</span><span>games</span>
    </span></span>
</h1>
```

## Le logo

`isLogo` : un bloc en ligne dont l'image fait `--phil-logo-size` de haut (3rem), sa largeur d'après son rapport.

## L'image

Une `img` n'a pas besoin de classe : la base en fait un bloc, jamais plus large que son conteneur, sa hauteur suivant sa
largeur, pour que les `width` et `height` écrits sur elle réservent sa place à son rapport avant qu'elle se charge, sans
l'étirer quand le conteneur est plus étroit.

Une classe sur l'`img` dit le reste, jamais un attribut `style` :

| Classe | Ce qu'elle fait |
|---|---|
| `hasLayoutFixed` | À sa largeur quel que soit le conteneur, `max-inline-size: none` |
| `hasLayoutFullWidth` | Sur toute la largeur du conteneur, `inline-size: 100%` |
| `hasRatio16x9`, `hasRatio4x3`, `hasRatio3x2`, `hasRatio1x1`, `hasRatio21x9`, `hasRatio3x4`, `hasRatio2x3`, `hasRatio9x16` | Le rapport de sa boîte |
| `hasRatio` | Le rapport de `--phil-image-ratio`, qu'une classe du site pose |
| `hasFitCover`, `hasFitContain` | Comment l'image remplit sa boîte : rognée pour la couvrir, ou entière dedans |
| `hasPositionCenter`, `hasPositionTop`, `hasPositionBottom`, `hasPositionLeft`, `hasPositionRight` | Où l'image est rognée |

Un rapport propre vient d'une classe de la feuille du site, qu'une politique de sécurité du contenu à nonce garde, là où
un `style` en ligne serait retiré :

```css
.isHeroPhoto {
    --phil-image-ratio: 5 / 2;
}
```

```html
<img class="hasRatio hasFitCover isHeroPhoto" src="/hall.jpg" alt="The hall" width="1500" height="1000">
```

Chaque `small` d'une légende prend sa ligne : qui a fait l'image, sa licence et comment elle a été faite.

```html
<figure>
    <img src="/bridge.jpg" alt="A bridge" width="800" height="600">
    <figcaption>The bridge at dusk<small>Photo: Ana Lima</small><small><a href="https://creativecommons.org/licenses/by/4.0/" rel="license">CC BY 4.0</a></small></figcaption>
</figure>
```

Pendant que l'image se charge, une couleur d'attente peint sa boîte d'une teinte discrète des jetons, proche de la
couleur dominante de l'image : `hasPlaceholderNeutral`, `hasPlaceholderBrand`, `hasPlaceholderRed`,
`hasPlaceholderGreen`, `hasPlaceholderAmber`, `hasPlaceholderBlue` ou `hasPlaceholderViolet`, chacune un rôle
`--phil-color-placeholder-*` en clair et en sombre ; `hasPlaceholder` lit `--phil-image-placeholder`, posée par une classe
du site. La teinte reste derrière une image transparente une fois chargée : donnez-la aux photographies, pas aux logos.

`hasPreview` dispose l'aperçu flou que le contrôleur `image-preview` du kit peint derrière l'image pendant son
chargement, comme le sera l'image, couvrant sa boîte ou, avec `hasFitContain`, contenu dedans. Le contrôleur pose le fond
par le CSSOM, qu'une politique de sécurité du contenu stricte permet, là où un attribut `style` serait écarté.

Un `details` sous l'image et avant sa légende tient sa description longue ; l'image est décrite par
le paragraphe qu'il contient.

```html
<figure>
    <img class="hasPlaceholderBlue" src="/chart.png" alt="Visits by month" width="800" height="600" aria-describedby="visits-description">
    <details><summary>Description</summary><p id="visits-description">Visits rose from 12 in January to 30 in February.</p></details>
</figure>
```

`hasOverlayCaption`, sur la figure, pose sa légende sur le pied de l'image, sur `--phil-color-veil`, son texte en
`--phil-color-on-veil`, qui atteint 9:1 sur une image blanche ; la figure est aussi large que son image, une
description reste sous les deux.

```html
<figure class="hasOverlayCaption">
    <img src="/hall.jpg" alt="The main hall" width="960" height="640">
    <figcaption>The main hall</figcaption>
</figure>
```

Un cadre vient des jetons, sur l'image seule, jamais sur sa légende, et les classes vont ensemble :

| Classe | Ce qu'elle fait | Propriétés personnalisées |
|---|---|---|
| `hasRounded` | Arrondit ses coins | `--phil-image-radius`, `--phil-radius-md` par défaut |
| `hasFramed` | Trace une ligne autour | `--phil-image-frame-width` et `--phil-image-frame-color`, `--phil-border-sm` et `--phil-color-border` par défaut |
| `hasRaised` | La soulève de la page par une ombre | `--phil-image-shadow`, `--phil-shadow-md` par défaut |
| `hasToken` | Un jeton, un pion ou un avatar : une boîte carrée, l'image qui la couvre, recadrée en disque dans un anneau | `--phil-image-token-width` et `--phil-image-token-color`, `--phil-border-lg` et `--phil-color-brand-border-loud` par défaut |
| `hasPixelated` | Du pixel art, agrandi sans flouter ses pixels, `image-rendering: pixelated` | |

```html
<img class="hasToken hasRaised" src="/pawns/knight.png" alt="The knight" width="96" height="96">
```

`hasTransition` nomme l'image dans une transition de vue, pour qu'elle passe d'une page à la suivante d'un seul tenant :
le nom est `--phil-image-transition`, posée par une classe du site, ou, là où le navigateur type `attr()`, Chromium 133
et après, le `data-transition` de l'image, un identifiant CSS. Aucun n'est un attribut `style`, qu'une politique de
sécurité du contenu stricte écarterait. Un nom ne figure qu'une fois par page : deux images sous le même nom sautent la
transition. Donnez à l'image le même nom sur les deux pages, sur une liste et sur la page où elle mène.

```html
<img class="hasTransition" src="/posters/42.jpg" alt="The poster of the festival" width="400" height="600" data-transition="poster-42">
```

Sur papier, une figure n'est jamais coupée entre deux pages et sa légende reste avec son image ; une image n'est jamais
plus haute que `--phil-image-print-height`, 85 % de la page, et se montre entière à moins de couvrir sa boîte ; une
légende, le contenu d'un héros ou un point posé sur une image s'imprime avec son voile, qu'une imprimante écarterait
sinon sous son texte clair ; un carrousel s'imprime comme la grille d'une galerie, chaque figure sur papier, sans ses
repères ni ses boutons ; une galerie différée est rendue en entier ; une visionneuse ouverte s'imprime sans son bouton de
fermeture ni son arrière-plan, et le canevas d'une célébration est laissé de côté.

## La galerie

`isGallery` : un conteneur dont la liste range ses figures en une grille de colonnes larges d'au moins
`--phil-gallery-column` (12rem), autant que sa propre largeur en contient, lue par une requête de conteneur plutôt que par
la largeur de l'écran ; l'espacement, `--phil-gallery-gap`, grandit quand la galerie atteint 48rem. Chaque image remplit
sa case.

```html
<div class="isGallery">
    <ul role="list" aria-label="The festival">
        <li><img class="hasRatio1x1 hasFitCover" src="/stage.jpg" alt="The stage" width="800" height="600"></li>
    </ul>
</div>
```

`isDeferred`, sur une longue galerie, laisse le navigateur sauter le rendu des figures hors de l'écran avec
`content-visibility: auto`. Chaque `li` garde entre-temps le rapport de ses `data-width` et `data-height`, que `attr()`
lit là où le navigateur le type, Chromium 133 et suivants ; ailleurs, c'est une case carrée haute de
`--phil-gallery-column`, jusqu'à son premier rendu, après quoi sa taille est retenue. Ni l'un ni l'autre ne compte la
légende, qui paraît au rendu de la figure. Chaque case déborde sur l'espacement de la largeur de l'anneau de focus, que
son confinement du dessin couperait sinon.

```html
<div class="isGallery isDeferred">
    <ul role="list" aria-label="The archive">
        <li data-width="4" data-height="3"><img class="hasRatio4x3 hasFitCover" src="/stage.jpg" alt="The stage" width="800" height="600" loading="lazy" fetchpriority="low"></li>
    </ul>
</div>
```

`hasLayoutCarousel` dispose les figures en une seule rangée qui défile de côté et s'aimante sur chacune, le clavier la
faisant défiler une fois que la liste a le focus. Là où le navigateur les dessine, Chromium 135 et après,
`::scroll-marker` donne à chaque `li` un marqueur sous la rangée, nommé par son `data-marker`, et `::scroll-button()`
un bouton de chaque côté, à mi-hauteur de la rangée, nommé par les `data-previous` et `data-next` de la liste ;
ailleurs la rangée défile seule. De droite à gauche, la rangée commence à droite, et le bouton de son début se tient à
droite et pointe vers elle.

```html
<div class="isGallery hasLayoutCarousel">
    <ul role="list" aria-label="The strip" tabindex="0" data-previous="Previous" data-next="Next">
        <li data-marker="The stage"><img class="hasRatio1x1 hasFitCover" src="/stage.jpg" alt="The stage" width="800" height="600"></li>
    </ul>
</div>
```

## La visionneuse

`isLightbox` tient `isLightboxTrigger`, le bouton de la vignette, sans fond, avec l'anneau de focus et un curseur de
loupe, et `isLightboxDialog`, un dialogue aussi large que l'écran le permet, dont l'image s'affiche entière dans sa
hauteur ; son bouton de fermeture, `isLightboxClose`, se tient dans son coin de fin. Là où les couleurs sont forcées,
le bouton de la vignette garde le cadre d'un bouton du système.

## Des points sur une image

`hotspots` contient une image et un `hotspots-list`, chaque point un `hotspot` posé sur l'image à sa place, son lien une
pastille de texte en `--phil-color-on-veil` sur `--phil-color-veil`, d'au moins 24 pixels de haut. La place vient de
`hasHotspotX` et `hasHotspotY` suivis d'un multiple de cinq, `hasHotspotX0` à `hasHotspotX100`, qui posent
`--phil-hotspot-x` et `--phil-hotspot-y` ; là où le navigateur type `attr()`, Chromium 133 et après, les `data-x` et
`data-y` du point, des pourcentages sans leur signe, le placent exactement. La place se compte depuis la gauche et
depuis le haut, la même de droite à gauche : la liste est disposée de gauche à droite, chaque lien lisant ses mots dans
leur sens. Sous 36rem, les points se lisent en liste sous l'image.

```html
<div data-slot="hotspots">
    <img src="/plan.png" alt="The plan of the hall" width="800" height="400">
    <ul role="list" data-slot="hotspots-list" aria-label="Rooms">
        <li data-slot="hotspot" class="hasHotspotX75 hasHotspotY65" data-x="72.5" data-y="64"><a href="/bar">Bar</a></li>
    </ul>
</div>
```

## Le héros

`isHero` fait au moins 20rem de haut, `hasHeroScreen` la hauteur de l'écran, `hasHeroLarge` les sept dixièmes ; son
`isHeroMedia` pose l'image sous toute la boîte, qu'elle couvre, et son `isHeroContent` repose par-dessus sur
`--phil-color-veil`, au bas de la hauteur, ou en haut avec `hasHeroStart`, au centre avec `hasHeroCenter`.

## La vidéo

`isVideo` : une vidéo aussi large que sa largeur le permet, jamais plus large que son conteneur, gardée au rapport de
ses `width` et `height` tant que rien n'est chargé.

## Plusieurs images sous une légende

`isFigureGroup` : une grille de colonnes d'au moins `--phil-figure-column` (10rem), autant que le conteneur en tient, ou
deux, trois ou quatre sur tous les écrans avec `hasTwoColumns`, `hasThreeColumns` et `hasFourColumns` ; chaque image
remplit sa cellule.

## Réactions

`isReaction` : une réaction, une cible de 2.75rem de large et de haut quoi qu'elle contienne, marquée quand son
`aria-pressed` est vrai ; les recettes du kit l'emploient sur un bouton, un résumé ou du texte simple.
`isReactionPicker` contient les autres réactions, et `isReactionPickerPanel` les pose par-dessus ce qui suit.

## Prose

`isProse` : un long texte écrit par des personnes — une mesure lisible, le même écart entre les blocs
(`--phil-prose-gap`), plus d'espace avant les titres, des médias arrondis.

## Les parties des composants

Une partie est habillée par son élément ou par son `data-slot`, selon ce que dit le tableau, pour qu'une page écrite à
la main et les recettes du kit PHIL UX se lisent de la même façon.

| Composant | Parties |
|---|---|
| Alerte | `alert-title`, `alert-description`, `alert-action` |
| Avatar | `avatar-image`, `avatar-fallback`, `avatar-badge`, sur le bord de l'image ; `avatar-group` les fait se chevaucher, `avatar-group-count` compte ceux qui sont laissés de côté |
| Carte | Les `data-slot` `card-header`, `card-title`, `card-description`, `card-action` au bout de l'en-tête, `card-content` et `card-footer` ; `isSmall` sur la carte les resserre |
| État vide | `empty-header`, `empty-icon`, `empty-title`, `empty-description`, `empty-content` |
| Onglets | Les éléments de `role="tablist"`, `role="tab"` et `role="tabpanel"` ; sur le panneau, `isCurrent` dit lequel s'affiche tant qu'un script n'a pas encore tourné ; `isVertical` sur le `tabs` |
| Accordéon | `accordion`, ses `details`, leur `summary` et ce qui le suit |
| Dialogue | Un `dialog` ; `hasDialog` garde dans la ligne ce qui l'ouvre ; les `data-slot` `dialog-header`, `dialog-title`, `dialog-description` et `dialog-footer`, ou les mêmes en `alert-dialog-` ; `isDialogClose` dans le coin |
| Panneau latéral | Les `data-slot` `sheet-header`, `sheet-title`, `sheet-description` et `sheet-footer` ; `isSheetClose` dans le coin |
| Bulle | `hasPopover` garde dans la ligne ce qui l'ouvre ; `popover-content` est le panneau, avec `isTop`, `isStart`, `isEnd`, `isAlignedStart` ou `isAlignedEnd` |
| Infobulle | `tooltip-wrapper`, la bulle nue qui contient le `tooltip-content` ; `tooltip-arrow`, dessinée sur le bord qui fait face au déclencheur là où le navigateur a des ancres ; `isBottom`, `isStart` ou `isEnd` sur le conteneur, et `--phil-tooltip-offset` pour plus d'écart |
| Menu déroulant | `dropdown-menu-item` avec `isDanger` ou `isInset`, `dropdown-menu-indicator`, `dropdown-menu-label`, `dropdown-menu-separator`, `dropdown-menu-group`, `dropdown-menu-radio-group`, `dropdown-menu-shortcut`, `dropdown-menu-sub` autour de son `dropdown-menu-sub-content`, `dropdown-menu-sub-icon` |
| Liste de choix | Aucune classe : la couche de base habille le `select` ; le `data-slot` `select` avec `data-size="sm"` prend la petite taille |
| Fil d'Ariane | `breadcrumb-list`, `breadcrumb-item`, `breadcrumb-link`, `breadcrumb-page`, `breadcrumb-ellipsis` ; `breadcrumb-separator`, un élément qui remplace le séparateur dessiné |
| Pagination | `pagination-content`, `pagination-item`, `pagination-link`, `pagination-ellipsis` |
| Carrousel à boutons | `carousel` autour de `carousel-content`, qui défile, `carousel-track` et `carousel-item` ; `carousel-previous`, `carousel-next`, `carousel-toggle` ; `isVertical`, `hasCenteredSlides` ou `hasEndSlides` sur le cadre |
| Tableau | Ses éléments, sans classe : `data-slot="table"` sur le `table` met la légende sous lui, centre les cellules et ferme la dernière rangée sans filet ; `aria-selected="true"` donne à tout `tr` le remplissage discret de la marque et sa bordure forte, à 3:1 |
| Rapport d'aspect | `aspect-ratio`, son image ou sa vidéo le couvrant, tenu au rapport de sa classe, `hasRatio16x9`, `hasRatio4x3`, `hasRatio3x2`, `hasRatio1x1`, `hasRatio21x9`, `hasRatio3x4`, `hasRatio2x3`, `hasRatio9x16`, ou de ses `data-ratio-width` et `data-ratio-height` par un `attr()` typé là où le navigateur en lit un, sinon à `--phil-aspect-ratio`, sinon un carré |
| Repliable | Un `details` ; le `data-slot` `collapsible-trigger` garde son résumé à la largeur de ses mots, `collapsible-content` espace ce qu'il ouvre |
| Touches | `kbd-group`, les éléments `kbd` d'un raccourci côte à côte ; chaque touche est habillée par la base sans classe |
| Champ | `field`, empilé, ou côte à côte avec `isHorizontal`, ou avec `isResponsive` sur un conteneur de 40rem ou plus ; `isDanger` sur lui colore les bordures de son contrôle ; `field-label`, `field-description`, `field-error`, `field-set`, `field-legend`, `field-group`, `field-content`, `field-title`, `field-separator` avec une ligne de chaque côté de son texte |
| Élément de liste | `item`, avec `isOutline`, `isMuted` ou `isSmall`, éclairé sous le pointeur quand c'est un lien ; `item-media` avec `hasIcon` ou `hasImage`, `item-content`, `item-title`, `item-description`, `item-actions`, `item-header`, `item-footer`, `item-group`, `item-separator` |
| Zone de défilement | `scroll-area`, des barres de défilement fines, un anneau de focus quand le clavier la fait défiler ; `isVertical` ou `isHorizontal` la tient à un axe |
| Bouton à bascule | `toggle`, avec `isOutline`, `isSmall` ou `isLarge` : un libellé enfoncé quand son `toggle-input` est coché, avec la bordure forte de la marque, son anneau de focus autour de lui ; `toggle-group`, dont chaque bouton est un `toggle-group-item` |
| Groupe de boutons radio | `isRadioGroup`, chaque bouton radio à côté de son libellé ; en rangée qui passe à la ligne avec `isHorizontal` |
| Connexion et inscription | `isLoginForm`, `isSignupForm`, sur un `isCard` d'une largeur de lecture, le bouton de soumission d'un bord à l'autre ; `isLoginFormForgot` |

## Utilitaires

| Classe | Ce qu'elle fait |
|---|---|
| `isVisuallyHidden` | Lu par les lecteurs d'écran, pas affiché |
| `isSkipLink` | Caché jusqu'à ce qu'il ait le focus : le lien qui saute la navigation |
| `isMuted` | La couleur du texte atténué |
| `isGrow` | Grandit pour prendre l'espace qui reste dans un conteneur flex |
| `isTruncate` | Coupe le texte après deux lignes ; `hasThreeLines`, `hasFourLines` et `hasFiveLines` en gardent plus, `--phil-truncate-lines` autant qu'on veut. La coupe se lève quand un lien à l'intérieur a le focus, et sur papier |
| `isBillboard` | Sur l'enveloppe d'une ligne de texte : la taille de son enfant suit la largeur dont il dispose, jusqu'à `--phil-billboard-size` |
| `isLift` | Soulevé sous le pointeur ou avec le focus ; l'ombre seule sous mouvement réduit |
| `isAttention` | Bat une fois en entrant dans la page ; avec `hasShake`, une secousse |
| `isEnter` | Apparaît en fondu et monte, une fois, en entrant dans la page |

Un texte coupé par `isTruncate` doit rester entier à portée, dans un `details` ou sur la page vers laquelle il mène : un
`title` seul ne se lit ni au toucher ni au clavier. Aucune de ces classes ne bouge quoi que ce soit sous mouvement
réduit, où l'élément est là d'un coup. Une animation ne dit rien à un lecteur d'écran : ce que montre `isAttention`
s'écrit aussi.

## Les recettes propres au kit

Chaque recette écrit l'un de ces noms sur chacune de ses parties.

| Recette | Classes et `data-slot` |
|---|---|
| Bouton de copie | `isCopyButton`, `isCopyButtonTrigger` |
| Célébration | `isCelebration`, `isCelebrationSound`, le bouton de ses sons, enfoncé tant qu'ils sont activés et omis sur papier, `isCelebrationMessage`, `isCelebrationCanvas`, posé sur la page sans prendre de clic et jamais dessiné en mouvement réduit |
| Décor de saison | `seasonal-decor`, qui ne prend aucune place ; `seasonal-decor-canvas`, posé sur la page sans prendre de clic ; `seasonal-decor-poppy`, fixé dans un coin du bas ; `seasonal-decor-close`, le bouton qui le ferme, dans l'autre ; `seasonal-decor-egg`, un œuf de la chasse, une cible de 2,75 rem ; `seasonal-decor-counter`, caché tant qu'il est vide |
| Podium | `podium`, `podium-places`, `podium-place` avec `data-place` de 1 à 3, la deuxième, la première et la troisième côte à côte ; `podium-name`, `podium-score`, `podium-step`, sa hauteur selon la place ; `podium-message`. `data-state="waiting"` garde les marches et les noms en bas, `rising` les lève, la troisième d'abord, seulement sans mouvement réduit |
| Carte à gratter | `scratch-card`, `scratch-card-prize`, `scratch-card-cover`, le canvas sur le prix, gratté sans faire défiler ; `scratch-card-button`, `scratch-card-message`, caché tant qu'il est vide |
| Bouton animé | `isAnimatedButton` avec `hasShine`, `hasLift` ou `hasArrow` ; `isAnimatedButtonLabel`, `isAnimatedButtonArrow` |
| Arbre | `tree`, `tree-item`, dont `aria-selected="true"` donne à son `tree-row` le remplissage discret de la marque et sa bordure forte, à 3:1, `tree-toggle`, `tree-label`, `tree-group` |
| Note | `rating`, avec `isReadonly` pour la note seule ; `rating-legend`, `rating-stars`, `rating-star`, avec `isFilled` ou `isHalf` en lecture seule ; `rating-icon`, `rating-clear` |
| Champ numérique | `number-input`, `number-input-field`, `number-input-step` |
| Champ de fichiers | `file-input`, `file-input-zone`, avec `isDragging` pendant un glisser ; `file-input-field`, `file-input-label`, `file-input-hint`, `file-input-list`, `file-input-item`, `file-input-error`, `file-input-clear` |
| Étiquette | `tag`, sur laquelle une tonalité s'applique ; `tag-label`, `tag-remove` |
| Lien | Sur un `a` : `isStandalone`, souligné sous le pointeur et au focus seulement ; `isWanted`, en tirets, une page encore à créer |
| Anneau de progression | `progress-ring`, avec `isIndeterminate` sans valeur ; `progress-ring-image`, `progress-ring-track`, `progress-ring-value`, `progress-ring-text` |
| Courbe miniature | `sparkline`, `sparkline-line`, `sparkline-area`, `sparkline-dot` |
| Graphique | `chart`, `chart-caption`, `chart-image`, `chart-grid`, `chart-axis`, `chart-tick`, `chart-series` et `chart-bar`, `chart-line`, `chart-legend`, `chart-swatch`, `chart-table`, `chart-data`.js. Chaque série, sa ligne et sa pastille prennent une tonalité — `isPrimary`, `isInfo`, `isSuccess`, `isWarning`, `isDanger`, `isNeutral` — et la ligne de chaque tonalité sauf `isPrimary` un tiret à elle |
| Avant-après | `before-after`, `before-after-after`, `before-after-before`, `before-after-range` ; la coupe se tient à `--phil-before-after-position` |
| Sélecteur de couleur | `color-picker`, `color-picker-well`, `color-picker-value`, `color-picker-swatches`, `color-picker-swatch` |
| Sélecteur de date | `date-picker`, `date-picker-field`, `date-picker-trigger`, `date-picker-panel`, `date-picker-header`, `date-picker-heading`, `date-picker-month`, `date-picker-grid`, `date-picker-weekday`, `date-picker-day` ; avec `hasRange`, deux champs dans des étiquettes `date-picker-part` et deux mois dans `date-picker-months`, chacun un `date-picker-calendar`, côte à côte là où le panneau les tient et empilés là où il ne les tient pas ; les jours de la plage, marqués par `data-range` (`start`, `within`, `end`), remplis et soulignés, le début et la fin remplis plus fort et en gras |
| Sélecteur de thème | `isThemeSwitcher`, un `fieldset` sans cadre qui tient un `toggle-group` de trois étiquettes `toggle`, claire, sombre et celle du système |
| Aperçu | Aucune classe, mais les emplacements `preview`, `preview-bar`, `preview-title`, `preview-stage`, qui prend la surface et le texte de son propre `data-theme`, `preview-frame` et `preview-handle`, une cible de 1,5rem |
| Bac à sable | Aucune classe, mais les emplacements `playground`, `playground-controls`, ses champs côte à côte, et `playground-status` |
| En-tête collant | `isStickyHeader`, en haut de l'écran pendant que la page défile, la marge de défilement de la racine tenue à `--phil-sticky-header-size` pour que les ancres et le focus s'arrêtent dessous ; avec `hasHideOnScroll`, écarté par `data-hidden` quand le lecteur descend, d'un coup là où le mouvement est réduit |
| Frise | `timeline`, `timeline-item` avec son marqueur et le trait vers le suivant, `timeline-date`, `timeline-content` ; `--phil-timeline-marker` est la taille d'un marqueur |
