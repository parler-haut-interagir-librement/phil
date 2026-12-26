<!-- phil-dev source-sha256=524ba367588a2604358e813de4f1a5ba40d743fd9dd5d51d64d0c206c6a362de -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Offrir les pages de votre application | Implémentez `Application\Contract\DestinationProvider` |
| Décider autrement qui modifie | Implémentez `Application\Contract\MenuAccess` |
| Ranger les menus ailleurs | Implémentez `Domain\Repository\OutlineRepository` |
| Agir après un enregistrement | Écoutez `MenuSaved` et `MenuReset` |
| Ajouter des icônes, des comptes ou des attributs aux éléments | Implémentez `MenuDecorator` de `phil/menu-bundle` |
| Changer les pages | Remplacez les gabarits de `@PhilMenuBuilderUi`, ou donnez un autre `phil_menu_builder_ui.layout` |

L'autoconfiguration trouve un fournisseur. Pour les deux autres, donnez au port l'alias de votre service après
l'importation :

```yaml
# config/services.yaml
services:
    Phil\MenuBuilderUi\Application\Contract\MenuAccess: '@App\Menu\TeamMenuAccess'
```

Pour remplacer un gabarit, inscrivez un de vos dossiers avant celui du paquet, sous le même espace de noms :

```yaml
# config/packages/twig.yaml
twig:
    paths:
        '%kernel.project_dir%/templates/menu-builder': PhilMenuBuilderUi
        '%kernel.project_dir%/vendor/phil/menu-builder-ui/templates': PhilMenuBuilderUi
```
