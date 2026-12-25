<!-- phil-dev source-sha256=97ac9b39595251ced0613c4ce3ad8d7d9136b041eb6aef85904be7baa4ab7e1f -->
# Installation

```sh
composer require phil/shoppable-images
```

Le paquet exige PHP 8.5 ou une version plus récente.

## Les contrôleurs Stimulus

Deux contrôleurs sont livrés dans `assets/`, avec Stimulus 3 pour seule dépendance : `hotspots`, pour la page qui
montre une image, et `editor`, pour l'administration qui place ses points. Avec AssetMapper et StimulusBundle,
l'application déclare le dossier et les active :

```yaml
# config/packages/asset_mapper.yaml
framework:
    asset_mapper:
        paths:
            assets/: ''
            vendor/phil/shoppable-images/assets: '@phil/shoppable-images'
```

```json
{
    "controllers": {
        "@phil/shoppable-images": {
            "hotspots": {
                "enabled": true,
                "fetch": "eager",
                "autoimport": { "@phil/shoppable-images/styles/shoppable-image.css": true }
            },
            "editor": {
                "enabled": true,
                "fetch": "lazy",
                "autoimport": { "@phil/shoppable-images/styles/shoppable-editor.css": true }
            }
        }
    }
}
```

Le second bloc va dans `assets/controllers.json`. Les contrôleurs se nomment alors `phil--shoppable-images--hotspots`
et `phil--shoppable-images--editor`, les noms qu'écrivent les moteurs de rendu. Une application qui écrit son propre
CSS met à `false` l'`autoimport` d'une feuille de style.

Les moteurs de rendu n'écrivent aucun attribut `style` ni script dans la page, et les contrôleurs n'ont pas besoin
d'`unsafe-inline`. AssetMapper, lui, importe une feuille de style par un module `data:` : avec une
Content-Security-Policy dont le `script-src` porte un nonce, donné à `importmap()`, `'strict-dynamic'` le laisse passer.
