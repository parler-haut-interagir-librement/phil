<!-- phil-dev source-sha256=8d28ad929a88c75389c26dcb674e2658bf04f488b5694a452051b9622d3cd646 -->
# Page des thèmes

Une page où une personne choisit une ou deux couleurs et voit le thème dans les deux modes, avec ce qui échoue et les
fichiers à emporter. Elle n'écrit rien : un choix est dans l'adresse, qui peut être partagée, et l'application garde le
fichier qu'elle veut.

Le paquet est une bibliothèque, pas un bundle : l'application importe ses fichiers. La page a aussi besoin de
`symfony/twig-bridge` et de `symfony/translation`.

## Services et routes

```yaml
# config/services.yaml
imports:
    - { resource: '../vendor/phil/theme-builder/config/services.php' }

parameters:
    # Only what differs. These are the defaults.
    phil_theme_builder.sheets:
        - '%kernel.project_dir%/vendor/phil/ux-css/css/tokens/palette.css'
        - '%kernel.project_dir%/vendor/phil/ux-css/css/tokens/colors.css'
        - '%kernel.project_dir%/vendor/phil/ux-css/css/tokens/dimensions.css'
    phil_theme_builder.attribute: ROLE_ADMIN
    phil_theme_builder.layout: '@PhilThemeBuilder/layout.html.twig'
```

| Paramètre | Rôle |
|---|---|
| `sheets` | Les feuilles de jetons, dans l'ordre de la cascade. Ajoutez celle du site en dernier, pour qu'un thème soit vérifié sur ce que le site sert |
| `attribute` | Le rôle, ou l'attribut d'un voteur, demandé à chaque adresse. `null` ne demande rien : seulement pour une page protégée autrement |
| `layout` | Le gabarit que la page étend, avec les blocs `title` et `content`. Celui par défaut ne charge ni feuille de style ni script : nommez celui de l'application pour voir l'aperçu habillé |

`ThemeBuilder`, `DtcgFormat` et `ShadcnFormat` sont alors des services que l'application peut injecter.

```yaml
# config/routes/phil_theme_builder.yaml
phil_theme_builder:
    resource: '../../vendor/phil/theme-builder/config/routes.php'
    prefix: /admin/theme
```

Mettez le préfixe derrière le pare-feu. Sans la sécurité de Symfony, la page refuse tout le monde, sauf si l'attribut est
`null`.

## Gabarits et traductions

```yaml
# config/packages/twig.yaml
twig:
    paths:
        '%kernel.project_dir%/vendor/phil/theme-builder/templates': PhilThemeBuilder

# config/packages/translation.yaml
framework:
    translator:
        paths: ['%kernel.project_dir%/vendor/phil/theme-builder/translations']
```

L'aperçu montre des boutons, des pastilles, un avis et un champ comme phil-ux les habille. Pour montrer plutôt les recettes du
site, nommez d'abord un dossier de l'application, avec son propre `_preview.html.twig` :

```yaml
twig:
    paths:
        '%kernel.project_dir%/templates/theme': PhilThemeBuilder
        '%kernel.project_dir%/vendor/phil/theme-builder/templates': PhilThemeBuilder
```

## Scripts et styles

Avec AssetMapper et StimulusBundle :

```yaml
# config/packages/asset_mapper.yaml
framework:
    asset_mapper:
        paths:
            assets/: ~
            vendor/phil/theme-builder/assets/src: '@phil/theme-builder'
            vendor/phil/theme-builder/assets/styles: '@phil/theme-builder-styles'
```

```json
{
    "controllers": {
        "@phil/theme-builder": {
            "color-input": { "enabled": true, "fetch": "lazy" },
            "preview": { "enabled": true, "fetch": "lazy" }
        }
    }
}
```

Le second bloc va dans `assets/controllers.json`. La mise en page de l'application charge son importmap, phil-ux et la feuille
de style de la page :

```twig
<link rel="stylesheet" href="{{ asset('@phil/theme-builder-styles/theme-builder.css') }}">
```

Sans JavaScript, la page fonctionne avec le sélecteur de couleur du navigateur et son bouton. Avec lui, une couleur est un
texte et trois curseurs natifs — clarté, chroma, teinte —, chacun lu en mots par un lecteur d'écran, avec un avertissement
sur une couleur que les écrans ne peuvent pas montrer, et l'aperçu suit.

L'aperçu est peint par une feuille de style à sa propre adresse, dans la classe `phil-theme-preview` ; la page n'a besoin
d'aucun style ni script en ligne dans la politique de sécurité du contenu, mais de `style-src 'self'` et de
`connect-src 'self'`.
