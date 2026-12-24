<!-- phil-dev source-sha256=00bad194ffd83d4dbbe82c99b6e2115e4084719514b7adb17be775b6861f8300 -->
# Propriétés personnalisées

Les classes lisent leurs mesures et leurs couleurs dans des [jetons](tokens.md), et certaines dans une propriété à elles,
que voici. « Oui » : un site la règle, sur un élément ou par une classe à lui. « Non » : la feuille s'en sert pour
elle-même, et elle peut changer ou disparaître dans n'importe quelle version.

## Mise en page

| Propriété | Ce que c'est | Par défaut | À régler |
|---|---|---|---|
| `--phil-stack-gap` | L'écart d'`isStack` | `--phil-space-md` | Oui |
| `--phil-cluster-gap` | L'écart d'`isCluster` | `--phil-space-sm` | Oui |
| `--phil-grid-min` | La largeur minimale d'une colonne d'`isGrid` et d'`isMasonry` | `--phil-panel-sm` | Oui |
| `--phil-grid-gap` | L'écart d'`isGrid` et d'`isMasonry` | `--phil-space-md` | Oui |
| `--phil-section-space` | L'espace au-dessus et au-dessous d'une `isSection` | `--phil-space-3xl` | Oui |
| `--phil-center-measure` | La largeur maximale d'`isCenter` et d'`isNarrow` | `--phil-measure` | Oui |
| `--phil-center-gutter` | La marge intérieure d'`isCenter` | `0` | Oui |
| `--phil-split-gap` | L'écart d'`isSplit` | `0` | Oui |
| `--phil-cover-gap` | L'écart d'`isCover` | `--phil-space-md` | Oui |
| `--phil-cover-padding` | La marge intérieure d'`isCover` | `--phil-space-lg` | Oui |
| `--phil-bleed-min-size` | La hauteur minimale d'`isBleed` | `40svh` | Oui |
| `--phil-truncate-lines` | Les lignes que garde `isTruncate` | `2` | Oui |
| `--phil-billboard-size` | La plus grande taille de texte d'`isBillboard` ; au-delà du défaut, vérifiez qu'un zoom de 200 % agrandit encore le texte | 2,5 × `--phil-text-xl` | Oui |

## Tonalités, boutons et contrôles

| Propriété | Ce que c'est | Par défaut | À régler |
|---|---|---|---|
| `--phil-tone-fill-loud` | Le remplissage fort de la tonalité. Une classe qui règle les six est une tonalité du site | le neutre, la marque sur un bouton | Oui |
| `--phil-tone-fill-quiet` | Son remplissage discret | le neutre, la marque sur un bouton | Oui |
| `--phil-tone-border-loud` | Sa bordure forte | le neutre, la marque sur un bouton | Oui |
| `--phil-tone-border-quiet` | Sa bordure discrète | le neutre, la marque sur un bouton | Oui |
| `--phil-tone-on-loud` | Le texte sur son remplissage fort | le neutre, la marque sur un bouton | Oui |
| `--phil-tone-on-quiet` | Le texte sur son remplissage discret | le neutre, la marque sur un bouton | Oui |
| `--phil-button-fill` | Le remplissage du bouton | `--phil-tone-fill-loud` | Oui |
| `--phil-button-fill-hover` | Son remplissage sous le pointeur | mêlé au texte | Oui |
| `--phil-button-fill-active` | Son remplissage enfoncé | mêlé au texte | Oui |
| `--phil-button-on` | Son texte | `--phil-tone-on-loud` | Oui |
| `--phil-button-border` | Sa bordure | `transparent` | Oui |
| `--phil-control-size` | La hauteur d'un contrôle | `--phil-control-md` | Oui |
| `--phil-control-padding` | La marge intérieure d'un contrôle le long de la ligne ; `--phil-space-sm` pour un champ | `--phil-space-md` | Oui |
| `--phil-control-border` | La bordure d'un champ, celle de son état une fois vérifié | `--phil-color-neutral-border-loud` | Non |
| `--phil-spinner-color` | La couleur de l'anneau qui tourne | `currentcolor` | Oui |
| `--phil-switch-inset` | L'espace autour du bouton d'un interrupteur | `--phil-space-3xs` | Non |
| `--phil-switch-thumb` | Son bouton | `--phil-color-neutral-on-loud` | Non |
| `--phil-switch-track` | Sa piste | `--phil-color-neutral-fill-loud` | Non |
| `--phil-rating-on` | Une étoile de la note | `--phil-color-brand-fill-loud` | Non |
| `--phil-rating-off` | Une étoile au-delà de la note | `--phil-color-neutral-border-loud` | Non |

## Images

| Propriété | Ce que c'est | Par défaut | À régler |
|---|---|---|---|
| `--phil-aspect-ratio` | Le rapport d'`aspect-ratio` | `1` | Oui |
| `--phil-image-ratio` | Le rapport de `hasRatio` | `auto` | Oui |
| `--phil-image-placeholder` | Le ton derrière une image qui se charge, avec `hasPlaceholder` | `--phil-color-surface-raised` | Oui |
| `--phil-image-radius` | Les coins de `hasRounded` | `--phil-radius-md` | Oui |
| `--phil-image-frame-width` | La largeur du trait de `hasFramed` | `--phil-border-sm` | Oui |
| `--phil-image-frame-color` | Sa couleur | `--phil-color-border` | Oui |
| `--phil-image-shadow` | L'ombre de `hasRaised` | `--phil-shadow-md` | Oui |
| `--phil-image-token-width` | La largeur de l'anneau de `hasToken` | `--phil-border-lg` | Oui |
| `--phil-image-token-color` | Sa couleur | `--phil-color-brand-border-loud` | Oui |
| `--phil-image-transition` | Le nom de l'image dans une transition de vue | `none` | Oui |
| `--phil-image-print-height` | La plus grande hauteur d'une image sur papier | `85vh` | Oui |
| `--phil-logo-size` | La hauteur d'`isLogo` | `3rem` | Oui |
| `--phil-figure-column` | La largeur minimale d'une image parmi plusieurs sous une légende | `10rem` | Oui |
| `--phil-card-media-ratio` | Le rapport d'`isCardMedia` | `4 / 3` | Oui |
| `--phil-gallery-column` | La largeur minimale d'une colonne d'`isGallery` | `12rem` | Oui |
| `--phil-gallery-gap` | Son écart | `--phil-space-md` | Oui |
| `--phil-gallery-markers` | La place des marqueurs d'une galerie en carrousel | calculé | Non |
| `--phil-gallery-ring` | La place de l'anneau de focus autour de ses images | calculé | Non |
| `--phil-hotspot-x` | La place d'un point d'intérêt en travers de l'image, que donne sa classe ou son `data-x` | `50%` | Oui |
| `--phil-hotspot-y` | Sa place en hauteur | `50%` | Oui |
| `--phil-before-after-position` | L'endroit de la coupe de `before-after`, qu'écrit son contrôleur | `50%` | Oui |
| `--phil-before-after-handle` | La taille de sa poignée | `--phil-control-sm` | Non |

## Contenu

| Propriété | Ce que c'est | Par défaut | À régler |
|---|---|---|---|
| `--phil-prose-gap` | L'écart d'`isProse` | `--phil-space-md` | Oui |
| `--phil-reveal-size` | La largeur du mot d'un titre, qu'écrit son contrôleur | `auto` | Non |
| `--phil-reveal-caret` | La largeur de son curseur | `0.06em` | Oui |
| `--phil-reveal-duration` | Le temps que prend un mot | `--phil-duration-lg` | Oui |
| `--phil-badge-color` | Le texte et la bordure d'une pastille, réglés par une classe du site | `--phil-tone-on-quiet` | Oui |
| `--phil-badge-own` | La couleur lue de l'attribut | `data-color` | Non |
| `--phil-hl-keyword` | Un mot-clé dans du code coloré | `--phil-color-brand-on-quiet` | Oui |
| `--phil-hl-string` | Une chaîne | `--phil-color-success-on-quiet` | Oui |
| `--phil-hl-number` | Un nombre | `--phil-color-warning-on-quiet` | Oui |
| `--phil-hl-comment` | Un commentaire | `--phil-color-text-muted` | Oui |
| `--phil-hl-name` | Un nom | `--phil-color-info-on-quiet` | Oui |
| `--phil-hl-markup` | Une balise | `--phil-color-danger-on-quiet` | Oui |
| `--phil-timeline-marker` | La taille d'un marqueur de `timeline` | `--phil-space-sm` | Oui |
| `--phil-step-size` | La taille du marqueur d'une étape | `--phil-control-sm` | Non |
| `--phil-activity-cell` | Le côté d'un jour d'`activity-calendar-days` | `--phil-space-sm` | Oui |
| `--phil-carousel-item` | La largeur d'une diapositive | `100%` | Oui |
| `--phil-carousel-gap` | L'écart entre les diapositives | `--phil-space-md` | Oui |
| `--phil-carousel-size` | La plus grande hauteur d'un carrousel vertical | `--phil-panel-sm` | Oui |

## Panneaux

| Propriété | Ce que c'est | Par défaut | À régler |
|---|---|---|---|
| `--phil-dialog-size` | La largeur d'un dialogue ou d'un tiroir | `--phil-panel-md` | Oui |
| `--phil-sheet-offset` | D'où vient un tiroir, selon son côté | `100% 0` | Non |
| `--phil-sticky-header-size` | La hauteur d'un en-tête collant, sous lequel une ancre s'arrête | `--phil-control-lg` | Oui |
| `--phil-anchored-side` | Le côté d'un panneau placé contre son bouton, réglé par `isTop`, `isStart`… | `self-block-end` | Non |
| `--phil-anchored-opposite` | Le côté opposé | `self-block-start` | Non |
| `--phil-anchored-align` | Sa place le long de ce côté, réglée par `isAlignedStart`… | `span-all` | Non |
| `--phil-tooltip-offset` | L'espace entre une info-bulle et son bouton | `0px` | Oui |
| `--phil-tooltip-arrow` | La taille de sa flèche | `--phil-space-xs` | Non |
| `--phil-tooltip-gap` | L'espace et la flèche ensemble | calculé | Non |
| `--phil-tooltip-edge` | La place de la flèche en travers de l'espace | calculé | Non |
| `--phil-tooltip-middle` | Sa place le long du bouton | calculé | Non |
