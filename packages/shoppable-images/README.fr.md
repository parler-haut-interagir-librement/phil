<!-- phil-dev source-sha256=577373497caa151be8b14bd8c870569afdbe2e379b7d25d71fab4b75240b12a5 -->
# phil/shoppable-images

**Images dont chaque objet mène à la page de son produit.**

phil/shoppable-images est une bibliothèque PHP.

La photo d'un salon, d'un costume ou d'une étagère porte des points chauds, placés chacun en pourcentage de l'image
pour la suivre quand elle change de taille. Chaque point est un bouton nommé par son produit qui ouvre la carte du
produit — son nom, un lien vers sa page, son prix quand le canal le montre, un bouton qui l'ajoute au panier — dans
une fenêtre surgissante native, atteinte au clavier et par les lecteurs d'écran sans JavaScript ; un contrôleur
Stimulus place la carte à côté de son point. Sous l'image, la liste de ses produits sert de repli là où ces fenêtres
ne sont pas prises en charge.

Un point nomme un SKU ; l'application donne la carte de chaque produit à partir de son catalogue, et un produit sans
carte — inconnu, ou caché par le canal — est retiré de l'image. Un éditeur pour l'administration place les points, au
pointeur, au clavier ou en saisissant leur position.

## État

| Partie | État |
|---|---|
| Les points en centièmes de pour cent, et l'image où ils se trouvent | Implémenté et testé |
| Les cartes des produits, données par l'application | Implémenté et testé |
| Le HTML : boutons, fenêtres surgissantes natives, liste des produits | Implémenté et testé |
| Un contrôleur Stimulus qui place les points et la carte à côté de son point | Implémenté ; testé dans Chrome, dans une application avec AssetMapper |
| Un bouton d'ajout au panier sur la carte | Implémenté et testé |
| L'éditeur des points, pour l'administration | Implémenté et testé ; son contrôleur testé dans Chrome |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation et les contrôleurs Stimulus. |
| [Utilisation](doc/fr/usage.md) | Décrire une image, donner les cartes de ses produits, son HTML et son CSS, l'ajout au panier et l'éditeur. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests PHP et Node, et la suite navigateur. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/shoppable-images
```

```php
use Phil\ShoppableImages\{Hotspot, InMemoryProductCards, Position, ProductCard, ShoppableImage, ShoppableImageRenderer};

$image = new ShoppableImage('/images/salon.jpg', 'A living room with a lamp and a sofa', 1200, 800, [
    new Hotspot(Position::percent(12.5, 40), 'LAMP-01'),
    new Hotspot(Position::percent(50, 75), 'SOFA-02'),
]);

$renderer = new ShoppableImageRenderer(new InMemoryProductCards(
    new ProductCard('LAMP-01', 'Brass lamp', '/products/lamp-01', '$49.00'),
    new ProductCard('SOFA-02', 'Velvet sofa', '/products/sofa-02'),
));

echo $renderer->render($image, 'salon');
```

## Prérequis

PHP 8.5 ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
