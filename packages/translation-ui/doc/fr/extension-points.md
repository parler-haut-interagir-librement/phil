<!-- phil-dev source-sha256=b9397963993d94aa5fb7f773afa288a0999a477b0d430f9a5b180886a4a643a3 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Traduire les contenus de votre application | Implémentez `Application\Contract\DocumentProvider` |
| Décider qui traduit et qui approuve | Implémentez `TranslationPolicy` de `phil/translation-bundle` |
| Décider autrement quand le site montre ses liens | Implémentez `Application\Contract\PageMode` |
| Republier, ou vider un cache, après un changement | Écoutez `Application\Event\SegmentChanged` |
| Ajouter une vérification des traductions | Donnez un `Checker` de `phil/translation-memory` à `phil/translation-bundle` |
| Changer les pages | Remplacez les gabarits de `@PhilTranslationUi`, ou donnez un autre `phil_translation_ui.layout` |

L'autoconfiguration trouve un fournisseur. `SegmentChanged` est émis une fois le changement enregistré, pour les pages
de ce paquet seulement : l'écran de `phil/translation-bundle` et les deux commandes ne l'émettent pas.

Pour remplacer un gabarit, inscrivez un de vos dossiers avant celui du paquet, sous le même espace de noms :

```yaml
# config/packages/twig.yaml
twig:
    paths:
        '%kernel.project_dir%/templates/translation-ui': PhilTranslationUi
        '%kernel.project_dir%/vendor/phil/translation-ui/templates': PhilTranslationUi
```
