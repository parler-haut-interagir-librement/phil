<!-- phil-dev source-sha256=71df06e2b13bbce77551c6a99f27a7da824b17f62629235b22a046af1ed4fddd -->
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

Prenez Gotenberg 9.13.0 ou plus récent : avant, un document piégé pouvait faire appeler au serveur des adresses de son
choix. L'étiquette `gotenberg/gotenberg:9` suit la dernière 9, mais une image déjà téléchargée reste comme elle était :
lancez `docker pull gotenberg/gotenberg:9`.

## La visionneuse scriptée

Le contrôleur Stimulus est livré dans `assets/` et s'inscrit par Symfony UX comme les autres. Avec AssetMapper :

```sh
php bin/console importmap:require 'pdfjs-dist@^6.2.108'
```

PDF.js a une faille avant la 6.2.108 (CVE-2026-16633). Servez `pdfjs-dist/build/pdf.worker.min.mjs`, exactement de la
même version — PDF.js en refuse une autre —, et donnez son adresse à `DocumentPreviewRenderer`. PDF.js 6 demande des
navigateurs plus récents que la 5 : là où il ne tourne pas, les images des pages et le lien restent.
