<!-- phil-dev source-sha256=9105ff1bedd84b3a7c5f08c2e19082c3ee5bae97ca961bd2c53aeee9ce8ac42e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/ux-kit-shadcn` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.6.0-alpha.

### Ajouté

- La recette `ErrorSummary` en Tailwind, jumelle de celle du kit PHIL UX : les erreurs d'un formulaire réunies
  au-dessus de lui, chacune un lien vers son contrôle, avec le focus une fois affiché, dans la couleur destructive avec
  un anneau de focus ; son contrôleur `error-summary` est le même fichier. La page des tests navigateur la montre,
  auditée par axe-core dans chaque mode.
- `NumberInput`, `ColorPicker` et `FileInput` prennent l'identifiant, le `aria-describedby` et le `aria-invalid` qu'un
  composant fournit dans `field.control`, comme le fait le `Field` du kit PHIL UX, leur propre `id` l'emportant ; le
  `Field` du kit Shadcn ne fournit rien, rien ne change donc sous lui.

### Modifié

- L'archive garde `tests/`, que nomme l'autoload-dev de `composer.json`, comme l'exige `phil-dev check-packages` ; le
  README montre le badge OpenSSF Scorecard.
- `AutosaveStatus` vise le contrôleur `phil--forms-autosave-bundle--autosave` de `phil/forms-autosave-bundle`,
  le nouveau nom de `phil/forms-autosave`.
- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`.
- Les dépendances de développement prennent `phil/structured-data` 0.2, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.

### Corrigé

- `Video` écrit entre parenthèses le `??` qui trouve sa piste par défaut : Twig 3.15 rend obsolète un `??` sans
  parenthèses à côté d'un autre opérateur, dont la précédence change dans Twig 4. Un test analyse chaque gabarit des
  recettes et échoue sur toute dépréciation de Twig.

## 0.5.0-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-image`, `symfony/ux-toolkit`, `symfony/ux-twig-component`), pour son durcissement
  des requêtes auxquelles les composants répondent ; les versions antérieures ne sont plus acceptées.

### Ajouté

- Comme dans le kit PHIL UX, chaque diapositive d'un `Carousel` est nommée par sa position, « 2 of 5 » : `slideLabel`
  sur `Carousel`, `index`, `count` et `label` sur `Carousel:Item`, les autres nommées par `carousel_controller.js`, le
  même fichier que celui du kit PHIL UX.

## 0.4.0-alpha - 2026-12-08

### Ajouté

- Comme dans le kit UX PHIL, `ux_image_props()` de phil/ux-kit donne aux recettes `Image`, `Picture` et `Hero` leurs
  props à partir du moteur de `symfony/ux-image` 3.8, expérimental : son fournisseur, ses préréglages, sa qualité, ses
  formats et ses largeurs, écrits avec les utilitaires du kit, jamais avec un attribut `style`.

### Modifié

- Les dépendances de développement comprennent `symfony/ux-image` 3.8.

## 0.3.1-alpha - 2026-11-26

### Ajouté

- Comme dans le kit UX PHIL, les recettes `SeasonalDecor`, un décor pour les fêtes avec son coquelicot, sa chasse aux
  œufs et son code secret, la fête du jour venant de `seasonal_decor()` de phil/ux-kit ; `Podium`, les trois premiers
  montant sur leurs marches ; et `ScratchCard`, un prix sous une couche grattée, sa couche dans le jeton
  `--muted-foreground`. Leurs contrôleurs, `seasonal_decor_controller.js` et `seasonal_decor_shapes.js`,
  `podium_controller.js` et `scratch_card_controller.js`, sont ceux du kit UX PHIL.
- Dans le README de `Celebration`, comme dans le kit UX PHIL, les exemples que rend une démo : une galerie, un bouton
  pour chacun des effets, rien ne jouant avant qu'on en presse un ; le bouton et les mots tour à tour comme exemples
  vivants aussi.
- Comme dans le kit UX PHIL, huit effets de `Celebration`, `wave`, `rocket`, `rainbow`, `drum-roll`, `applause`,
  `reactions`, `shapes` et `mascot`, ses props `reaction`, `shapes`, `mascot` et `vibrate`, et ses sons, muets jusqu'à
  ce que la personne les active par le bouton de `sounds`, dessiné en Tailwind, `aria-pressed` tant qu'ils sont actifs.
  Son contrôleur et les modules à côté, dont `celebration_sounds.js`, sont ceux du kit UX PHIL.

### Modifié

- L'`effect` de `Celebration` nomme ses onze valeurs dans son type, comme dans le kit UX PHIL.

## 0.3.0-alpha - 2026-11-25

### Ajouté

- Sur `Celebration`, comme dans le kit UX PHIL : `messages`, des mots dits tour à tour ; `focus`, ce qu'éclaire le
  projecteur et où atterrit le trophée ; les neuf effets `lasers`, `balloons`, `shooting-stars`, `streamers`, `coins`,
  `bubbles`, `aurora`, `spotlight` et `trophy` ; le choix de chaque personne, `data-celebrations`, et la lassitude d'une
  session ; les couleurs relues avec le thème ; le *worker* qui peint sur un `OffscreenCanvas` ; le
  `<turbo-stream action="celebrate">` qu'écrit `celebrate()` de phil/ux-kit. Le contrôleur `celebration` et les modules
  à côté, `celebration_effects.js` et `celebration_worker.js`, sont ceux du kit UX PHIL.

### Modifié

- Les dépendances de développement prennent `twig/twig` et `twig/html-extra` 3.31.1 ou plus récent, qui corrige les
  avis sur son bac à sable publiés le 2026-11-24.

## 0.2.0-alpha - 2026-11-24

### Ajouté

- Les recettes `ThemeSwitcher` et son `Script`, `StickyHeader`, `Timeline` et `FloatingLabel`, sous les noms, props,
  blocs et contrôleurs Stimulus du kit UX PHIL, les contrôleurs `theme-switcher` et `sticky-header` étant les mêmes
  fichiers, écrites en Tailwind avec les jetons et les marqueurs `data-slot` du kit Shadcn : les options du sélecteur
  stylées comme les bascules du kit, la marge de défilement de l'en-tête fixée sur la racine par
  `--phil-sticky-header-size`, son glissement désactivé sous `motion-reduce`, les marqueurs de la frise dans la couleur
  du texte sous les couleurs forcées.

### Modifié

- `ComingSoon` garde son illustration à au moins 40 % de la hauteur de l'écran en `svh`, qui reste en place pendant
  que les barres du navigateur d'un téléphone vont et viennent.
- La suite de navigateur audite avec axe-core 4.14.1.
- Les dépendances de développement demandent la dernière version mineure de chaque dépendance (`twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8, `symfony/ux-toolkit` 3.8, `twig/extra-bundle` 3.31, …).

## 0.1.0-alpha - 2026-11-14

### Ajouté

- `manifest.json` et `icon.svg` : le kit pour le Symfony UX Toolkit, qui dépend des paquets npm et des entrées
  d'importmap du kit Shadcn, `shadcn` et `tw-animate-css`.
- Les recettes `Logo`, `AnimatedHeadline` (avec le contrôleur Stimulus `animated-headline`, le même fichier que dans le
  kit UX PHIL), `Illustration` et le bloc `ComingSoon`, sous les noms, props, blocs et contrôleur du kit UX PHIL,
  écrites en Tailwind avec les jetons et les marqueurs `data-slot` du kit Shadcn ; le bouton pause/lecture du titre
  stylé comme le bouton à contour du kit.
- La recette `AutosaveStatus`, sous les props et les attributs Stimulus du kit UX PHIL : la région annoncée et l'avis
  du brouillon d'un formulaire pour le contrôleur d'enregistrement automatique de `phil/forms-autosave`, ses boutons
  stylés comme le bouton à contour du kit.
- Les recettes `ReactionButton` et `ReactionPicker`, sous les props et les attributs Stimulus du kit UX PHIL, pour
  `phil/reactions-bundle`, avec une cible tactile de `min-h-11 min-w-11` ; des attributs d'un bouton, seulement `name`,
  `value`, `title`, `data-*` et `aria-*`.
- La recette `image`, `Image` et `Picture`, sous les noms, props et attributs permis du kit UX PHIL et les noms de props
  de Symfony UX Image, sans service, JavaScript ni style en ligne : les sources dans leur ordre, AVIF d'abord, par
  densité ou par largeur, `sizes` après `auto,` en chargement différé, `priority`, `caption` dans une `figure`,
  `layout`, `aspect`, `fit` et `position` comme utilitaires Tailwind (`max-w-none`, `w-full`, `aspect-video`,
  `aspect-(--image-ratio)`, `object-cover`, `object-top`…), la direction artistique avec les sources d'une requête
  d'abord, les URL `javascript:`, `vbscript:` et `data:` qui ne sont pas des images refusées ;
  `block h-auto max-w-full` avec `data-slot="image"`, `data-slot="picture"` sur l'image, écrits avec `html_attr()` de
  `twig/html-extra`. `Logo` est rendu par ce `Picture`, avec `avif` et `srcset`, son image dimensionnée par
  `[&_img]:h-12 [&_img]:w-auto` sur sa racine.
- La recette `QrCode`, autour du composant de `phil/qr-code-bundle`, sous les props du kit UX PHIL, disposée en
  Tailwind.
- `.gitattributes` : l'archive que télécharge `ux:install` ne contient que les recettes.
- Les versions Tailwind de `ColorPicker`, `CopyButton`, `AnimatedButton`, `Stepper`, `ActivityCalendar`, `Tree`,
  `Rating`, `NumberInput`, `FileInput`, `Tag`, `RelativeTime`, `ProgressRing`, `Sparkline` et `BeforeAfter`, sous les
  noms, props, blocs et contrôleurs du kit UX PHIL ; ce que créent les contrôleurs prend ses classes du gabarit, par
  les `classes` de Stimulus. Pas de `DatePicker` : celui du kit Shadcn porte déjà le nom.
- Les versions Tailwind des blocs `LoginForm` et `SignupForm` et des graphiques `Chart` et `ChartJs`, sous les noms,
  props et blocs du kit UX PHIL ; les séries d'un graphique dans les jetons `chart-1` à `chart-5` du kit Shadcn, chaque
  ligne à partir de la deuxième avec son propre tiret.
- La suite de navigateur : les recettes sur lesquelles agit un utilisateur, dans Chrome par `symfony/panther`, contre
  une feuille de style compilée avec Tailwind, en clair, en sombre et de droite à gauche, sur le cas de test et la page
  de recettes que le kit UX PHIL publie dans `src/Test/`, avec son propre Stimulus épinglé.
- Sur `Image`, `Picture` et `Logo`, les props du kit UX PHIL 0.3 : `preload` par Symfony WebLink, `dark` et `still`,
  `credit`, `license` avec `licenseHref`, `creation` et `creationLabel` dans le nouveau `Image:Figure`
  (`data-slot="image-credit"`, `image-license`, `image-creation`), les images d'autres hôtes refusées par
  `image_origin()` de `phil/ux-kit` à moins d'être listées ; la recette d'image exige `phil/ux-kit` et
  `symfony/web-link`, comme dans le kit UX PHIL.
- Les recettes `Gallery`, une liste dans une grille sur une requête de conteneur (`@container`, `@3xl:gap-4`), et
  `Lightbox`, un `dialog` modal natif ouvert par les déclencheurs de HTML, avec le contrôleur Stimulus `lightbox`, le
  même fichier que dans le kit UX PHIL.
- Sur `Image`, `Picture`, `Logo`, `Gallery` et `Lightbox`, les props du kit UX PHIL 0.4 : `deferred`
  (`fetchpriority="low"`), `placeholder` (`bg-muted`, `bg-primary/10`, `bg-blue-100 dark:bg-blue-950` et les autres
  tons, `bg-(--image-placeholder)`), `preview` (`bg-cover bg-center bg-no-repeat`, peint par le contrôleur Stimulus
  `image-preview`, le même fichier que dans le kit UX PHIL, que copie la recette d'image), `forced` (une source pour
  `forced-colors: active`), `description` et `descriptionLabel` (`data-slot="image-description"`, un `details` lié par
  `aria-describedby`), et les avertissements d'`image_check()` en développement ; une galerie différée saute ses
  figures hors écran avec `[content-visibility:auto]`, chaque `li` au rapport de ses `data-width` et `data-height` sous
  `supports-[…]`, sa cellule débordant dans l'espacement par l'anneau du focus ; le bouton de la visionneuse garde une
  bordure système là où les couleurs sont forcées ; le manifeste de la recette d'image est celui du kit UX PHIL.
- Sur `Logo`, `priority`, `layout`, `aspect`, `fit` et `position` ; sur `ComingSoon`, `logoWidth`, `logoHeight`,
  `logoPriority`, `logoLayout`, `logoAspect`, `logoFit`, `logoPosition` et `illustrationLoading`, sous les props du kit
  UX PHIL 0.4 ; par défaut, la page est inchangée.
- Sur `Image` et `Picture`, `captionPosition` du kit UX PHIL 0.5 : `overlay` pose la légende sur le pied de l'image, la
  figure `grid w-fit max-w-full`, l'image et la légende dans une cellule, la légende
  `self-end bg-black/70 text-white` ; sur `Gallery`, `layout="carousel"`, une rangée qui défile et s'aimante
  (`grid-flow-col snap-x snap-mandatory overflow-x-auto`), ses marqueurs et ses boutons dessinés par `::scroll-marker`
  et `::scroll-button()` par des variantes arbitraires, nommés par `data-marker`, `data-previous` et `data-next`, avec
  `previousLabel`, `nextLabel` et `captionPosition`.
- Les recettes `Hotspots`, `Hero`, `Video` et `Figure`, sous les noms, props et blocs du kit UX PHIL 0.5 : les points
  d'une image placés par `start-[…]` et `top-[…]` aux cinq pour cent près et exactement par un `attr()` typé sous
  `supports-[…]` ; une bannière dont l'image couvre sa boîte, `priority` par défaut, son contenu sur un voile ; une
  vidéo avec `preload="none"`, son affiche, ses sources, ses pistes et sa transcription ; plusieurs images dans une
  grille sous une légende.
- La suite de navigateur épingle axe-core 4.14.0 et audite les images de 0.5 dans chaque mode ; sa page joue le clip
  WebM et les sous-titres WebVTT de `tests/Browser/resources/media`.
- La recette `Celebration`, sous le nom, les props, le bloc et le contrôleur Stimulus du kit UX PHIL 0.5, le fichier
  `celebration_controller.js` étant le même : son message dans une région annoncée polie
  `m-0 text-lg font-semibold`, sa racine `flex flex-col items-start gap-2` avec `data-slot="celebration"`, son canevas
  dans un `template`, `pointer-events-none fixed inset-0 z-50 size-full`, caché par `motion-reduce:hidden` et
  `in-data-[motion=reduce]:hidden`, dessiné dans les jetons `--primary` et `--chart-1` à `--chart-5` ; la suite de
  navigateur la joue par son bouton et par l'événement DOM `celebrate`, vérifie que rien n'est dessiné sous le
  mouvement réduit, et l'audite avec axe-core dans chaque mode.
- Sur `Image` et `Picture` : `structured`, sous le nom du kit UX PHIL 0.5, qui décrit l'image comme un `ImageObject`
  schema.org en JSON-LD par `image_json_ld()` de `phil/ux-kit` et `phil/structured-data`, dans le graphe de la page ou
  dans un script à lui avant l'image, sans nonce ; le README de l'image documente `image_filters()` sur LiipImagine et
  `picture_props()` à partir d'un fournisseur, que les props du kit prennent telles quelles.
- Sur `Image` et `Picture`, sous les noms du kit UX PHIL 0.5 : `frame`, `rounded-lg`, `border border-border` et
  `shadow-md`, ou `token`, `aspect-square object-cover rounded-full border-4 border-primary` à la place du rapport, de
  l'ajustement, des coins et du trait ; `pixelated`, `[image-rendering:pixelated]` ; `transition`, `data-transition` lu
  dans `view-transition-name` par un `attr()` typé sous `supports-[…]`, `--image-transition` ailleurs, jamais un
  attribut `style`. `Gallery`, `Lightbox` et `Hotspots` les portent comme le fait le kit UX PHIL.
- Les images sur papier, par la variante `print:` : une figure, un élément d'une galerie, une visionneuse, une image à
  points et une bannière jamais coupées, une légende gardée avec son image, une image dans `max-h-[85vh]` et montrée
  entière à moins qu'elle couvre sa boîte, ce qui recouvre une image imprimé avec son voile, un carrousel imprimé comme
  une grille sans marqueurs ni boutons, une galerie différée rendue entière, le bouton de fermeture et l'arrière-plan
  d'une visionneuse et le canevas d'une célébration omis ; de droite à gauche, les boutons d'un carrousel pointent dans
  l'autre sens, par `rtl:`.
- La suite de navigateur exécute aussi les tests des images et de la célébration sous la politique de sécurité du
  contenu stricte de `RecipesPage`, ne trouve rien de refusé sur aucune page stricte et voit un attribut `style`
  refusé ; elle vérifie les cadres, le jeton, le pixel art et une transition de vue, les images sur papier et de droite
  à gauche, et audite les cadres et une galerie de visionneuses avec axe-core.
- La suite de navigateur compare chaque disposition des images, une image `fixed`, `constrained`, `full-width` et
  recadrée à un rapport, une galerie en grille et une figure de trois colonnes, avec ses propres captures d'écran de
  référence, par `BrowserTestCase::assertLooksLike()` du kit UX PHIL 0.5.
- La recette `Carousel`, avec `Carousel:Content`, `Carousel:Item`, `Carousel:Previous` et `Carousel:Next`, sous les
  noms, props et contrôleur Stimulus du kit UX PHIL 0.5, le fichier `carousel_controller.js` étant le même : des
  diapositives sur l'aimantation de défilement native du navigateur (`[scroll-snap-type:inline_mandatory]`, une
  diapositive `basis-[var(--carousel-item,100%)]`, un carrousel vertical dans `--carousel-size`), dans une région
  nommée sur une grille de trois colonnes, ses boutons dessinés en ligne avec les classes de chaque `variant` et `size`
  du bouton du kit Shadcn, son bouton de pause quand il joue, imprimé une diapositive après l'autre sans ses boutons ;
  aucune bibliothèque de carrousel, et aucune recette du kit Shadcn nommée par son manifeste. La suite de navigateur le
  fait défiler à son bouton et à sa touche fléchée, en clair, en sombre et de droite à gauche.
- Les recettes suivent les classes du kit Shadcn 3.7 : `focus-visible:ring-3`, `rounded-lg` et les hauteurs de bouton
  du style Nova, `ReactionPicker` sur `rounded-lg ring-1 ring-foreground/10`, les champs de `LoginForm` et
  `SignupForm` comme l'`Input` du kit quand ils sont invalides ; des classes logiques, `[&_th]:text-start` dans `Chart`
  et `ChartJs` et `slide-in-from-end-8` dans `ComingSoon`, venant de tw-animate-css 1.3.4.
- Un test installe des recettes avec `ux:install` à partir de l'archive du kit dans le sous-répertoire `ui`, et vérifie
  que les identifiants des contrôleurs du kit sont préfixés et que ceux du contrôleur d'un bundle sont laissés tels
  quels.
- `phil/ux-kit` exigé en développement en `^0.5@dev`, `phil/structured-data` en `^0.1@dev`, le Symfony UX Toolkit en
  `^3.7.1`, et `ext-zip` pour l'archive du kit que sert le test d'installation.
