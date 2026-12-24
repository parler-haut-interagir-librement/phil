<!-- phil-dev source-sha256=d26a3279510a8c3e263cef15ec26e894659f31908a3ae4cfa453ceedf397498b -->
# phil/ux-kit-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/ux-kit-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/ux-kit-bundle)

**Des composants accessibles pour le Symfony UX Toolkit : des recettes Twig habillées par phil-ux, images adaptatives
comprises, installées avec `ux:install --kit`.**

Le kit est un dossier de recettes disposé comme le Symfony UX Toolkit l'attend, son `manifest.json` à la racine. Chaque
recette est un composant Twig — et son contrôleur Stimulus quand il bouge —, que `ux:install` copie dans l'application,
où il devient le code de l'application. L'apparence vient de phil-ux, la feuille de style de
[`phil/ux-css`](https://github.com/parler-haut-interagir-librement/ux-css), dont dépend chaque recette ; les recettes
n'apportent que leur Twig et leur Stimulus.

Les recettes venues du kit Shadcn en gardent les noms ; leurs props suivent les vocabulaires partagés de PHIL UX. C'est
le seul kit avec lequel les bundles PHIL dessinent.

## État

| Recette | Type | Ce que c'est | État |
|---|---|---|---|
| [Logo](logo/README.md) | composant | Une `Picture` avec ses sources AVIF et WebP et ses densités, ses variantes pour les couleurs forcées, les systèmes sombres et le mouvement réduit, changée selon le thème ou la locale, avec un lien vers l'accueil ; `alt` requis | Implémenté et testé |
| [AnimatedHeadline](animated-headline/README.md) | composant | Un titre dont les mots se révèlent par un découpage, joué une fois ou en boucle avec un bouton de pause ; immobile sous le mouvement réduit ; lu en entier par les lecteurs d'écran | Implémenté et testé |
| [Illustration](illustration/README.md) | composant | Une figure qui montre une image choisie parmi des candidates sur le serveur, par un tirage aléatoire à germe | Implémenté et testé |
| [Image](image/README.md) | composant | Une image du contenu, `Image` ou `Picture` avec ses sources AVIF et WebP, par densité ou par largeur, sous les noms de props de Symfony UX Image : l'image principale préchargée par WebLink, `fetchpriority="low"` pour une image loin en bas, une couleur d'attente des jetons, un aperçu flou facultatif, des variantes pour les couleurs forcées, les systèmes sombres et le mouvement réduit, une description longue, crédit, licence et création, une légende posée sur l'image sur un voile, les images d'autres hôtes refusées sauf si listés, `image_sources()` sur AssetMapper, `image_filters()` sur LiipImagine, `ux_image_props()` sur Symfony UX Image, `picture_props()` par un fournisseur, un `ImageObject` en JSON-LD, des avertissements en développement pour un texte de remplacement de travers, des cadres, des jetons et du pixel art tirés des jetons, un nom pour les transitions de vue, lisible sur papier et de droite à gauche, comparé à des captures de référence, et une commande qui les propose à la place des images écrites à la main ; aucun style en ligne, fonctionne sous une politique de sécurité du contenu stricte | Implémenté et testé |
| [Gallery](gallery/README.md) | composant | Une liste de figures en une grille qui suit son conteneur, chaque image ouverte dans une `Lightbox` sur demande ; une longue galerie rendue à mesure qu'elle approche, par `content-visibility` ; ou un carrousel qui défile et s'aimante sans script, ses marqueurs et ses boutons dessinés par le navigateur là où il le peut | Implémenté et testé |
| [Lightbox](lightbox/README.md) | composant | Une image agrandie dans un `dialog` modal natif, ouvert par les invocateurs de HTML, le contrôleur `lightbox` prenant le relais là où le navigateur ne les exécute pas | Implémenté et testé |
| [Hotspots](hotspots/README.md) | composant | Une image avec des points d'intérêt, une liste de liens par-dessus, chacun placé par des classes et un `attr()` typé, jamais par un style en ligne ; une liste sous l'image sur un téléphone | Implémenté et testé |
| [Hero](hero/README.md) | composant | Une image sur toute la boîte qui reste une vraie image, l'image principale de la page par défaut, et les mots de la page par-dessus sur un voile | Implémenté et testé |
| [Video](video/README.md) | composant | Une vidéo avec les commandes du navigateur qui ne joue jamais d'elle-même : rien de demandé avant la lecture, son affiche, ses sous-titres et sa transcription | Implémenté et testé |
| [Figure](figure/README.md) | composant | Plusieurs images en grille sous une seule légende, un crédit et une licence | Implémenté et testé |
| [AutosaveStatus](autosave-status/README.md) | composant | La région active et l'avis du brouillon d'un formulaire, pour le contrôleur d'enregistrement automatique de `phil/forms-autosave-bundle` | Implémenté et testé |
| [ReactionButton](reaction-button/README.md) | composant | Une réaction de `phil/reactions-bundle` : un bouton qui dit s'il est enfoncé, ou du texte simple ; une cible assez large et haute pour un doigt | Implémenté et testé |
| [ReactionPicker](reaction-picker/README.md) | composant | Les autres réactions de `phil/reactions-bundle` : un dévoilement de simples boutons, pour le contrôleur de sélection du bundle | Implémenté et testé |
| [ComingSoon](coming-soon/README.md) | bloc | Une page pleine hauteur en deux parties : logo, surtitre, titre animé, paragraphes, illustration ; empilées sur les petits écrans | Implémenté et testé |
| [Badge](badge/README.md) | composant | Un court libellé : une étiquette, un état, un compte. | Implémenté et testé |
| [Button](button/README.md) | composant | Un bouton, ou un lien qui en a l'air avec `as="a"`. | Implémenté et testé |
| [ButtonGroup](button-group/README.md) | composant | Des boutons qui vont ensemble, joints : un sélecteur de vue, les périodes précédente et suivante. | Implémenté et testé |
| [Card](card/README.md) | composant | Une carte : son image, un en-tête, son contenu et un pied. | Implémenté et testé |
| [Empty](empty/README.md) | composant | Ce qu'une liste montre quand elle n'a rien : une image, un titre, une phrase, et quoi faire. | Implémenté et testé |
| [Popover](popover/README.md) | composant | Un panneau ouvert par un bouton, sur l'API popover du HTML : il s'ouvre et se ferme, Échap et un clic à l'extérieur le ferment, sans JavaScript ; la feuille de style le place contre son bouton. | Implémenté et testé |
| [QrCode](qr-code/README.md) | composant | Un code QR dans une figure, avec ce qu'il contient écrit à côté, un lien pour une adresse web, dessiné sur le serveur par `phil/qr-code-bundle`. | Implémenté et testé |
| [Tabs](tabs/README.md) | composant | Des onglets au-dessus de panneaux. Sans JavaScript, chaque panneau s'affiche ; avec lui, un à la fois, les flèches, Début et Fin passant d'un onglet à l'autre. | Implémenté et testé |
| [Accordion](accordion/README.md) | composant | Des sections qui s'ouvrent et se ferment, sur `details` et `summary`, sans script : le navigateur en garde une seule ouverte à la fois par le `name` que partagent ses éléments. | Implémenté et testé |
| [Dialog](dialog/README.md) | composant | Une fenêtre modale, sur l'élément natif `dialog` et ses invocateurs : le navigateur rend la page inerte, garde le focus à l'intérieur, la ferme sur Échap et rend le focus. | Implémenté et testé |
| [Sheet](sheet/README.md) | composant | Un panneau qui glisse depuis un bord de l'écran : un `Dialog` qui se tient d'un côté, avec le même contrôleur. | Implémenté et testé |
| [Switch](switch/README.md) | composant | Un contrôle marche-arrêt : une case à cocher au rôle `switch`, que le navigateur coche et soumet sans JavaScript. | Implémenté et testé |
| [Tooltip](tooltip/README.md) | composant | Une courte description d'un contrôle, affichée au survol et au focus : on peut la survoler, elle reste jusqu'à ce qu'on la quitte, et Échap la ferme (WCAG 1.4.13). | Implémenté et testé |
| [Pagination](pagination/README.md) | composant | Les liens entre les pages d'une liste. | Implémenté et testé |
| [Carousel](carousel/README.md) | composant | Des diapositives en rangée, sur l'aimantation native du défilement : elles défilent au toucher, au pavé tactile et au clavier sans JavaScript ; le contrôleur ajoute les boutons, les flèches et, sur demande, la lecture automatique. `::scroll-button()` n'étant que dans un seul moteur, les boutons ne s'y fient pas. | Implémenté et testé |
| [Spinner](spinner/README.md) | composant | Ce qui s'affiche pendant que quelque chose se charge ; phil-ux l'immobilise sous `prefers-reduced-motion`. | Implémenté et testé |
| [Skeleton](skeleton/README.md) | composant | Un espace réservé pour un contenu en route, caché aux lecteurs d'écran ; phil-ux l'immobilise sous `prefers-reduced-motion`. | Implémenté et testé |
| [SkipLink](skip-link/README.md) | composant | Un lien qui passe les blocs répétés sur chaque page, caché jusqu'à ce que le clavier l'atteigne (WCAG 2.4.1). | Implémenté et testé |
| [Alert](alert/README.md) | composant | Un message qui se démarque : une erreur, une confirmation. | Implémenté et testé |
| [Avatar](avatar/README.md) | composant | L'image d'une personne, par-dessus les initiales qui s'affichent quand elle manque ou est brisée, sans script. | Implémenté et testé |
| [Input](input/README.md) | composant | Un champ de texte ; tout attribut atteint l'élément. | Implémenté et testé |
| [Label](label/README.md) | composant | Le nom d'un contrôle de formulaire. | Implémenté et testé |
| [Select](select/README.md) | composant | L'élément `select` du navigateur, personnalisable sous `appearance: base-select`, sans JavaScript. | Implémenté et testé |
| [Separator](separator/README.md) | composant | Une ligne entre deux parties d'une page. | Implémenté et testé |
| [Textarea](textarea/README.md) | composant | Un champ de plusieurs lignes. | Implémenté et testé |
| [Checkbox](checkbox/README.md) | composant | Une case à cocher, dessinée par phil-ux. | Implémenté et testé |
| [Breadcrumb](breadcrumb/README.md) | composant | Où la page se situe dans le site. | Implémenté et testé |
| [DropdownMenu](dropdown-menu/README.md) | composant | Un menu d'actions ouvert par un bouton, sur l'API popover : Échap et un clic à l'extérieur le ferment et le focus retourne au bouton. | Implémenté et testé |
| [Table](table/README.md) | composant | Un tableau de données, qui défile de côté dans sa propre boîte sur un petit écran. | Implémenté et testé |
| [AlertDialog](alert-dialog/README.md) | composant | Une question dans une fenêtre modale : Échap la ferme, un clic à l'extérieur non, le focus commence sur la réponse sans danger. | Implémenté et testé |
| [AspectRatio](aspect-ratio/README.md) | composant | Une boîte tenue à un rapport, son image ou sa vidéo la couvrant. | Implémenté et testé |
| [Collapsible](collapsible/README.md) | composant | Une partie de la page qui s'ouvre et se ferme, sur `details` et `summary`, sans JavaScript. | Implémenté et testé |
| [Field](field/README.md) | composant | Un champ de formulaire — libellé, contrôle, aide, erreurs — et des ensembles de champs sous une légende ; avec `for`, ses parties reliées à son contrôle par `aria-describedby`. | Implémenté et testé |
| [ErrorSummary](error-summary/README.md) | composant | Les erreurs d'un formulaire réunies au-dessus de lui, chacune un lien vers son contrôle, qui prend le focus une fois affiché. | Implémenté et testé |
| [Item](item/README.md) | composant | Une entrée d'une liste : son média, son titre et sa description, ses actions. | Implémenté et testé |
| [Kbd](kbd/README.md) | composant | Une touche du clavier, ou les touches d'un raccourci, sur `kbd`. | Implémenté et testé |
| [Progress](progress/README.md) | composant | La progression d'une tâche, sur l'élément natif `progress`. | Implémenté et testé |
| [RadioGroup](radio-group/README.md) | composant | Des boutons radio qui partagent un nom, entre lesquels le navigateur se déplace avec les flèches. | Implémenté et testé |
| [ScrollArea](scroll-area/README.md) | composant | Une boîte dont le contenu défile à l'intérieur, une région que le clavier atteint quand elle est nommée. | Implémenté et testé |
| [Toggle](toggle/README.md) | composant | Un bouton qui reste enfoncé, sur une case à cocher dans son libellé, sans JavaScript. | Implémenté et testé |
| [ToggleGroup](toggle-group/README.md) | composant | Des boutons à bascule qui vont ensemble, sur des boutons radio ou des cases à cocher, sans JavaScript. | Implémenté et testé |
| [LoginForm](login-form/README.md) | bloc | Un formulaire de connexion dans une carte, pour le form login de Symfony Security. | Implémenté et testé |
| [SignupForm](signup-form/README.md) | bloc | Un formulaire d'inscription dans une carte, chaque champ nommant ses erreurs, un mot de passe jamais réécrit. | Implémenté et testé |
| [ColorPicker](color-picker/README.md) | composant | Le sélecteur de couleur du navigateur, sa valeur hexadécimale et des pastilles parmi lesquelles choisir. Le sélecteur est le champ : il fonctionne seul, sans script. | Implémenté et testé |
| [DatePicker](date-picker/README.md) | composant | Le champ de date du navigateur, qui fonctionne seul, et un bouton qui ouvre un mois sur une grille, dans une bulle. | Implémenté et testé |
| [CopyButton](copy-button/README.md) | composant | Un bouton qui copie un texte, donné ou lu dans un autre élément, et le dit. | Implémenté et testé |
| [Celebration](celebration/README.md) | composant | Un message dit dans une région active, et un effet dessiné sur la page dans un canvas pendant quelques secondes, aux couleurs du thème : confettis, feux d'artifice, jeu de lasers, ballons, une vague à travers la page, un roulement de tambour, une pluie de réactions, les formes et la mascotte du site et onze autres ; le message seul là où le mouvement est réduit ou quand la personne n'en a choisi aucun, moins de pièces quand l'effet est discret ou la personne lasse ; des sons produits sur l'appareil une fois que la personne les active, une vibration avec `vibrate`. Joué d'emblée, sur un événement, par un bouton ou par un Turbo Stream qu'écrit `celebrate()`. | Implémenté et testé |
| [SeasonalDecor](seasonal-decor/README.md) | composant | Un décor pour les fêtes, choisi par le site et éteint par défaut : neige, cœurs, chauves-souris, feuilles qui tombent ou lanternes dessinés sur la page pendant quelques secondes, une image fixe là où le mouvement est réduit, un coquelicot fixe pour un jour du souvenir, une chasse aux œufs à la souris ou au clavier et un code secret ; fermé pour le reste de la fête par son bouton. La fête du jour vient de `seasonal_decor()`, selon les règles de phil/almanac. | Implémenté et testé |
| [Podium](podium/README.md) | composant | Les trois premiers d'un classement sur leurs marches, qui montent l'une après l'autre, le gagnant en dernier, puis dits ; dans leur ordre pour les lecteurs d'écran, debout dès le départ là où le mouvement est réduit. | Implémenté et testé |
| [ScratchCard](scratch-card/README.md) | composant | Un prix décidé par le serveur sous une couverture grattée à la souris, au doigt ou au stylet, ou révélé d'un coup par son bouton ; puis dit, et célébré. | Implémenté et testé |
| [AnimatedButton](animated-button/README.md) | composant | Un bouton, ou un lien quand il a une adresse, qui bouge sous le pointeur et le focus : une lumière qui le balaie, une élévation ou sa flèche poussée vers l'avant. Du CSS seulement. | Implémenté et testé |
| [Stepper](stepper/README.md) | composant | Les étapes d'un processus, celles qui sont terminées marquées, la courante annoncée, lues de haut en bas sur un téléphone. | Implémenté et testé |
| [ActivityCalendar](activity-calendar/README.md) | composant | L'activité dans le temps : une case par jour, chacune lue par son libellé, la couleur jamais seule. Plus large que l'écran, il défile de lui-même et prend le focus pour le faire. | Implémenté et testé |
| [Tree](tree/README.md) | composant | Un arbre d'éléments, selon le motif WAI-ARIA. | Implémenté et testé |
| [Rating](rating/README.md) | composant | Une note sur un nombre d'étoiles : des boutons radio avec un nom, une seule image sans nom, par demi-étoiles. | Implémenté et testé |
| [NumberInput](number-input/README.md) | composant | Un champ numérique avec un bouton de chaque côté. | Implémenté et testé |
| [FileInput](file-input/README.md) | composant | Un champ de fichier qui accepte aussi un dépôt, et qui liste ce qu'il contient avec la taille de chacun. | Implémenté et testé |
| [Tag](tag/README.md) | composant | Une courte étiquette, qu'un bouton peut retirer. | Implémenté et testé |
| [RelativeTime](relative-time/README.md) | composant | Un moment écrit en entier par le serveur, puis par un script comme le temps écoulé depuis maintenant, qu'il garde juste. | Implémenté et testé |
| [Link](link/README.md) | composant | Un lien qui dit en mots qu'il ouvre une nouvelle fenêtre, ou que sa page est encore à créer. | Implémenté et testé |
| [Highlight](highlight/README.md) | composant | Les mots cherchés, marqués dans un texte quels que soient leur casse et leurs accents. | Implémenté et testé |
| [Time](time/README.md) | composant | Une date, une heure ou les deux, écrites en entier par le serveur dans la langue de la page, dans un `time` que les machines lisent ; avec `isLocal`, réécrites dans le fuseau du lecteur, qui sait que c'est le sien. | Implémenté et testé |
| [ProgressRing](progress-ring/README.md) | composant | Une progression en anneau, avec le pourcentage au centre. Du CSS et du SVG seulement. | Implémenté et testé |
| [Sparkline](sparkline/README.md) | composant | Une petite ligne de valeurs, dessinée par le serveur. | Implémenté et testé |
| [BeforeAfter](before-after/README.md) | composant | Deux images l'une sur l'autre, la première coupée là où le dit un curseur. | Implémenté et testé |
| [Chart](chart/README.md) | composant | Un graphique dessiné par le serveur en SVG, en barres ou en lignes, avec le tableau de ses valeurs. | Implémenté et testé |
| [ThemeSwitcher](theme-switcher/README.md) | composant | Le choix du schéma de couleurs, clair, sombre ou celui du système, gardé dans le navigateur et écrit sur la page avant sa première peinture. | Implémenté et testé |
| [Preview](preview/README.md) | composant | Un exemple de composant : sa scène, claire ou sombre à part de la page, son code à copier, ou une page du site dans un cadre que le lecteur redimensionne. | Implémenté et testé |
| [Playground](playground/README.md) | composant | Un exemple dont le lecteur change les propriétés, que le serveur rend de nouveau à chaque choix, par un bouton sans script. | Implémenté et testé |
| [StickyHeader](sticky-header/README.md) | composant | L'en-tête de la page, gardé en haut de l'écran, les ancres s'arrêtant sous lui ; il peut glisser hors de l'écran pendant que le lecteur défile vers le bas, inerte tant qu'il est caché. | Implémenté et testé |
| [Timeline](timeline/README.md) | composant | Des entrées datées le long d'une ligne, chacune avec son marqueur, sa date et son contenu. | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | `ux:install` depuis le dépôt public, les fichiers à copier d'ici là, la feuille de style. |
| [Recettes](doc/fr/recipes.md) | Chaque recette, ses props, ses blocs et son contrôleur. |
| [Images](doc/fr/images.md) | Choisir `layout` et `sizes`, la liste de contrôle du LCP, et `phil:ux-kit:migrate-images`, qui fait passer les images écrites à la main aux recettes. |
| [La vitrine](doc/fr/showcase.md) | Les pages des recettes, éteintes par défaut : exemples, variantes, bac à sable, props et fichiers. |
| [Une page « bientôt »](doc/fr/coming-soon.md) | Une page entière bâtie sur le bloc `ComingSoon`. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application change, et comment. |
| [Défauts à ne pas reprendre](doc/fr/pitfalls.md) | Ce que les kits de composants ratent souvent, et les règles de celui-ci, HTML non fiable compris. |
| [Tests](doc/fr/testing.md) | Comment le kit est testé. |
| [Référence](doc/fr/reference.md) | Chaque fichier du kit. |

## Démarrage rapide

```sh
php bin/console ux:install coming-soon --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

```twig
<twig:ComingSoon
    logoSrc="{{ asset('images/logo.svg') }}"
    logoAlt="Studio"
    eyebrow="{{ 'coming_soon'|trans }}"
    words="Studio"
    :paragraphs="['site.info'|trans]"
    :illustrations="[asset('images/main.png')]"
    illustrationAlt=""
/>
```

## Prérequis

Symfony UX Twig Component 3.9 ou plus récent ; Symfony UX Toolkit 3.9.1 ou plus récent pour installer les recettes ; le
StimulusBundle pour les recettes qui bougent et l'aperçu flou d'`Image` ; `twig/extra-bundle`, `twig/html-extra`,
`symfony/web-link` et le bundle de ce paquet pour `Image`, qui liste les hôtes dont une page peut montrer les images ;
`phil/qr-code-bundle` pour `QrCode` ; `twig/intl-extra` et l'extension `intl` de PHP pour `Time` et `RelativeTime` ; le
composant Translation et le bundle de ce paquet, enregistré, pour les recettes dont les mots viennent de ses catalogues
`phil_ux_kit` : `AnimatedHeadline`, `AutosaveStatus`, `Breadcrumb`, `Carousel`, `Celebration`, `ColorPicker`,
`CopyButton`, `DatePicker`, `Dialog`, `FileInput`, `Gallery`, `Image`, `Lightbox`, `Link`, `NumberInput`, `Pagination`,
`Picture`, `Playground`, `Podium`, `Preview`, `Rating`, `ReactionPicker`, `ScratchCard`, `SeasonalDecor`, `Sheet`,
`SkipLink`, `Spinner`, `Tag`, `ThemeSwitcher`, `Time` et `Video` ; la feuille de style phil-ux de `phil/ux-css`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et le
[code de conduite](CODE_OF_CONDUCT.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, faisant affaire sous le nom Le Gnome Archiviste ; un projet Parler Haut Interagir Librement.
Voir [LICENSE](LICENSE).
