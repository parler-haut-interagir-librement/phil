<!-- phil-dev source-sha256=238c98299dc9e21f6be34edd3c645551e6ae348d3b4709c7dc35463bb704d160 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\FieldLayoutBundle\PhilFieldLayoutBundle` | Le bundle : sa configuration `phil_field_layout`, ses services et son thème de formulaire. |
| `Phil\FieldLayoutBundle\Application\Layouts` | Chaque mise en page de chaque source par nom, gardée le temps d'une requête et oubliée par `kernel.reset`. |
| `Phil\FieldLayoutBundle\Application\LayoutContext` | Les valeurs des variables de contexte d'une mise en page pour un formulaire : l'option du formulaire, puis les fournisseurs, puis `null`. |
| `Phil\FieldLayoutBundle\Application\BrowserRules` | Les conditions d'une mise en page comme étapes du contrôleur de logique, le contexte écrit dedans. |
| `Phil\FieldLayoutBundle\Application\Contract\LayoutSourceInterface` | Une source de mises en page, étiquetée `phil_field_layout.layout_source`. |
| `Phil\FieldLayoutBundle\Application\Contract\ContextProviderInterface` | Un fournisseur de variables de contexte, étiqueté `phil_field_layout.context_provider`. |
| `Phil\FieldLayoutBundle\Application\Exception\FieldLayoutBundleExceptionInterface` | Toute exception du bundle. |
| `Phil\FieldLayoutBundle\Application\Exception\UnknownLayout` | Une mise en page qu'aucune source ne donne. |
| `Phil\FieldLayoutBundle\Application\Exception\ConflictingLayout` | Un nom de mise en page que deux sources donnent. |
| `Phil\FieldLayoutBundle\Application\Exception\UnreadableLayout` | Une mise en page que sa source ne peut pas lire, ou que la librairie refuse. |
| `Phil\FieldLayoutBundle\Application\Exception\InvalidContext` | Une valeur de contexte que les conditions ne peuvent pas lire, ou une variable que deux fournisseurs donnent. |
| `Phil\FieldLayoutBundle\Infrastructure\Form\FieldLayoutType` | Le formulaire d'édition disposé par une mise en page et jugé au serveur. |
| `Phil\FieldLayoutBundle\Infrastructure\Layout\FileLayoutSource` | Les mises en page de fichiers YAML et JSON, avec le cache de leurs définitions décodées. |
| `Phil\FieldLayoutBundle\Infrastructure\Layout\ClassLayoutSource` | Les mises en page déclarées par attributs sur des classes. |
| `Phil\FieldLayoutBundle\Infrastructure\Security\SecurityContextProvider` | Les variables de contexte des `permissions`, demandées à Symfony Security. |
| `Phil\FieldLayoutBundle\Infrastructure\Console\LintLayoutsCommand` | `phil:field-layout:lint`, qui vérifie les mises en page. |

`Phil\FieldLayoutBundle\Infrastructure\Form\LayoutState` est interne : ce qu'un formulaire sait de sa mise en page,
dans la configuration du formulaire.

| Ressource | Rôle |
|---|---|
| `templates/form/theme.html.twig` | Le thème de formulaire : les blocs `phil_field_layout_widget` et `phil_field_layout_entry_row`. |
| `assets/src/lock_controller.js` | Le contrôleur de verrouillage, `phil--field-layout-bundle--lock`. |
