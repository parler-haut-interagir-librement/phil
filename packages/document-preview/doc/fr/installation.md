<!-- phil-dev source-sha256=ae1af96501e113520f969fdcbaffbe5791839170e87b8603973ced284d2900f7 -->
# Installation

```sh
composer require phil/document-preview
```

Le paquet demande PHP 8.5 ou une version plus récente. Le rendu, les aperçus et leurs magasins n'ont besoin de rien
d'autre.

## Le générateur Gotenberg

`GotenbergPreviewGenerator` convertit et dessine par un service Gotenberg 9, avec le client de `phil/paged-media` :

```sh
composer require phil/paged-media symfony/http-client
```

Il demande aussi `ext-zip`, pour déballer les images des pages que Gotenberg envoie dans un ZIP. En développement,
`phil-dev services` démarre Gotenberg ; ailleurs, `docker run --rm -p 3000:3000 gotenberg/gotenberg:9`.

## La visionneuse scriptée

Le contrôleur Stimulus est livré dans `assets/` et s'inscrit par Symfony UX comme les autres. Avec AssetMapper :

```sh
php bin/console importmap:require pdfjs-dist
```

Servez `pdfjs-dist/build/pdf.worker.min.mjs`, de la même version, et donnez son adresse à `DocumentPreviewRenderer`.
