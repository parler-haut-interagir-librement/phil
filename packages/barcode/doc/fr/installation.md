<!-- phil-dev source-sha256=410c8548bc69a1cc43545fa52ea5d1c0d8d59e80762668a8dd06f508f2687759 -->
# Installation

```sh
composer require phil/barcode
```

Le paquet exige PHP 8.5 ou une version plus récente, et phil/url, qui lit les adresses Web des liens numériques GS1
selon le standard URL du WHATWG. Il n'a aucune autre dépendance et n'appelle aucun service.

`Render\PngRenderer` dessine avec l'extension GD de PHP, que le paquet suggère sans l'exiger :
`PngRenderer::isAvailable()` dit si elle est chargée, et `render()` refuse avec `InvalidOption` quand elle ne l'est
pas. Le SVG n'exige rien.

Chaque classe est immuable ou sans état : un moteur de rendu, un lecteur de saisie ou un lecteur de codes de magasin se
construit une fois et est partagé par toutes les requêtes d'un *worker* à longue durée de vie. La table des
identifiants d'application GS1 est construite une fois par processus.
