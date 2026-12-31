<!-- phil-dev source-sha256=128b34d3c78850e2433a4283da6329d7e6f88349df40be2e56edfea8107c286b -->
# Installation

## La feuille de style

Chaque recette tire son apparence de phil-ux. Installez-la une fois, comme l'explique son [guide d'installation](https://github.com/parler-haut-interagir-librement/ux-css/blob/main/doc/installation.md)
— `composer require phil/ux-css` avec AssetMapper, `npm install @phil/ux-css`, ou une copie de
`dist/phil-ux.css` — et liez-la depuis le gabarit de base.

## Navigateurs

Les recettes visent [Baseline](https://web.dev/baseline) « newly available », comme phil-ux : ce que Chrome, Edge,
Firefox et Safari courants ont tous. Son [guide d'installation](https://github.com/parler-haut-interagir-librement/ux-css/blob/main/doc/installation.md)
liste ce que seuls certains ont, et ce que la page fait sans. Les fonctions les plus récentes dont les recettes dépendent
gardent un repli à elles : les contrôleurs de `Dialog`, `Sheet`, `AlertDialog` et `Lightbox` exécutent `command` et
`commandfor`, de décembre 2025, et le clic sur l'arrière-plan de `closedby`, de décembre 2026, là où le navigateur ne le
fait pas. Sans script, une recette montre encore son contenu et envoie son champ.

## Avec `ux:install`

Le Toolkit télécharge un kit depuis un dépôt GitHub public, en archive zip, sans authentification. Il lui faut pour cela
`symfony/http-client`, qu'il n'installe pas lui-même :

```sh
composer require symfony/http-client
composer require --dev symfony/ux-toolkit
php bin/console ux:install coming-soon --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install logo --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle:v0.1.0
```

La commande prend une recette à la fois, et `--kit` l'adresse complète du kit. Pour plusieurs, répétez-la :

```sh
for recipe in badge button card; do
    php bin/console ux:install $recipe --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
done
```

Une recette apporte les recettes dont elle dépend : `coming-soon` installe aussi `Logo`, `AnimatedHeadline` et
`Illustration`. Les composants vont dans `templates/components/` et les contrôleurs dans `assets/controllers/`, ou dans
les dossiers et le sous-dossier que fixe la configuration `ux_toolkit` : avec un sous-dossier `ui`, les copies deviennent
`<twig:ui:Logo>` et `ui--animated-headline`, réécrits par le Toolkit dans chaque fichier copié. La commande affiche les
paquets dont les recettes ont besoin ; elle n'en installe aucun.

`ux:install` lit un kit sur GitHub ou parmi les kits du Toolkit, jamais depuis un chemin local :
`--kit=../ux-kit-bundle` est refusé comme nom de kit invalide.

## Le PHP des recettes d'images

`Image`, `Picture`, `Logo`, `Gallery` et `Lightbox` appellent trois fonctions Twig de `phil/ux-kit-bundle`, qui est
aussi un bundle Symfony, et `preload()` de Symfony WebLink ; le StimulusBundle enregistre le contrôleur `image-preview`
d'un aperçu flou :

```sh
composer require phil/ux-kit-bundle symfony/web-link symfony/stimulus-bundle
```

Symfony Flex enregistre `Phil\UxKitBundle\PhilUxKitBundle` ; sans Flex, ajoutez-le à `config/bundles.php`. Sa
configuration liste les hôtes dont une page peut montrer les images, ceux qui sont sous chacun compris ; tout autre hôte
est refusé :

```yaml
# config/packages/phil_ux_kit.yaml
phil_ux_kit:
    image:
        hosts: ['images.example.com']
        allow_localhost: false   # true in development only
        check: null              # the debug of the kernel when null
```

`check` journalise un avertissement, sur le canal `phil_ux_kit`, pour une image dont le texte de remplacement est le nom
de son fichier ou dit seulement que c'est une image, et pour une image sans largeur ou sans hauteur ; il suit le
débogage du noyau à moins d'être posé.
`image_sources()` lit les ressources d'AssetMapper, `symfony/asset-mapper`, quand il est installé ;
`image_filters()` les jeux de filtres de LiipImagine, `liip/imagine-bundle` ; `ux_image_props()` le moteur de Symfony UX
Image, `symfony/ux-image` avec son bundle inscrit ; `image_json_ld()`, qu'appelle la prop
`structured` des recettes d'images, écrit par `phil/structured-data`. Chacun reste facultatif, et la fonction le dit
quand son paquet manque.

## Les recettes qu'appelle un bundle

Un bundle qui dessine avec le kit exige `phil/ux-kit-bundle` et déclare dans son `composer.json` les recettes
qu'appellent ses gabarits ; celles dont une recette dépend viennent avec elle :

```json
{
    "extra": {
        "phil-ux-kit": {
            "recipes": ["alert", "button"]
        }
    }
}
```

Ses gabarits nomment chaque composant par `phil_ux_kit()`, puisque l'application peut installer les recettes dans un
sous-dossier et que le Toolkit ne réécrit les noms que dans les fichiers qu'il copie :

```twig
{% component (phil_ux_kit('Button')) with {type: 'submit'} %}{% block content %}Vote{% endblock %}{% endcomponent %}
```

Rien ne copie les recettes tout seul dans l'application. À la construction du conteneur, donc aussi au premier démarrage
après un déploiement, un avertissement sur le canal `phil_ux_kit` donne les recettes déclarées qui manquent, ou qui sont
incomplètes, les paquets qui les appellent et les commandes à copier :

```text
- button, called by acme/polls-bundle: php bin/console ux:install button --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

```yaml
# config/packages/phil_ux_kit.yaml
phil_ux_kit:
    components:
        subdirectory: null   # that of the UX Toolkit when null; "ui" for <twig:ui:Button>, "" for none
    recipes:
        check: true          # false when classes stand in for the templates of the recipes
```

Le sous-dossier vient de `ux_toolkit.components.subdirectory`. Là où l'UX Toolkit n'est pas installé, comme en
production quand il est une dépendance de développement, répétez-le dans `phil_ux_kit.components.subdirectory`.

## La page d'un bundle

`@PhilUxKit/layout.html.twig` est la page qu'étendent les gabarits d'un bundle : la feuille `phil-ux/phil-ux.css` par
`asset()`, le lien vers le contenu, puis `main`. Elle n'écrit aucun style, donc une politique de sécurité du contenu
stricte tient. Un bundle qui l'étend déclare la recette `skip-link`.

```twig
{% extends '@PhilUxKit/layout.html.twig' %}

{% block title %}Votes{% endblock %}

{% block content %}<h1>Votes</h1>{% endblock %}
```

Ses autres blocs sont `body`, tout le contenu de `body`, `head`, vide, `stylesheets` et `javascripts`, vide. La langue
est celle de la requête. L'application remplace la page pour tous les bundles dans
`templates/bundles/PhilUxKitBundle/layout.html.twig`.

## Tant que le dépôt n'est pas publié

Copiez les fichiers des recettes dont la page a besoin, depuis ce dossier, en gardant leurs noms :

| Recette | Copier | Vers |
|---|---|---|
| Logo | `logo/templates/components/Logo.html.twig` | `templates/components/Logo.html.twig` |
| AnimatedHeadline | `animated-headline/templates/components/AnimatedHeadline.html.twig` | `templates/components/AnimatedHeadline.html.twig` |
| AnimatedHeadline | `animated-headline/assets/controllers/` | `assets/controllers/` |
| Illustration | `illustration/templates/components/Illustration.html.twig` | `templates/components/Illustration.html.twig` |
| Image | `image/templates/components/` | `templates/components/` |
| Image | `image/assets/controllers/` | `assets/controllers/` |
| Gallery | `gallery/templates/components/` | `templates/components/` |
| Lightbox | `lightbox/templates/components/` | `templates/components/` |
| Lightbox | `lightbox/assets/controllers/` | `assets/controllers/` |
| AutosaveStatus | `autosave-status/templates/components/AutosaveStatus.html.twig` | `templates/components/AutosaveStatus.html.twig` |
| ReactionButton | `reaction-button/templates/components/ReactionButton.html.twig` | `templates/components/ReactionButton.html.twig` |
| ReactionPicker | `reaction-picker/templates/components/ReactionPicker.html.twig` | `templates/components/ReactionPicker.html.twig` |
| ComingSoon | `coming-soon/templates/components/ComingSoon.html.twig` | `templates/components/ComingSoon.html.twig` |
| Badge | `badge/templates/components/` | `templates/components/` |
| Button | `button/templates/components/` | `templates/components/` |
| ButtonGroup | `button-group/templates/components/` | `templates/components/` |
| Card | `card/templates/components/` | `templates/components/` |
| Empty | `empty/templates/components/` | `templates/components/` |
| Popover | `popover/templates/components/` | `templates/components/` |
| Popover | `popover/assets/controllers/` | `assets/controllers/` |
| QrCode | `qr-code/templates/components/` | `templates/components/` |
| Tabs | `tabs/templates/components/` | `templates/components/` |
| Tabs | `tabs/assets/controllers/` | `assets/controllers/` |
| Accordion | `accordion/templates/components/` | `templates/components/` |
| Dialog | `dialog/templates/components/` | `templates/components/` |
| Dialog | `dialog/assets/controllers/` | `assets/controllers/` |
| Sheet | `sheet/templates/components/` | `templates/components/` |
| Switch | `switch/templates/components/` | `templates/components/` |
| Tooltip | `tooltip/templates/components/` | `templates/components/` |
| Tooltip | `tooltip/assets/controllers/` | `assets/controllers/` |
| ColorPicker | `color-picker/templates/components/` | `templates/components/` |
| ColorPicker | `color-picker/assets/controllers/` | `assets/controllers/` |
| DatePicker | `date-picker/templates/components/` | `templates/components/` |
| DatePicker | `date-picker/assets/controllers/` | `assets/controllers/` |
| CopyButton | `copy-button/templates/components/` | `templates/components/` |
| CopyButton | `copy-button/assets/controllers/` | `assets/controllers/` |
| Celebration | `celebration/templates/components/` | `templates/components/` |
| Celebration | `celebration/assets/controllers/` | `assets/controllers/` |
| SeasonalDecor | `seasonal-decor/templates/components/` | `templates/components/` |
| SeasonalDecor | `seasonal-decor/assets/controllers/` | `assets/controllers/` |
| Podium | `podium/templates/components/` | `templates/components/` |
| Podium | `podium/assets/controllers/` | `assets/controllers/` |
| ScratchCard | `scratch-card/templates/components/` | `templates/components/` |
| ScratchCard | `scratch-card/assets/controllers/` | `assets/controllers/` |
| AnimatedButton | `animated-button/templates/components/` | `templates/components/` |
| Stepper | `stepper/templates/components/` | `templates/components/` |
| ActivityCalendar | `activity-calendar/templates/components/` | `templates/components/` |
| Tree | `tree/templates/components/` | `templates/components/` |
| Tree | `tree/assets/controllers/` | `assets/controllers/` |
| Rating | `rating/templates/components/` | `templates/components/` |
| NumberInput | `number-input/templates/components/` | `templates/components/` |
| NumberInput | `number-input/assets/controllers/` | `assets/controllers/` |
| FileInput | `file-input/templates/components/` | `templates/components/` |
| FileInput | `file-input/assets/controllers/` | `assets/controllers/` |
| Tag | `tag/templates/components/` | `templates/components/` |
| Tag | `tag/assets/controllers/` | `assets/controllers/` |
| RelativeTime | `relative-time/templates/components/` | `templates/components/` |
| RelativeTime | `relative-time/assets/controllers/` | `assets/controllers/` |
| Link | `link/templates/components/` | `templates/components/` |
| Highlight | `highlight/templates/components/` | `templates/components/` |
| Highlight | `highlight/assets/controllers/` | `assets/controllers/` |
| Time | `time/templates/components/` | `templates/components/` |
| Time | `time/assets/controllers/` | `assets/controllers/` |
| ProgressRing | `progress-ring/templates/components/` | `templates/components/` |
| Sparkline | `sparkline/templates/components/` | `templates/components/` |
| BeforeAfter | `before-after/templates/components/` | `templates/components/` |
| BeforeAfter | `before-after/assets/controllers/` | `assets/controllers/` |
| ThemeSwitcher | `theme-switcher/templates/components/` | `templates/components/` |
| ThemeSwitcher | `theme-switcher/assets/controllers/` | `assets/controllers/` |
| Preview | `preview/templates/components/` | `templates/components/` |
| Preview | `preview/assets/controllers/` | `assets/controllers/` |
| Playground | `playground/templates/components/` | `templates/components/` |
| Playground | `playground/assets/controllers/` | `assets/controllers/` |
| StickyHeader | `sticky-header/templates/components/` | `templates/components/` |
| StickyHeader | `sticky-header/assets/controllers/` | `assets/controllers/` |
| Timeline | `timeline/templates/components/` | `templates/components/` |
| Pagination | `pagination/templates/components/` | `templates/components/` |
| Carousel | `carousel/templates/components/` | `templates/components/` |
| Carousel | `carousel/assets/controllers/` | `assets/controllers/` |
| Spinner | `spinner/templates/components/` | `templates/components/` |
| Skeleton | `skeleton/templates/components/` | `templates/components/` |
| Alert | `alert/templates/components/` | `templates/components/` |
| Avatar | `avatar/templates/components/` | `templates/components/` |
| Input | `input/templates/components/` | `templates/components/` |
| Label | `label/templates/components/` | `templates/components/` |
| Select | `select/templates/components/` | `templates/components/` |
| Separator | `separator/templates/components/` | `templates/components/` |
| Textarea | `textarea/templates/components/` | `templates/components/` |
| Checkbox | `checkbox/templates/components/` | `templates/components/` |
| Breadcrumb | `breadcrumb/templates/components/` | `templates/components/` |
| DropdownMenu | `dropdown-menu/templates/components/` | `templates/components/` |
| DropdownMenu | `dropdown-menu/assets/controllers/` | `assets/controllers/` |
| Table | `table/templates/components/` | `templates/components/` |
| AlertDialog | `alert-dialog/templates/components/` | `templates/components/` |
| AspectRatio | `aspect-ratio/templates/components/` | `templates/components/` |
| Collapsible | `collapsible/templates/components/` | `templates/components/` |
| Field | `field/templates/components/` | `templates/components/` |
| Item | `item/templates/components/` | `templates/components/` |
| Kbd | `kbd/templates/components/` | `templates/components/` |
| Progress | `progress/templates/components/` | `templates/components/` |
| RadioGroup | `radio-group/templates/components/` | `templates/components/` |
| ScrollArea | `scroll-area/templates/components/` | `templates/components/` |
| Toggle | `toggle/templates/components/` | `templates/components/` |
| ToggleGroup | `toggle-group/templates/components/` | `templates/components/` |
| LoginForm | `login-form/templates/components/` | `templates/components/` |
| SignupForm | `signup-form/templates/components/` | `templates/components/` |
| Chart | `chart/templates/components/` | `templates/components/` |

Puis :

```sh
composer require symfony/ux-twig-component symfony/stimulus-bundle
```

Le StimulusBundle enregistre chaque contrôleur de `assets/controllers/` sous son nom de fichier : le contrôleur copié
est `animated-headline`, comme le gabarit le nomme. `AlertDialog` tourne sur le contrôleur de `Dialog`, copié avec
lui.
