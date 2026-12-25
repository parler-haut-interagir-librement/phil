<!-- phil-dev source-sha256=81d4a79ac15e19437617a3aac3a36120d749fb7a3250cc37092258b662fe819a -->
<!-- phil-dev source-sha256=0 -->
# Tests

## Les tests du paquet

`tests/Unit` s'exécute sans noyau, sans base de données et sans réseau : l'image, ses points et leurs positions à chaque
borne, les adresses que refusent une carte et un formulaire de panier, le HTML des deux moteurs de rendu, ce qu'envoie
l'éditeur — bien formé, à corriger, ou venu d'ailleurs que de l'éditeur —, et les mots en anglais et en français.

`tests/js` exécute avec le lanceur de tests de Node, sans DOM, les modules qui placent les cartes et lisent les
positions. `tests/Fixtures/positions.json` contient les positions acceptées et refusées : PHPUnit et Node le lisent tous
les deux, donc le serveur et le contrôleur s'accordent sur chacune.

Depuis la racine du monodépôt, puis depuis le paquet :

```sh
vendor/bin/phpunit packages/shoppable-images/tests
node --test tests/js/*.test.mjs     # from packages/shoppable-images
```

Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

## La suite navigateur

`tests/Browser/ShoppableImageBrowserTest.php` pilote les deux contrôleurs dans Chrome avec Panther, dans une application
installée comme le dit [Installation](installation.md#les-contrôleurs-stimulus) et servie sous une
Content-Security-Policy sans `unsafe-inline`. Elle vérifie les points sur l'image, les cartes à côté d'eux pendant que
la page défile et que la fenêtre rétrécit, le clavier, le formulaire de panier, une page écrite de droite à gauche ;
l'éditeur à la souris, au doigt et au clavier, son ordre de lecture, ses cinquante points, les rangées à retirer ; les
deux sans JavaScript ; et chaque page avec axe-core. Ce que dit un lecteur d'écran n'en fait pas partie.

Elle a besoin du chromedriver du système, et de Stimulus et axe-core, par `npm ci --ignore-scripts` dans
`tests/Browser` ; elle est ignorée sans eux. Depuis la racine du monodépôt, avec les autres suites navigateur :

```sh
composer test:browser
```
