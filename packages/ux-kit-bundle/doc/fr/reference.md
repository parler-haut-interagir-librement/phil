<!-- phil-dev source-sha256=763619d0c75965509e731b4ae7afdbbec868240de7c803dcce9e03bc62ae2466 -->
# Référence

| Fichier | Ce que c'est |
|---|---|
| `manifest.json` | Le kit : nom, description, licence, page d'accueil, couleur, icône, dépendances |
| `icon.svg` | L'icône du kit |
| `.gitattributes` | Laisse les fichiers propres au paquet hors de l'archive que télécharge `ux:install`, sauf `src/` et `tests/`, que nomme l'autoload-dev de `composer.json` |
| `src/PhilUxKitBundle.php` | `Phil\UxKitBundle\PhilUxKitBundle` : le bundle, `phil_ux_kit.image.hosts`, `allow_localhost` et `check`, `phil_ux_kit.components.subdirectory`, `phil_ux_kit.recipes.check`, la balise `phil_ux_kit.picture_props`, et les fonctions Twig des recettes d'images |
| `templates/layout.html.twig` | `@PhilUxKit/layout.html.twig` : la page qu'étendent les gabarits des bundles |
| `config/routes.php`, `templates/showcase/` | Les routes et les pages de la [vitrine](showcase.md), chargées seulement par une application qui les importe |
| `src/Application/Showcase/RecipeCatalog.php` | `Phil\UxKitBundle\Application\Showcase\RecipeCatalog` : les recettes d'un kit, lues dans leur README, leur `manifest.json` et leur `component.json`, dans la langue demandée |
| `src/Application/Showcase/ShowcaseRecipe.php`, `ShowcaseProp.php`, `ShowcaseControl.php`, `RecipeFile.php` | Une recette de la vitrine, une prop avec ses choix, une valeur choisie pour elle, un fichier qu'elle copie |
| `src/Application/Showcase/RecipeReadme.php`, `ExampleCode.php` | Les exemples et les notes d'un README ; les attributs lus et écrits dans le code d'un exemple |
| `src/Infrastructure/Showcase/ExampleRenderer.php`, `ShowcaseController.php` | Rend un exemple, ou journalise pourquoi il ne l'est pas ; les pages |
| `src/Application/RecipeNames.php`, `src/Infrastructure/Twig/KitExtension.php` | `phil_ux_kit()` : le nom d'un composant du kit dans l'application, son sous-dossier d'abord |
| `src/Infrastructure/DependencyInjection/KitSubdirectoryPass.php` | Lit le sous-dossier dans la configuration de l'UX Toolkit, à moins que `phil_ux_kit.components.subdirectory` ne le dise |
| `src/Infrastructure/DependencyInjection/RequiredRecipesPass.php` | Rassemble les `extra.phil-ux-kit.recipes` des `composer.json` des bundles enregistrés |
| `src/Infrastructure/Twig/RequiredRecipes.php` | Journalise les recettes déclarées que l'application n'a pas installées, avec leurs commandes, à la construction du conteneur |
| `src/Application/ImageOrigin.php` | `Phil\UxKitBundle\Application\ImageOrigin` : d'où vient l'image d'une adresse, ou chaque candidate d'un `srcset`, lue par `phil/url` : `local`, `external` ou `refused` |
| `src/Application/ImageSources.php` | `Phil\UxKitBundle\Application\ImageSources` : les props d'une `Picture` d'après les fichiers d'une image parmi les ressources d'AssetMapper |
| `src/Application/ImageTextCheck.php` | `Phil\UxKitBundle\Application\ImageTextCheck` : ce qu'un développeur a pu laisser de travers dans une image, un texte de remplacement qui est le nom de son fichier, un mot générique ou qui commence par dire que c'est une image, seulement des espaces, une largeur ou une hauteur absente |
| `src/Application/ImageMigration.php`, `src/Application/ImageMigrationFinding.php` | `Phil\UxKitBundle\Application\ImageMigration` : les recettes `Image` et `Picture` proposées à la place des éléments `img` et `picture` d'un gabarit Twig, ou ce qui s'oppose à chacune, et les propositions appliquées |
| `src/Application/PictureProps.php` | `Phil\UxKitBundle\Application\PictureProps` : les props d'une `Picture` pour un objet, du premier fournisseur qui le prend en charge, réduites à celles qui décrivent l'image |
| `src/Application/Contract/PicturePropsProvider.php` | `Phil\UxKitBundle\Application\Contract\PicturePropsProvider` : ce qu'implémente un service, balisé `phil_ux_kit.picture_props` par l'autoconfiguration, pour donner les props d'une image pour les objets qu'il prend en charge |
| `src/Infrastructure/Console/MigrateImagesCommand.php` | `phil:ux-kit:migrate-images` : les propositions d'`ImageMigration` pour les gabarits d'un projet, écrites avec `--write` ; enregistrée avec le composant Console |
| `src/Infrastructure/LiipImagine/ImageFilters.php` | `Phil\UxKitBundle\Infrastructure\LiipImagine\ImageFilters` : les props d'une `Picture` à partir des jeux de filtres de LiipImagine appliqués à une image |
| `src/Infrastructure/UxImage/UxImageProps.php` | `Phil\UxKitBundle\Infrastructure\UxImage\UxImageProps` : les props d'une `Image`, d'une `Picture` ou d'un `Hero` à partir du moteur de rendu de Symfony UX Image |
| `src/Infrastructure/DependencyInjection/ImageFiltersPass.php` | Écarte `ImageFilters` quand les services de LiipImagine ne sont pas enregistrés |
| `src/Infrastructure/StructuredData/ImageJsonLd.php` | `Phil\UxKitBundle\Infrastructure\StructuredData\ImageJsonLd` : l'`ImageObject` d'une image, ajouté au graphe de la page ou écrit dans son propre script JSON-LD |
| `src/Application/CelebrationStream.php` | `Phil\UxKitBundle\Application\CelebrationStream` : le `<turbo-stream action="celebrate">` qui joue une célébration depuis le serveur, et la liste des effets, `EFFECTS` |
| `src/Application/CelebrationMessages.php` | `Phil\UxKitBundle\Application\CelebrationMessages` : les mots de louange qu'une célébration dit à tour de rôle, en anglais et en français, selon la langue d'une locale |
| `src/Infrastructure/Twig/CelebrationExtension.php` | `celebrate()` et `celebration_messages()` |
| `src/Application/Festivities.php`, `src/Application/Festivity.php` | `Phil\UxKitBundle\Application\Festivities` : les fêtes du décor de saison, chacune une règle de phil/almanac, leurs décors, `DECORS`, les fêtes par défaut, `DEFAULTS`, et celle où tombe un moment, une fête sobre d'abord, puis la première de la liste, sous la forme d'une `Festivity` |
| `src/Infrastructure/Twig/SeasonalDecorExtension.php` | `seasonal_decor()`, la fête d'un jour, null tant que le décor de saison est éteint |
| `src/Infrastructure/Twig/TextExtension.php`, `src/Application/Quantities.php`, `src/Application/TermHighlighter.php` | Les filtres de nombres et de textes, et `highlight_terms` |
| `src/Infrastructure/Twig/ImageExtension.php` | `image_origin()`, `image_sources()`, `image_filters()`, `ux_image_props()`, `picture_props()`, `image_json_ld()` et `image_check()`, qui journalise les problèmes d'`ImageTextCheck` en avertissements quand `phil_ux_kit.image.check` est actif |
| `src/Test/BrowserTestCase.php` | `Phil\UxKitBundle\Test\BrowserTestCase` : un Chrome sans interface sur la page des recettes d'un kit, ses modes tels quels et sous la politique stricte, qui fait échouer un test sur tout ce que le navigateur a refusé, et les aides d'un test en navigateur |
| `src/Test/Screenshots.php` | `Phil\UxKitBundle\Test\Screenshots` : la capture d'une partie d'une page comparée à sa référence, toutes deux à une échelle de sa largeur CSS, dans une tolérance, sur GD |
| `src/Test/RecipesPage.php` | `Phil\UxKitBundle\Test\RecipesPage` : la racine web de chaque recette d'un kit, dans chaque mode tel quel et sous une politique de sécurité du contenu stricte, avec sa feuille de style, celle de sa page, ses contrôleurs et les modules à côté, Stimulus et les fichiers de son dossier `media` |
| `assets/listbox_core.js` | Le noyau d'une liste à choix simple, en attendant sa recette : les touches, les déplacements qui font le tour |
| `assets/toolbar_core.js` | Le noyau d'une barre d'outils, en attendant sa recette : les flèches de son orientation, arrêtées aux bouts |
| `<recette>/component.json` | Le manifeste du composant : ses props, ses variantes, son contrôleur, ses messages, son accessibilité, ses états, ses cas limites, ses tests et ses défauts connus, vérifié contre la recette |
| `logo/manifest.json`, `logo/README.md` | La recette `Logo` |
| `logo/templates/components/Logo.html.twig` | Le composant `Logo` |
| `animated-headline/manifest.json`, `animated-headline/README.md` | La recette `AnimatedHeadline` |
| `animated-headline/templates/components/AnimatedHeadline.html.twig` | Le composant `AnimatedHeadline` |
| `animated-headline/assets/controllers/animated_headline_controller.js` | Le contrôleur Stimulus `animated-headline` |
| `animated-headline/assets/controllers/animated_headline_core.js` | Son noyau : `next()`, `timing()` et `BUDGET` |
| `illustration/manifest.json`, `illustration/README.md` | La recette `Illustration` |
| `illustration/templates/components/Illustration.html.twig` | Le composant `Illustration` |
| `image/manifest.json`, `image/README.md` | La recette `Image` |
| `image/templates/components/` | Les composants `Image` et `Picture`, et `Image:Figure`, la figure de leur description, de leur légende, de leur crédit, de leur licence et de leur création |
| `image/assets/controllers/image_preview_controller.js` | Le contrôleur Stimulus `image-preview`, qui peint l'aperçu flou d'une image par le CSSOM jusqu'à ce qu'elle soit chargée |
| `image/assets/controllers/image_preview_core.js` | Son noyau : les aperçus peints, `isPreview()`, et leur flou, `blurred()` |
| `gallery/manifest.json`, `gallery/README.md` | La recette `Gallery` |
| `gallery/templates/components/Gallery.html.twig` | Le composant `Gallery` |
| `lightbox/manifest.json`, `lightbox/README.md` | La recette `Lightbox` |
| `lightbox/templates/components/Lightbox.html.twig` | Le composant `Lightbox` |
| `lightbox/assets/controllers/lightbox_controller.js` | Le contrôleur Stimulus `lightbox`, qui ouvre et ferme le dialogue là où le navigateur n'exécute ni les invocateurs ni `closedby` |
| `lightbox/assets/controllers/lightbox_core.js` | Son noyau : ce que le navigateur exécute lui-même, et où tombe un clic |
| `hotspots/manifest.json`, `hotspots/README.md` | La recette `Hotspots` |
| `hotspots/templates/components/Hotspots.html.twig` | Le composant `Hotspots` |
| `hero/manifest.json`, `hero/README.md` | La recette `Hero` |
| `hero/templates/components/Hero.html.twig` | Le composant `Hero` |
| `video/manifest.json`, `video/README.md` | La recette `Video` |
| `video/templates/components/Video.html.twig` | Le composant `Video` |
| `figure/manifest.json`, `figure/README.md` | La recette `Figure` |
| `figure/templates/components/Figure.html.twig` | Le composant `Figure` |
| `autosave-status/manifest.json`, `autosave-status/README.md` | La recette `AutosaveStatus` |
| `autosave-status/templates/components/AutosaveStatus.html.twig` | Le composant `AutosaveStatus` |
| `reaction-button/manifest.json`, `reaction-button/README.md` | La recette `ReactionButton` |
| `reaction-button/templates/components/ReactionButton.html.twig` | Le composant `ReactionButton` |
| `reaction-picker/manifest.json`, `reaction-picker/README.md` | La recette `ReactionPicker` |
| `reaction-picker/templates/components/ReactionPicker.html.twig` | Le composant `ReactionPicker` |
| `coming-soon/manifest.json`, `coming-soon/README.md` | Le bloc `ComingSoon` |
| `coming-soon/templates/components/ComingSoon.html.twig` | Le composant `ComingSoon` |
| `badge/manifest.json`, `badge/README.md` | La recette `Badge` |
| `badge/templates/components/` | Le composant `Badge` et ses parties |
| `button/manifest.json`, `button/README.md` | La recette `Button` |
| `button/templates/components/` | Le composant `Button` et ses parties |
| `button-group/manifest.json`, `button-group/README.md` | La recette `ButtonGroup` |
| `button-group/templates/components/` | Le composant `ButtonGroup` et ses parties |
| `card/manifest.json`, `card/README.md` | La recette `Card` |
| `card/templates/components/` | Le composant `Card` et ses parties |
| `empty/manifest.json`, `empty/README.md` | La recette `Empty` |
| `empty/templates/components/` | Le composant `Empty` et ses parties |
| `popover/manifest.json`, `popover/README.md` | La recette `Popover` |
| `popover/templates/components/` | Le composant `Popover` et ses parties |
| `popover/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `popover_core.js` |
| `qr-code/manifest.json`, `qr-code/README.md` | La recette `QrCode` |
| `qr-code/templates/components/` | Le composant `QrCode` et ses parties |
| `tabs/manifest.json`, `tabs/README.md` | La recette `Tabs` |
| `tabs/templates/components/` | Le composant `Tabs` et ses parties |
| `tabs/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `tabs_core.js` |
| `accordion/manifest.json`, `accordion/README.md` | La recette `Accordion` |
| `accordion/templates/components/` | Le composant `Accordion` et ses parties |
| `dialog/manifest.json`, `dialog/README.md` | La recette `Dialog` |
| `dialog/templates/components/` | Le composant `Dialog` et ses parties |
| `dialog/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `dialog_core.js` |
| `sheet/manifest.json`, `sheet/README.md` | La recette `Sheet` |
| `sheet/templates/components/` | Le composant `Sheet` et ses parties |
| `switch/manifest.json`, `switch/README.md` | La recette `Switch` |
| `switch/templates/components/` | Le composant `Switch` et ses parties |
| `tooltip/manifest.json`, `tooltip/README.md` | La recette `Tooltip` |
| `tooltip/templates/components/` | Le composant `Tooltip` et ses parties |
| `tooltip/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `tooltip_core.js` |
| `pagination/manifest.json`, `pagination/README.md` | La recette `Pagination` |
| `pagination/templates/components/` | Le composant `Pagination` et ses parties |
| `carousel/manifest.json`, `carousel/README.md` | La recette `Carousel` |
| `carousel/templates/components/` | Le composant `Carousel` et ses parties |
| `carousel/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `carousel_core.js` |
| `spinner/manifest.json`, `spinner/README.md` | La recette `Spinner` |
| `spinner/templates/components/` | Le composant `Spinner` et ses parties |
| `skeleton/manifest.json`, `skeleton/README.md` | La recette `Skeleton` |
| `skeleton/templates/components/` | Le composant `Skeleton` et ses parties |
| `skip-link/manifest.json`, `skip-link/README.md` | La recette `SkipLink` |
| `skip-link/templates/components/` | Le composant `SkipLink` |
| `alert/manifest.json`, `alert/README.md` | La recette `Alert` |
| `alert/templates/components/` | Le composant `Alert` et ses parties |
| `avatar/manifest.json`, `avatar/README.md` | La recette `Avatar` |
| `avatar/templates/components/` | Le composant `Avatar` et ses parties |
| `input/manifest.json`, `input/README.md` | La recette `Input` |
| `input/templates/components/` | Le composant `Input` et ses parties |
| `label/manifest.json`, `label/README.md` | La recette `Label` |
| `label/templates/components/` | Le composant `Label` et ses parties |
| `select/manifest.json`, `select/README.md` | La recette `Select` |
| `select/templates/components/` | Le composant `Select` et ses parties |
| `separator/manifest.json`, `separator/README.md` | La recette `Separator` |
| `separator/templates/components/` | Le composant `Separator` et ses parties |
| `textarea/manifest.json`, `textarea/README.md` | La recette `Textarea` |
| `textarea/templates/components/` | Le composant `Textarea` et ses parties |
| `checkbox/manifest.json`, `checkbox/README.md` | La recette `Checkbox` |
| `checkbox/templates/components/` | Le composant `Checkbox` et ses parties |
| `breadcrumb/manifest.json`, `breadcrumb/README.md` | La recette `Breadcrumb` |
| `breadcrumb/templates/components/` | Le composant `Breadcrumb` et ses parties |
| `dropdown-menu/manifest.json`, `dropdown-menu/README.md` | La recette `DropdownMenu` |
| `dropdown-menu/templates/components/` | Le composant `DropdownMenu` et ses parties |
| `dropdown-menu/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `dropdown_menu_core.js` |
| `table/manifest.json`, `table/README.md` | La recette `Table` |
| `table/templates/components/` | Le composant `Table` et ses parties |
| `composer.json` | `phil/ux-kit-bundle`, pour les tests et pour les bundles qui produisent le rendu des recettes dans les leurs |
| `color-picker/manifest.json`, `color-picker/README.md` | La recette `ColorPicker` |
| `color-picker/templates/components/` | Le composant `ColorPicker` |
| `color-picker/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `color_picker_core.js` |
| `date-picker/manifest.json`, `date-picker/README.md` | La recette `DatePicker` |
| `date-picker/templates/components/` | Le composant `DatePicker` : une date, ou avec `range` le début et la fin d'une plage sur deux mois |
| `date-picker/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `date_picker_core.js` : `iso`, `parse`, `weeks`, `addMonths`, `monthOf`, `shownFrom`, `ordered`, `destination`, `clamp`, `allowed` et `edge` |
| `copy-button/manifest.json`, `copy-button/README.md` | La recette `CopyButton` |
| `copy-button/templates/components/` | Le composant `CopyButton` |
| `copy-button/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `copy_button_core.js` |
| `celebration/manifest.json`, `celebration/README.md` | La recette `Celebration` |
| `celebration/templates/components/` | Le composant `Celebration` |
| `celebration/assets/controllers/celebration_controller.js` | Le contrôleur Stimulus `celebration` : le message, le choix de la personne, la lassitude de la session, le budget de l'appareil, les Turbo Streams, le canvas et le worker, la vague, les images du site, le bouton des sons et la vibration |
| `celebration/assets/controllers/celebration_core.js` | Son noyau : ce que demande un événement, la part qui en joue, ce qui est dit, sa durée et sa vibration |
| `celebration/assets/controllers/celebration_effects.js` | Les pièces de chaque effet, `EFFECTS`, les effets qui déplacent la page au lieu de dessiner, `DOM_EFFECTS`, et les rythmes des lasers, des feux d'artifice, des applaudissements et du roulement de tambour |
| `celebration/assets/controllers/celebration_sounds.js` | Les sons des effets, produits par l'API Web Audio sur l'appareil, et si la personne les a activés, dans le stockage local |
| `celebration/assets/controllers/celebration_worker.js` | Le peintre, `Painter` : le mouvement et le dessin des pièces image par image, dans un worker sur un `OffscreenCanvas` ou sur la page |
| `seasonal-decor/manifest.json`, `seasonal-decor/README.md` | La recette `SeasonalDecor` |
| `seasonal-decor/templates/components/` | Le composant `SeasonalDecor`, et son coquelicot |
| `seasonal-decor/assets/controllers/seasonal_decor_controller.js` | Le contrôleur Stimulus `seasonal-decor` : le canvas, l'image fixe, la fermeture retenue, la chasse aux œufs, le code secret |
| `seasonal-decor/assets/controllers/seasonal_decor_core.js` | Son noyau : la durée, les touches du code secret, les œufs de la chasse |
| `seasonal-decor/assets/controllers/seasonal_decor_shapes.js` | Les décors, `DECORS` : comment bougent leurs pièces, leurs couleurs, et comment chacun est dessiné |
| `podium/manifest.json`, `podium/README.md` | La recette `Podium` |
| `podium/templates/components/` | Le composant `Podium` |
| `podium/assets/controllers/podium_controller.js` | Le contrôleur Stimulus `podium` : les états de la montée, son message, la célébration de la page |
| `podium/assets/controllers/podium_core.js` | Son noyau : l'ordre et les temps des places |
| `scratch-card/manifest.json`, `scratch-card/README.md` | La recette `ScratchCard` |
| `scratch-card/templates/components/` | Le composant `ScratchCard` |
| `scratch-card/assets/controllers/scratch_card_controller.js` | Le contrôleur Stimulus `scratch-card` : la couverture, la part grattée sur sa grille, la révélation, son message et son focus |
| `scratch-card/assets/controllers/scratch_card_core.js` | Son noyau : les cases sous un trait, la part qui révèle le prix |
| `animated-button/manifest.json`, `animated-button/README.md` | La recette `AnimatedButton` |
| `animated-button/templates/components/` | Le composant `AnimatedButton` |
| `stepper/manifest.json`, `stepper/README.md` | La recette `Stepper` |
| `stepper/templates/components/` | Le composant `Stepper` et ses parties |
| `activity-calendar/manifest.json`, `activity-calendar/README.md` | La recette `ActivityCalendar` |
| `activity-calendar/templates/components/` | Le composant `ActivityCalendar` |
| `tree/manifest.json`, `tree/README.md` | La recette `Tree` |
| `tree/templates/components/` | Le composant `Tree` et ses parties |
| `tree/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `tree_core.js` |
| `rating/manifest.json`, `rating/README.md` | La recette `Rating` |
| `rating/templates/components/` | Le composant `Rating` |
| `number-input/manifest.json`, `number-input/README.md` | La recette `NumberInput` |
| `number-input/templates/components/` | Le composant `NumberInput` |
| `number-input/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `number_input_core.js` |
| `file-input/manifest.json`, `file-input/README.md` | La recette `FileInput` |
| `file-input/templates/components/` | Le composant `FileInput` |
| `file-input/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `file_input_core.js` |
| `tag/manifest.json`, `tag/README.md` | La recette `Tag` |
| `tag/templates/components/` | Le composant `Tag` |
| `tag/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `tag_core.js` |
| `relative-time/manifest.json`, `relative-time/README.md` | La recette `RelativeTime` |
| `relative-time/templates/components/` | Le composant `RelativeTime` |
| `relative-time/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `relative_time_core.js` |
| `link/manifest.json`, `link/README.md` | La recette `Link` |
| `link/templates/components/` | Le composant `Link` |
| `highlight/manifest.json`, `highlight/README.md` | La recette `Highlight` |
| `highlight/templates/components/` | Le composant `Highlight` |
| `highlight/assets/controllers/` | Le noyau, `highlight_core.js` |
| `time/manifest.json`, `time/README.md` | La recette `Time` |
| `time/templates/components/` | Le composant `Time` |
| `time/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `time_core.js`, sans Stimulus ni DOM |
| `progress-ring/manifest.json`, `progress-ring/README.md` | La recette `ProgressRing` |
| `progress-ring/templates/components/` | Le composant `ProgressRing` |
| `sparkline/manifest.json`, `sparkline/README.md` | La recette `Sparkline` |
| `sparkline/templates/components/` | Le composant `Sparkline` |
| `before-after/manifest.json`, `before-after/README.md` | La recette `BeforeAfter` |
| `before-after/templates/components/` | Le composant `BeforeAfter` |
| `before-after/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `before_after_core.js` |
| `alert-dialog/manifest.json`, `alert-dialog/README.md` | La recette `AlertDialog` |
| `alert-dialog/templates/components/` | Le composant `AlertDialog` et ses parties |
| `aspect-ratio/manifest.json`, `aspect-ratio/README.md` | La recette `AspectRatio` |
| `aspect-ratio/templates/components/` | Le composant `AspectRatio` |
| `collapsible/manifest.json`, `collapsible/README.md` | La recette `Collapsible` |
| `collapsible/templates/components/` | Le composant `Collapsible` et ses parties |
| `field/manifest.json`, `field/README.md` | La recette `Field` |
| `field/templates/components/` | Le composant `Field` et ses parties |
| `error-summary/manifest.json`, `error-summary/README.md` | La recette `ErrorSummary` |
| `error-summary/templates/components/` | Le composant `ErrorSummary` |
| `error-summary/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `error_summary_core.js` |
| `item/manifest.json`, `item/README.md` | La recette `Item` |
| `item/templates/components/` | Le composant `Item` et ses parties |
| `kbd/manifest.json`, `kbd/README.md` | La recette `Kbd` |
| `kbd/templates/components/` | Le composant `Kbd` et ses parties |
| `progress/manifest.json`, `progress/README.md` | La recette `Progress` |
| `progress/templates/components/` | Le composant `Progress` |
| `radio-group/manifest.json`, `radio-group/README.md` | La recette `RadioGroup` |
| `radio-group/templates/components/` | Le composant `RadioGroup` et ses parties |
| `scroll-area/manifest.json`, `scroll-area/README.md` | La recette `ScrollArea` |
| `scroll-area/templates/components/` | Le composant `ScrollArea` |
| `toggle/manifest.json`, `toggle/README.md` | La recette `Toggle` |
| `toggle/templates/components/` | Le composant `Toggle` |
| `toggle-group/manifest.json`, `toggle-group/README.md` | La recette `ToggleGroup` |
| `toggle-group/templates/components/` | Le composant `ToggleGroup` et ses parties |
| `login-form/manifest.json`, `login-form/README.md` | Le bloc `LoginForm` |
| `login-form/templates/components/` | Le composant `LoginForm` |
| `signup-form/manifest.json`, `signup-form/README.md` | Le bloc `SignupForm` |
| `signup-form/templates/components/` | Le composant `SignupForm` |
| `chart/manifest.json`, `chart/README.md` | La recette `Chart` |
| `chart/templates/components/` | Le composant `Chart` |
| `theme-switcher/manifest.json`, `theme-switcher/README.md` | La recette `ThemeSwitcher` |
| `theme-switcher/templates/components/` | Le composant `ThemeSwitcher` et son `Script` |
| `theme-switcher/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `theme_switcher_core.js` |
| `preview/manifest.json`, `preview/README.md` | La recette `Preview` |
| `preview/templates/components/` | Le composant `Preview` |
| `preview/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `preview_core.js` |
| `playground/manifest.json`, `playground/README.md` | La recette `Playground` |
| `playground/templates/components/` | Le composant `Playground` |
| `playground/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `playground_core.js` |
| `sticky-header/manifest.json`, `sticky-header/README.md` | La recette `StickyHeader` |
| `sticky-header/templates/components/` | Le composant `StickyHeader` |
| `sticky-header/assets/controllers/` | Le contrôleur Stimulus de la recette et son noyau, `sticky_header_core.js` |
| `timeline/manifest.json`, `timeline/README.md` | La recette `Timeline` |
| `timeline/templates/components/` | Le composant `Timeline` et son `Item` |
