<!-- phil-dev source-sha256=9989247b8a0a4363f5770cd66f1e70ad663f840985daafe338c6930da8311f75 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Montrer une sorte de contenu | Implémentez `PreviewTarget` ; l'étiquette `phil_live_preview.target` s'ajoute d'elle-même |
| Vérifier autre chose dans la page | Implémentez `PreviewCheck`, d'étiquette `phil_live_preview.check` ; 200 résultats sont énumérés au plus |
| Décider qui peut voir un aperçu | Créez un alias de `PreviewAccess` vers votre propre service |
| Changer les règles d'accessibilité | Définissez le service `phil_live_preview.accessibility_checker` |
| Changer le panneau | Copiez `panel.html.twig` dans `templates/bundles/PhilLivePreviewBundle/`, et gardez ses attributs `data-` |

Les interfaces sont dans `Phil\LivePreviewBundle\Application\Contract`.

## Une politique pour l'accessibilité

```yaml
# config/services.yaml
services:
    phil_live_preview.accessibility_checker:
        class: Phil\AccessibilityCheck\AccessibilityChecker
        arguments:
            - !service { class: Phil\AccessibilityCheck\Policy, arguments: { $background: '#fdf6e3' } }
```
