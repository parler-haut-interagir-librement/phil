<!-- phil-dev source-sha256=157f2da065275538867a1f01bab90e79481968966fba8f3edff9a4ede580d8f8 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/ux-css` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.9.1-alpha.

### Modifié

- Les dialogues, l'image de la visionneuse, les panneaux placés contre un bouton et les panneaux du haut ou du bas font
  au plus la hauteur de l'écran quand les barres du navigateur d'un téléphone sont affichées, en `svh` : ils ne sautent
  plus pendant que ces barres vont et viennent. Un panneau de côté, haut comme l'écran, garde `dvh`.

### Corrigé

- Une partie de page qui a son propre `data-theme` prend le fond, la couleur du texte et l'accent de son schéma : elle
  gardait ceux de la page, où son texte atténué pouvait être illisible. Elle peint maintenant un fond :
  `background: none` le retire.
- Une page sombre, ou une partie sombre d'une page, s'imprime dans le schéma clair : elle sortait sombre, ou en gris pâle
  sur blanc quand le navigateur n'imprime pas les fonds.
- Un `svg` dans une ligne de texte, un lien, un titre ou une cellule reste dans la ligne : il coupait la ligne avant et
  après lui. Ailleurs, c'est encore un bloc.
- `package.json` donne la version du paquet : il disait encore 0.5.0.

## 0.9.0-alpha - 2026-12-26

### Ajouté

- `ContrastRule` vérifie aussi les états : le remplissage de chaque rôle mêlé à la couleur du texte sous le pointeur et
  enfoncé, le texte et l'anneau de focus sur un remplissage discret. `State` nomme l'état d'une `Pair`, au repos par
  défaut, ou désactivé pour une paire du site, et une `Violation` le dit. `Oklch::mixedWith()` et `Oklch::over()`
  calculent les couleurs vues.
- La cible de navigateurs, Baseline « newly available », avec un tableau de ce que seuls certains navigateurs ont et de
  ce qu'une page fait sans.
- `isStandalone` et `isWanted`, sur un lien : celui qui est seul, et celui d'une page encore à créer.
- La place d'un `popover-content`, d'un `dropdown-menu-content`, d'un `date-picker-panel` et d'un `tooltip-wrapper` qui
  ont l'attribut `popover`, par le CSS d'ancrage, contre ce qui les a ouverts : `isTop`, `isBottom`, `isStart` et
  `isEnd` pour le côté, `isAlignedStart`, `isAlignedCenter` et `isAlignedEnd` le long de celui-ci. Sans place à cet
  endroit, le panneau est repoussé dans l'écran, passe de l'autre côté ou se pose au bas de l'écran, comme dans un
  navigateur sans ancres.
- La base habille quatre éléments de plus : `article` en carte, `output` en chiffres tabulaires, `[role="group"]` autour
  de contrôles en rangée, et `[aria-busy="true"]` sous un anneau, toujours utilisable. L'`article` qui contient le `h1`
  est la page elle-même et ne prend pas de cadre ; un `article` nu jusqu'ici, une réponse ou un avis, en gagne un.
- `isSection`, avec `isShallow` et `isDeep`, et `isMasonry` parmi les classes de mise en page ; `isTruncate`,
  `isBillboard`, `isLift`, `isAttention`, avec `hasShake`, et `isEnter` parmi les utilitaires. Aucun ne bouge sous
  mouvement réduit.
- L'allure des recettes `Preview` et `Playground` du kit, par leurs `data-slot`.
- Une page des propriétés personnalisées que lisent les classes, chacune avec son défaut et si un site la règle.

### Modifié

- Un `toggle` coché prend la bordure forte de la marque : son remplissage seul était trop proche de la surface pour le
  distinguer d'un autre qui ne l'est pas (WCAG 1.4.11).
- Une rangée de tableau ou un `tree-item` sélectionné prend la bordure forte de la marque, à 3:1, pour la même raison.
  Chaque `tree-row` garde la place de cette bordure, un pixel de chaque côté, pour que rien ne bouge à la sélection.
- La couleur du `data-color` d'une pastille garde sa teinte mais déplace sa clarté autant qu'il le faut pour que son
  texte atteigne 4,5:1 : un violet sombre ne se lisait pas dans le schéma sombre, ni un jaune dans le clair.

### Retiré

- **Rupture.** `hasFloatingLabel`, `hasChartJs`, `isChartCanvas` et `isRelativeTime`, avec les recettes ou le balisage du
  kit qui les écrivaient.
- **Rupture.** `[popover][data-placed]`, `--phil-tooltip-arrow-x` et `--phil-tooltip-arrow-y`, qu'un contrôleur écrivait
  avec la place qu'il avait calculée. La flèche d'une infobulle demande son `tooltip-wrapper` et un
  `data-slot="tooltip-trigger"` dans la boîte `hasTooltip` ; les côtés s'écrivent sur le conteneur, plus sur la bulle.
- **Rupture.** `isTable`, `isTableHeader`, `isTableBody`, `isTableFooter`, `isTableRow`, `isTableHead`, `isTableCell` et
  `isTableCaption` : un tableau est habillé par ses éléments, et celui du kit par le `data-slot="table"` du `table`. Une
  rangée sélectionnée est tout `tr` qui a `aria-selected="true"`. L'en-tête d'une rangée, dans le corps, est centré
  comme ses cellules.
- **Rupture.** `isDialog`, `isDialogHeader`, `isDialogTitle`, `isDialogDescription`, `isDialogFooter` et les mêmes
  d'`isSheet`, au profit du `data-slot` de chaque partie ; `isCollapsible`, `isCollapsibleTrigger` et
  `isCollapsibleContent`, au profit de `details` et des leurs ; `isCredit`, `isLicense` et `isCreation`, au profit de
  tout `small` d'un `figcaption` ; `isDescription`, au profit du `details` d'une `figure`. Un `hr` n'a plus besoin
  d'`isSeparator`, qui reste pour un `div` avec un libellé. Un `dialog` sans classe est aussi large que le permet la
  taille de son panneau.
- **Rupture.** `isImage` : la base fait déjà un bloc de toute `img`. Les classes qui l'accompagnent restent, sur
  l'`img`. Dans un `aspect-ratio`, un `before-after` ou un `isProse`, ce que l'image demande l'emporte sur la boîte,
  comme avant.
- **Rupture.** `isCardHeader`, `isCardBody`, `isCardTitle`, `isCardDescription`, `isCardFooter` et `isCardAction`, au
  profit du `data-slot` de chaque partie : `card-header`, `card-content`, `card-title`, `card-description`,
  `card-footer` et `card-action`. `isCard` reste, pour une carte qui n'est pas un `article`.
- **Rupture.** Les classes des composants du kit et de leurs parties, au profit du `data-slot` que les recettes écrivent
  déjà : `isAccordion…`, `isActivityCalendar…`, `isActivityLegend`, `hasActivityCalendar`, `isAlert…`, `isAspectRatio`,
  `isAvatar…`, `isBeforeAfter…`, `isBreadcrumb…`, `isButtonGroup…`, `isCarouselFrame` et ses parties, `isChart…`,
  `isColorPicker…`, `isDatePicker…`, `isDropdown…`, `isEmpty…`, `isField…`, `isFileInput…`, `isHotspot…`, `isItem…`,
  `isKbdGroup`, `isNumberInput…`, `isPagination…`, `isPodium…`, `isPopover`, `isProgressRing…`, `isRating…`,
  `isScratchCard…`, `isScrollArea`, `isSeasonal…`, `isSkeleton`, `isSparkline…`, `isSpinner`, `isStepper…`, `isTab…`,
  `isTag…`, `isTimeline…`, `isToggle…`, `isTooltip…` et `isTree…` ; `isSwitch`, au profit de `role="switch"`. Les
  tonalités, les tailles, les apparences, les côtés, les états et `isCarousel` restent. Les règles lisent le `data-slot`
  sous `:where()` : rien ne change dans l'allure, et une seule classe d'un site les remplace. Les [notes de mise à
  niveau](UPGRADE.fr.md) nomment le `data-slot` de chaque classe et les étapes pour un site.

### Corrigé

- `dist/social.css` n'arrête plus `asset-map:compile` en production : son commentaire d'ouverture donnait un exemple
  d'import, qu'AssetMapper suivait jusqu'à un fichier qui n'existe pas. Un site qui écartait la feuille par
  `excluded_patterns` peut retirer ce réglage.
- Un bouton occupé dont le libellé est dans un élément, comme celui d'`AnimatedButton`, garde son nom pour les lecteurs
  d'écran : le libellé est caché par son opacité, plus par `visibility: hidden`.
- Là où le système force ses couleurs, ce qui est enfoncé, courant, coché ou sélectionné se voit de nouveau, dans les
  couleurs d'une sélection : un bouton, une bascule, une réaction, une page, un onglet, une étape, une ligne de tableau
  ou d'arbre. `progress` et `meter`, qui disparaissaient, ont un bord et une valeur ; les échantillons d'un sélecteur de
  couleur, la légende d'un graphique et les niveaux d'un calendrier d'activité gardent leurs couleurs ; un bouton occupé
  cache son libellé sous son anneau.
- Une rangée sélectionnée garde son remplissage dans un tableau `isStriped`, où une sur deux prenait celui des
  rayures, et ses couleurs sous le pointeur dans un tableau `hasHover`, là où le système les force.

## 0.8.0-alpha - 2026-12-22

### Ajouté

- `css/families/` : 25 familles de plus, une feuille chacune, qu'un site importe au besoin — les familles de Tailwind
  CSS sauf les six que la palette a déjà, qui gardent leurs teintes, et `brown`, `camo`, `choco`, `jungle` et `sand`
  d'Open Props. Chacune a les treize tons de la palette, numérotés selon leur clarté OKLCH, dans sRGB, et tient la règle
  de contraste avec la palette et toutes les autres familles ; la teinte et le chroma suivent sa source, créditée dans
  la feuille (licence MIT). Copiées dans `dist/families/` par `bin/build.php`.
- `css/social.css` : les couleurs des marques, `--phil-social-<genre>` pour chaque genre international d'adresse de
  `phil/url`, d'après Open Props, Simple Icons pour Instagram (`#FF0069`) et la charte de chaque plateforme ; un élément
  marqué `data-url-type`, comme l'écrit `link_tag()` de `phil/url-bundle`, peint le `svg` de son icône dans la couleur
  de la marque, avec un halo là où la marque seule tombe sous 3:1 sur la surface, et dans la couleur du texte en
  couleurs forcées. Décoratif : le texte du lien garde sa couleur. Copiée dans `dist/social.css`.
- `css/layers/base.css` : l'élément `time`, sans classe, prend des chiffres tabulaires : ses chiffres gardent leur
  largeur quand un script le réécrit dans le fuseau du lecteur, comme le fait la recette `Time` de `phil/ux-kit-bundle`.
- `css/layers/components.css` : un bouton marqué `aria-busy="true"` montre l'indicateur de chargement d'`isLoading` sans
  classe, comme l'écrit la recette `Button` de `phil/ux-kit-bundle`.
- `css/tokens/palette.css` : les tons `15` et `99` de `brand`, `red`, `green`, `amber`, `blue` et `violet`, que seul
  `neutral` avait : chaque teinte a treize tons.

### Modifié

- `css/layers/components.css` : l'accordéon est habillé par `data-slot="accordion"`, ses `details` séparés par des
  filets, comme l'écrit la recette `Accordion` de `phil/ux-kit-bundle`, sous `:where()` ; `isAccordion`,
  `isAccordionItem`, `isAccordionTrigger` et `isAccordionContent` habillent de même, sans spécificité non plus, pour le
  balisage écrit à la main.
- `css/layers/components.css` : l'alerte est habillée par `data-slot="alert"` et ses parties par `alert-title`,
  `alert-description` et `alert-action`, sous `:where()` ; une icône placée en premier se met dans une colonne sans
  classe, là où `hasIcon` le faisait. `isAlert`, `isAlertTitle`, `isAlertDescription` et `isAlertAction` habillent de
  même le balisage écrit à la main, en attendant qu'il passe par la recette `Alert`.
- `css/layers/base.css` : un `select` sans `multiple` ni `size` devient la liste de choix personnalisable là où le
  navigateur lit `appearance: base-select` : son bouton se lit comme un champ, sa liste `::picker(select)` comme un
  panneau en relief, ses options à la hauteur d'une cible tactile, la choisie en graisse moyenne avec sa coche
  `::checkmark` dans la marque, son `::picker-icon` retourné pendant qu'elle est ouverte. Les touches, la recherche
  par frappe et les rôles restent ceux du navigateur ; ailleurs, le `select` natif.
- `css/layers/components.css` : la petite liste de choix se lit dans `data-slot="select"` et `data-size="sm"`, sous
  `:where()`, comme l'écrit la recette `Select` de `phil/ux-kit-bundle`.

### Retiré

- `css/layers/components.css` : les classes de la liste de choix faite d'une bulle, `isSelectTrigger`,
  `isSelectValue`, `isSelectIcon`, `isSelectContent`, `isSelectViewport`, `isSelectScroll`, `isSelectGroup`,
  `isSelectLabel`, `isSelectItem`, `isSelectItemText`, `isSelectIndicator` et `isSelectSeparator` : la recette
  `Select` est maintenant le `select` natif, habillé par la couche de base.

## 0.7.0-alpha - 2026-12-18

### Ajouté

- `css/layers/components.css` : le résumé des erreurs, `isErrorSummary`, les erreurs d'un formulaire réunies au-dessus
  de lui dans la tonalité du danger, quelle que soit la classe de tonalité qu'il porte, son anneau de focus sur `:focus`
  puisqu'un script lui donne le focus, et son titre, `isErrorSummaryTitle`, au-dessus de la liste de ses liens.

### Modifié

- Le README montre le badge OpenSSF Scorecard.
- `doc/elements.md` : les listes sans puces. Safari, avec VoiceOver, cesse d'annoncer une liste dont les puces sont
  retirées, sauf si elle est dans un `nav` ou porte un rôle : la page nomme le rôle que veut chaque composant qui retire
  les puces d'un `ul` ou d'un `ol`, `role="list"` ou celui de son widget. Les exemples de `doc/components.md` la
  suivent, le menu déroulant et un nouvel exemple de l'étapier, et un test vérifie les deux contre
  `css/layers/components.css`.

## 0.6.2-alpha - 2026-12-11

### Corrigé

- `css/layers/base.css` : le mouvement réduit, sous `prefers-reduced-motion: reduce` ou sous `data-motion="reduce"`,
  atteint les pseudo-éléments d'une transition de vue, `::view-transition-group(*)`, `::view-transition-old(*)` et
  `::view-transition-new(*)`, de la racine ou d'une transition limitée à un élément, et arrête une animation liée au
  défilement, remise sur la chronologie du document par `animation-timeline: auto` : sa durée de 0,01 ms s'étalait sur
  toute l'étendue du défilement.

## 0.6.1-alpha - 2026-11-26

### Ajouté

- `css/layers/components.css` : le décor saisonnier, `isSeasonalDecor`, qui ne prend aucune place, son canevas posé
  sur la page sans prendre de clic, `isSeasonalDecorCanvas`, son coquelicot fixé dans un coin du bas,
  `isSeasonalDecorPoppy`, le bouton qui le ferme dans l'autre, `isSeasonalDecorClose`, les œufs d'une chasse,
  `isSeasonalEgg`, des cibles de 2.75rem, et leur compte, `isSeasonalDecorCounter`, caché tant qu'il est vide ; le
  canevas, le bouton et les œufs omis sur papier.
- `css/layers/components.css` : le podium, `isPodium`, le deuxième, le premier et le troisième côte à côte dans
  `isPodiumPlaces`, chaque `isPodiumPlace` par son `data-place`, son nom, son pointage et sa marche, `isPodiumStep`,
  dont la hauteur dit la place ; `data-state="waiting"` retient les marches et les noms en bas et `rising` les monte,
  le troisième d'abord, en 1,2 seconde, seulement sans `prefers-reduced-motion: reduce` ; une bordure sur les marches
  sous les couleurs forcées.
- `css/layers/components.css` : la carte à gratter, `isScratchCard`, son prix, `isScratchCardPrize`, sous sa couche,
  `isScratchCardCover`, grattée du doigt sans défilement, son bouton, `isScratchCardButton`, et son message,
  `isScratchCardMessage`, caché tant qu'il est vide.
- La documentation des éléments donne la forme d'un tableau de données que supposent les styles : une rangée
  d'en-têtes de colonne avec `scope="col"`, des en-têtes de rangée avec `scope="row"`, aucune cellule d'en-tête sur
  plusieurs colonnes ou rangées et aucun attribut `headers`, un groupe de colonnes comme un tableau à lui avec sa
  `caption`, une rangée de totaux avec son en-tête dans sa première colonne.
- `css/layers/components.css` : le bouton des sons d'une célébration, `isCelebrationSound`, en petits caractères, omis
  sur papier.

## 0.6.0-alpha - 2026-11-24

### Ajouté

- `css/layers/components.css` : la plage du sélecteur de date, `isDatePicker.hasRange`, ses deux champs dans des
  libellés `isDatePickerPart` et ses deux mois dans `isDatePickerMonths`, chacun un `isDatePickerCalendar`, côte à
  côte là où le panneau contient les deux et empilés là où il ne le peut pas ; les jours de la plage, marqués par
  `data-range`, remplis et soulignés, son début et sa fin remplis en ton vif et en gras, dans les couleurs de la
  sélection du système sous les couleurs forcées, le remplissage apparaissant en fondu seulement sans
  `prefers-reduced-motion: reduce`.
- `css/tokens/palette.css` : `--phil-neutral-15`, `oklch(0.15 0.012 265)`, `#090B10`.
- `css/layers/components.css` : `isThemeSwitcher`, le groupe du choix du jeu de couleurs, sans le cadre d'un
  `fieldset` ; `isStickyHeader`, un en-tête gardé en haut de l'écran, la marge de défilement de la racine gardée
  sous lui par `--phil-sticky-header-size`, et `hasHideOnScroll`, qui le fait glisser hors de vue tant que
  `data-hidden` est posé, d'un coup sous `prefers-reduced-motion: reduce` ; `isTimeline`, `isTimelineItem`,
  `isTimelineDate` et `isTimelineContent`, des entrées datées le long d'une ligne avec leurs marqueurs, dans la couleur
  du texte sous les couleurs forcées ; `hasFloatingLabel`, un libellé dans son contrôle vide qui monte au-dessus de lui
  une fois que le contrôle a une valeur ou le focus, sans mouvement sous `prefers-reduced-motion: reduce`.

### Modifié

- La surface sombre, `--phil-color-surface` dans le jeu sombre, est `--phil-neutral-15` : le texte y atteint 17:1 et
  le texte atténué 7,3:1, tous deux au-dessus du 7:1 du critère de succès 1.4.6.
- Les hauteurs de l'écran sont en `svh`, qui reste en place pendant que les barres du navigateur d'un téléphone vont et
  viennent : `isFullHeight` à `100svh`, `isBleed` à `40svh` sous 48rem, et la liste d'`isSelectViewport` dans l'écran.
  Les dialogues, les panneaux et la visionneuse gardent `dvh`, qu'ils remplissent.
- `doc/themes.md` écrit le choix de jeu de couleurs du lecteur sur la racine, ou rien pour celui du système.

## 0.5.0-alpha - 2026-11-12

### Ajouté

- `css/tokens/colors.css` : `--phil-color-veil`, noir à 72 % dans les deux jeux, et `--phil-color-on-veil`, le texte
  clair dessus, qui atteint 9:1 sur une image blanche.
- `css/layers/components.css` : `hasOverlayCaption`, une figure dont la légende est posée sur le pied de son image,
  sur le voile ; `isGallery.hasLayoutCarousel`, ses figures en une rangée qui défile et s'aimante, un marqueur par
  figure par `::scroll-marker` nommé par `attr(data-marker)`, et un bouton de chaque côté par `::scroll-button()`,
  nommés par `attr(data-previous)` et `attr(data-next)`, là où le navigateur les dessine, de droite à gauche le bouton
  du début se tenant à droite et pointant vers elle, celui de la fin vers la gauche ; `isHotspots`, `isHotspotsList` et
  `isHotspot`, les points sur une image, placés par `hasHotspotX0` à `hasHotspotX100` et `hasHotspotY0` à
  `hasHotspotY100` par pas de cinq, ou par un `attr()` typé de leurs `data-x` et `data-y`, une liste sous l'image sous
  36rem ; `isHero`, `hasHeroScreen`, `hasHeroLarge`, `hasHeroStart`, `hasHeroCenter`, `isHeroMedia` et
  `isHeroContent` ; `isVideo`, gardée au rapport de ses `width` et `height` ; `isFigureGroup` avec `hasTwoColumns`,
  `hasThreeColumns` et `hasFourColumns`.
- `css/layers/components.css` : les cadres d'une image tirés des jetons, `hasRounded` (`--phil-image-radius`),
  `hasFramed` (`--phil-image-frame-width`, `--phil-image-frame-color`) et `hasRaised` (`--phil-image-shadow`) ;
  `hasToken`, une boîte carrée que l'image couvre, recadrée en disque dans un anneau (`--phil-image-token-width`,
  `--phil-image-token-color`) ; `hasPixelated`, `image-rendering: pixelated`.
- `hasTransition`, le nom d'une image dans une transition de vue : `--phil-image-transition`, fixé par une classe du
  site, ou le `data-transition` de l'image par un `attr()` typé là où le navigateur en lit un, Chromium 133 et plus
  récent.
- Les images sur papier : une figure, un élément d'une galerie, une visionneuse, une image à points et une bannière
  jamais coupées entre deux pages, une légende gardée avec son image, une image jamais plus haute que
  `--phil-image-print-height` (85% de la page) et montrée entière à moins qu'elle couvre sa boîte, une légende, le
  contenu d'une bannière ou un point posé sur une image imprimé avec son voile, un carrousel imprimé comme la grille
  d'une galerie sans marqueurs ni boutons, une galerie différée rendue entière, le bouton de fermeture et
  l'arrière-plan d'une visionneuse et le canevas d'une célébration omis.
- `css/layers/components.css` : `isCelebration`, `isCelebrationMessage` et `isCelebrationCanvas`, le canevas d'une
  célébration fixé sur toute la page au-dessus de son contenu, laissant passer chaque clic, et jamais montré sous le
  mouvement réduit, que le système le demande ou qu'un ancêtre porte `data-motion="reduce"`.
- `isAspectRatio` lit le rapport de sa classe, `hasRatio16x9`, `hasRatio4x3`, `hasRatio3x2`, `hasRatio1x1`,
  `hasRatio21x9`, `hasRatio3x4`, `hasRatio2x3` et `hasRatio9x16`, comme le fait une image, ou de ses
  `data-ratio-width` et `data-ratio-height` par un `attr()` typé là où le navigateur en lit un, Chromium 133 et plus
  récent ; sinon `--phil-aspect-ratio`, sinon un carré.
- `isBadge` lit la couleur de son `data-color` par un `attr()` typé là où le navigateur en lit un, dans
  `--phil-badge-color`.

### Modifié

- Un rapport d'aspect et la couleur d'un badge n'ont plus besoin d'un attribut `style`, et tiennent sous une
  politique de sécurité du contenu stricte. `--phil-aspect-ratio` et `--phil-badge-color`, fixés par une classe,
  fonctionnent encore partout ; un rapport ou une couleur donnés seulement dans un attribut de données s'appliquent là
  où le navigateur type `attr()`.
- L'alias de branche de `dev-main` est `0.5.x-dev` ; `package.json` est à `0.5.0`.

### Corrigé

- Les dates de 0.3.0-alpha et de 0.4.0-alpha, toutes deux publiées le 2026-11-11.

## 0.4.0-alpha - 2026-11-11

### Ajouté

- `css/tokens/colors.css` : `--phil-color-placeholder-brand`, `-red`, `-green`, `-amber`, `-blue` et `-violet`, des
  tons discrets en clair et en sombre pour la boîte d'une image pendant son chargement.
- `css/layers/components.css` : avec `isImage`, `hasPlaceholderNeutral`, `hasPlaceholderBrand`, `hasPlaceholderRed`,
  `hasPlaceholderGreen`, `hasPlaceholderAmber`, `hasPlaceholderBlue`, `hasPlaceholderViolet`, et `hasPlaceholder`, qui
  lit `--phil-image-placeholder` fixé par une classe du site ; `hasPreview`, l'aperçu flou que peint le kit disposé
  comme l'image, couvrant ou contenu ; `isDescription`, le dévoilement d'une longue description sous une image ;
  `isGallery.isDeferred`, ses cellules rendues avec `content-visibility: auto`, gardées hors écran au rapport de leurs
  `data-width` et `data-height` lus par un `attr()` typé, ou dans une cellule carrée haute de `--phil-gallery-column`
  là où le navigateur ne le type pas, leur taille retenue une fois rendues, et débordant dans l'espacement de la
  largeur de l'anneau du focus, que leur confinement de peinture couperait ; là où les couleurs sont forcées,
  `isLightboxTrigger` garde le cadre d'un bouton système.

### Modifié

- L'alias de branche de `dev-main` est `0.4.x-dev` ; `package.json` est à `0.4.0`.

## 0.3.0-alpha - 2026-11-11

### Ajouté

- `css/layers/components.css` : `isCredit`, `isLicense` et `isCreation`, une ligne chacun sous la légende d'une
  image ; `isGallery`, un conteneur dont la liste dispose ses figures dans une grille de colonnes larges d'au moins
  `--phil-gallery-column`, lue par une requête de conteneur, son espacement `--phil-gallery-gap` grandissant à partir
  de 48rem ; `isLightbox`, `isLightboxTrigger`, un bouton sans remplissage qui garde l'anneau du focus,
  `isLightboxDialog`, un dialogue aussi large que l'écran dont l'image est montrée entière, et `isLightboxClose`, dans
  son coin de fin.

### Modifié

- L'alias de branche de `dev-main` est `0.3.x-dev` ; `package.json` est à `0.3.0`.

## 0.2.0-alpha - 2026-11-11

### Ajouté

- `css/layers/components.css` : `isImage`, une image du contenu comme bloc, jamais plus large que son conteneur, sa
  hauteur suivant sa largeur, pour les composants `Image` et `Picture` du kit UX PHIL.
- Avec `isImage` : les dispositions `hasLayoutFixed` et `hasLayoutFullWidth` ; les rapports `hasRatio16x9`,
  `hasRatio4x3`, `hasRatio3x2`, `hasRatio1x1`, `hasRatio21x9`, `hasRatio3x4`, `hasRatio2x3`, `hasRatio9x16`, et
  `hasRatio`, qui lit `--phil-image-ratio` fixé par une classe du site, jamais par un style en ligne ; les ajustements
  `hasFitCover` et `hasFitContain` ; les recadrages `hasPositionCenter`, `hasPositionTop`, `hasPositionBottom`,
  `hasPositionLeft` et `hasPositionRight`.

### Modifié

- L'alias de branche de `dev-main` est `0.2.x-dev` ; `package.json` est à `0.2.0`.

## 0.1.1-alpha - 2026-11-11

Publiée par erreur avec le contenu de 0.1.0-alpha ; utilisez 0.2.0-alpha.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `css/tokens/dimensions.css` : des échelles d'espacement, de texte, de rayon et d'ombre en tailles de t-shirt
  (`--phil-space-3xs` à `--phil-space-4xl`, `--phil-text-xs` à `--phil-text-4xl` sur un rapport modulaire), les
  multiplicateurs globaux `--phil-scale`, `--phil-scale-space`, `--phil-scale-text` et `--phil-scale-radius`, des piles
  de polices système, des interlignes et des mesures, des graisses, des épaisseurs de trait, les hauteurs des contrôles
  avec une cible tactile de 2.75rem, la taille d'une case à cocher, des largeurs de panneau, l'empilement, l'opacité
  désactivée et les mélanges d'un survol et d'un appui, l'anneau du focus, des durées et des accélérations.
- `css/tokens/palette.css` : sept teintes OKLCH — neutre, marque, rouge, vert, ambre, bleu, violet — de onze tons
  numérotés par leur luminosité, 05 à 95, et le neutre 99 ; chaque ton dans sRGB.
- `css/tokens/colors.css` : les rôles de couleur en un thème, chacun un `light-dark()` de deux tons : la surface, la
  surface surélevée, le texte, le texte atténué, le lien, l'anneau du focus, la bordure, l'ombre, l'arrière-plan et les
  cinq niveaux d'un calendrier d'activité ; la grille remplissage/bordure/dessus ×
  discret/vif des rôles marque, neutre, danger, succès, avertissement et info. La page suit le système ;
  `data-theme="light"`, `"default"` ou `"dark"` choisit, sur la racine ou sur n'importe quel élément.
- `css/layers/base.css` : la base sans classes — le dimensionnement des boîtes, la page, les titres, les paragraphes,
  les listes, `hgroup`, les liens, l'anneau du focus, les médias, les figures, `small`, `hr`, le code, les citations,
  `mark`, `kbd`, `abbr`, `dt`, `dd`, `hidden` ; les formulaires — `fieldset`, `legend`, `label`, chaque type
  d'`input`, `select`, `textarea`, `:disabled`, `:user-valid`, `:user-invalid`, `aria-invalid` — avec le balisage du
  `form_row` de Symfony habillé tel qu'il vient ; `button` et ses équivalents, qui lisent six couleurs
  `--phil-tone-*` ; les tableaux avec leur débordement dans une `figure` ; `dialog`, modal ou non, avec son
  `::backdrop`, un popover n'en ayant aucun, et apparaissant en fondu dans la couche supérieure ; `details` animé
  jusqu'à `height: auto` là où le navigateur le permet ;
  `nav` et `aria-current` ; `progress`, `meter` ; `[popover]` — et les préférences d'affichage du lecteur : la fin
  de chaque animation sous `prefers-reduced-motion` ou `data-motion="reduce"`, le texte atténué et les bordures en
  plein contraste sous `prefers-contrast: more` ou `data-contrast="more"`, et la racine à 112,5 % ou 125 % sous
  `data-text-size="large"` ou `"larger"`.
- `css/layers/layout.css` : `isStack`, `isCluster`, `isCenter`, `isNarrow`, `isSplit` (deux colonnes à partir de
  48rem), `isGrid`, `isFullHeight`, `isCover` avec `isCoverBody`, `isBleed` et son `hasEntrance` en biais, chaque
  espacement une propriété personnalisée
  à lui.
- `css/layers/components.css` : `isEyebrow`, `isHeadline`, le dévoilement par découpe `isReveal` avec ses états
  `isRevealing`, `isPulsing` et `isCurrent` et les propriétés personnalisées `--phil-reveal-size`,
  `--phil-reveal-duration` et `--phil-reveal-caret`, le bouton pause/lecture `isRevealToggle`, `isLogo`, `isProse`, la
  réaction `isReaction` avec une cible tactile de 2.75rem et le sélecteur `isReactionPicker` et
  `isReactionPickerPanel` ; les tons `isPrimary`, `isNeutral`, `isDanger`, `isSuccess`, `isWarning` et `isInfo` sur
  n'importe quel composant ; les tailles `isSmall` et `isLarge`, héritées ; les allures de bouton `isButton`,
  `isSecondary`, `isGhost`, `isLink`, `isOutline`, `isLoading`, `hasIcon`, `isIconOnly` et
  `isButtonGroup` ; `isBadge` et `isAlert` avec `isLoud` ; `isCard` avec `isCardMedia`, `isCardBody`, `isCardTitle` et
  `isCardLink` ; `isEmptyState` ; `isTabs` ; `isSheet` avec `isStart`, `isTop` et `isBottom` ; `isSwitch` ;
  `isTooltip` avec `hasTooltip` ; `isDropdown` avec `isDropdownMenu` ; `isAccordion` ; `isBreadcrumb` ;
  `isPagination` ; `isStepper` avec `isDone` ; `isCarousel` ; `isSpinner` ; `isSkeleton` ; `isAvatar` ; `isSeparator`
  avec `isVertical` ; `isActivityCalendar` ; une classe à elle pour chaque partie des recettes du kit, de
  `isCardHeader`, `isDialogClose`, `isSelectItem` ou `isTabPanel` à `isTableRow`, listées dans `doc/components.md`, les
  règles ne lisant aucun des attributs de données des recettes ; `isStriped`, `hasHover` et `isScrollable` pour les
  tableaux ; `isQrCode` avec `isQrCodeCaption` ; les classes `hl-*` du code surligné dans des rôles de couleur ;
  `.ujo-print-fallback`, le repli des médias UJO (Universal JSON Output) montré seulement sur papier.
- `css/layers/utilities.css` : `isVisuallyHidden`, `isSkipLink`, `isMuted`, `isGrow`.
- `css/phil-ux.css`, l'entrée qui ordonne les sept couches et importe chaque fichier dans la sienne ;
  `dist/phil-ux.css`, la même en un fichier ; `dist/tokens.json`, les jetons au format du Design Tokens Community Group
  (2025.10), générés à partir du CSS, qui reste la source ; `bin/build.php`, qui écrit les deux, les tests échouant
  tant que l'un ou l'autre est périmé ; `package.json` pour npm, qui exporte `tokens.json`.
- `Color\Oklch` : une couleur OKLCH lue du CSS, convertie en sRGB linéaire, sa gamme, sa luminance relative WCAG et le
  rapport de contraste entre deux couleurs.
- `Token\TokenSheet`, `Token\Tone` et `Token\Scheme` : les propriétés personnalisées d'une ou de plusieurs feuilles de
  style, la dernière l'emportant ; les tons de la palette, les rôles de la grille, et une propriété résolue dans un jeu
  de couleurs par `var()`, leurs replis et `light-dark()`.
- `Contrast\ContrastRule`, `Contrast\Pair` et `Contrast\Violation` : la règle de contraste sur une feuille de jetons —
  des tons à 50 d'écart à 4,5:1 et à 40 d'écart à 3:1, chaque ton dans sRGB, les paires de la page, du calendrier
  d'activité et de la grille sur les deux surfaces et dans les deux jeux, et les paires qu'ajoute un site.
- `Stylesheet\StylesheetBundler` : les importations en couches d'une entrée incorporées comme blocs `@layer` ; une
  importation hors du répertoire de l'entrée, absolue ou remontant au-dessus de lui, refusée.
- `Token\DesignTokens`, `Token\Calc` et `Token\Quantity` : les propriétés personnalisées d'une feuille comme jetons
  DTCG — des groupes à partir des noms, des alias à partir de `var()`, des couleurs, des dimensions, des durées, des
  nombres, des graisses et des familles de polices, des courbes de Bézier cubiques et des ombres, `calc()` calculé dans
  des bornes, la valeur sombre de `light-dark()` et le CSS tel qu'écrit dans une extension, ce qui n'a pas de type omis
  et nommé ; les cibles de fuzzing `calc` et `design-tokens`.
- `Exception\UxCssException`, `Exception\InvalidColor`, `Exception\UnreadableSheet`.
- `css/layers/components.css` : les classes des recettes `ColorPicker`, `DatePicker`, `CopyButton`, `AnimatedButton`,
  `Tree`, `Rating`, `NumberInput`, `FileInput`, `Tag`, `RelativeTime`, `ProgressRing`, `Sparkline` et `BeforeAfter` ;
  `isStepperItem`, `isStepperLabel`, `hasActivityCalendar`, `isActivityCalendarDay`, `isActivityCalendarBlank`,
  `isActivityLegend` ; la flèche
  d'`isTooltip`, sur le bord nommé par `isTop`, `isBottom`, `isStart` ou `isEnd`, en propriétés logiques.
- `css/layers/components.css` : les classes des recettes `AspectRatio`, `Collapsible`, `Kbd`, `Field`, `Item`,
  `ScrollArea`, `Toggle`, `ToggleGroup` et `RadioGroup` du kit UX PHIL, des blocs `LoginForm` et `SignupForm`, et des
  graphiques : `isChart` et ses parties, chaque série dans un ton, la ligne de chaque ton sauf `isPrimary` avec son
  propre tiret ; `isHorizontal` et `isResponsive` sur un champ, `isHorizontal` et `isVertical` sur une zone de
  défilement et un groupe de boutons radio.
