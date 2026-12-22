<!-- phil-dev source-sha256=1c52dcf61bad30f8792387e6b1201a7c7aeaa25f907ad2a5fc9ba75e20486e6a -->
# phil/commerce-quick-order-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/commerce-quick-order-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/commerce-quick-order-bundle)

**Laissez vos acheteurs réguliers commander en quelques secondes : coller ou lire des SKU, GTIN ou ISBN, voir chaque
ligne avant le panier, garder des listes d'achats, racheter une commande passée.**

phil/commerce-quick-order-bundle remplit un panier de `phil/commerce-bundle` à partir de beaucoup de lignes d'un coup :
une liste collée depuis un tableur, des codes lus par un lecteur de codes-barres, une liste d'achat nommée, ou une
commande passée achetée de nouveau. Il est fait pour les librairies et les boutiques qui achètent en gros, et pour la
caisse.

- **Un aperçu d'abord, qui n'écrit rien** : chaque ligne revient avec son statut — résolue, ambiguë, inconnue,
  indisponible, quantité refusée, illisible, options requises —, les unités que le panier contient et celles qu'il
  contiendrait.
- **Rien de ce que l'acheteur envoie n'est cru** : un code est recherché de nouveau à l'application, un choix parmi
  des candidats ambigus doit être l'un d'eux, et le prix est celui que donnent les résolveurs du noyau.
- **Une mauvaise ligne n'entraîne jamais les autres**, chacune signalée par le numéro que l'acheteur voit dans son
  propre texte.
- **« Porter à » ou « ajouter »** : coller deux fois la même liste en « porter à » laisse le panier comme le premier
  collage l'a laissé.
- **Codes recherchés dans le catalogue** : le SKU d'un produit, puis un GTIN ou un ISBN par l'index des GTIN de
  l'application.
- **Listes d'achat nommées**, gardées par client ou par compte que ses acheteurs partagent : faites du panier, d'une
  commande passée ou d'un collage, renommées, dupliquées, copiées de l'une à l'autre avec le sort de chaque ligne, et
  chargées dans le panier après un aperçu des collisions avec ce qu'il contient déjà.
- **Acheter de nouveau une commande passée** passe par le même aperçu, jamais par un bouton qui commande à l'aveugle.

C'est un bundle Symfony sur `phil/commerce-bundle`, `phil/commerce-catalog-bundle`, `phil/barcode` et Doctrine DBAL.

## État

| Partie | État |
|---|---|
| `QuickOrder::preview()` et `apply()` : un collage, ligne par ligne, « porter à » ou « ajouter », le choix d'un code ambigu | Implémenté et testé |
| `QuickOrder::scan()` : une unité d'un code lu | Implémenté et testé |
| `QuickOrder::previewReorder()` et `reorder()` : une commande passée du client, achetée de nouveau | Implémenté et testé |
| `QuickOrder::previewList()` et `load()` : une liste d'achat chargée dans le panier | Implémenté et testé |
| `ShoppingLists` : créer, du panier, d'une commande passée ou d'un aperçu, renommer, changer, dupliquer, copier, retirer | Implémenté et testé |
| `CatalogCodeLookup` : SKU, puis GTIN et ISBN par `GtinIndex`, le `DbalGtinIndex` du catalogue par défaut | Implémenté et testé |
| Collages et lectures tenus par défaut au débit de chaque acheteur, un collage pesant ses lignes, par les limiteurs de `phil/rate-limit-bundle` | Implémenté et testé |
| Magasins en mémoire et par Doctrine DBAL, versionnés, leur table ajoutée au schéma de l'ORM | Implémenté et testé |
| Le bundle : configuration et services | Implémenté et testé |
| Une cible de fuzz sur les collages, et un banc | Implémenté et testé |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, enregistrement du bundle, la table, l'index des GTIN et les limites de débit. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Commande rapide](doc/fr/quick-order.md) | Coller, lire un code, l'aperçu et ses statuts, appliquer, acheter de nouveau une commande passée. |
| [Listes d'achat](doc/fr/shopping-lists.md) | Propriétaires, limites, faire, changer, copier et charger une liste. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, et tester du code qui commande rapidement. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/commerce-quick-order-bundle
```

```php
use Phil\CommerceQuickOrderBundle\Application\QuickOrder;
use Phil\CommerceQuickOrderBundle\Domain\PasteMode;

$preview = $quickOrder->preview($cart, $pasted, PasteMode::SetTo);
// Show $preview->lines; let the buyer choose among the candidates of each ambiguous line.

$applied = $quickOrder->apply($cart, $pasted, PasteMode::SetTo, $now, $choices);
// Show $applied; then commit the cart.
```

## Prérequis

PHP 8.5 ou plus récent avec `ext-mbstring` et `ext-sodium`, Symfony 8.2.2, `phil/commerce-bundle`,
`phil/commerce-catalog-bundle`, `phil/barcode`, Doctrine DBAL et ORM.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
