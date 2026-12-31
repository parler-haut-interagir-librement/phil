<!-- phil-dev source-sha256=30b711b63ac005710d7ce3f8f73c207f20705a4e6c5aec246ebaf873a0368a0a -->
# phil/commerce-promotions-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/commerce-promotions-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/commerce-promotions-bundle)

**Les promotions d'une boutique construite sur phil/commerce-bundle et son catalogue : un pourcentage de rabais, un
montant de rabais, N pour X, des prix de lots et la livraison gratuite.**

phil/commerce-promotions-bundle est le module de promotions de `phil/commerce-bundle`, sur les produits de
`phil/commerce-catalog-bundle`. Une promotion donne un pourcentage de rabais sur chaque ligne admissible, plafonné ou
non, un montant de rabais réparti sur elles, N unités pour le prix de X, un prix pour chaque lot complet de groupes de
produits, un prix unitaire fixe, des unités d'une liste pour celles achetées d'une autre — ses lignes offertes
plafonnées par le stock —, ou les frais de livraison annulés. Elle s'applique par canal, groupe de clients, période,
produits et produits qu'elle exclut, produits en solde ou non, code, utilisations au total et par client, et produits
que le client possède déjà. Les promotions s'appliquent dans l'ordre que fixent leurs listes `after`, et ne se combinent
jamais avec celles avec lesquelles elles sont incompatibles. Les libellés sont traduits ; avec DoctrineBundle, tout cela
est stocké.

Il sert à une boutique qui vend à partir d'un catalogue et tient des soldes, des lots et des coupons. Les codes utilisés
sans le catalogue — dons, billets, adhésions — relèvent d'un autre paquet.

C'est un bundle Symfony qui refuse de se charger sans le noyau et le catalogue. L'installer, c'est l'activer.

Il se branche aux ports du noyau, et à rien d'autre : les promotions s'exécutent comme un `OrderProcessor` avant les
taxes du noyau, et la livraison gratuite comme un second, après le processeur qui calcule les frais de livraison.

## État

| Partie | État |
|---|---|
| Pourcentage de rabais, plafonné ou non, montant de rabais, N pour X, prix unitaire fixe | Implémenté et testé |
| Achetez X, obtenez Y entre deux listes, lignes offertes plafonnées par le stock | Implémenté et testé |
| Produits en solde exclus | Implémenté et testé |
| Prix de lots, une ligne par produit | Implémenté et testé |
| Livraison gratuite, par mode de livraison | Implémenté et testé |
| Exclusions, incompatibilités, ordre par `after` | Implémenté et testé |
| Utilisations par client, produits possédés | Implémenté et testé |
| Codes par lots, utilisations comptées une seule fois par commande | Implémenté et testé |
| Libellés traduits | Implémenté et testé |
| Plancher de marge des rabais cumulés, averti ou refusé | Implémenté et testé |
| Le stockage sur Doctrine | Implémenté et testé |
| Campagnes avec un budget, conditions d'un paquet de règles | Pas commencé |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation et l'enregistrement du module à côté du noyau et du catalogue. |
| [Configuration](doc/fr/configuration.md) | Les locales dans lesquelles les libellés sont traduits. |
| [Promotions](doc/fr/promotions.md) | Ce que donne une promotion, quand elle s'applique, comment les promotions s'additionnent, les codes et les utilisations, le stockage. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application implémente, configure, remplace ou utilise. |
| [Tests](doc/fr/testing.md) | Comment le module est testé, et comment lancer ses tests et ses bancs d'essai. |
| [Référence](doc/fr/reference.md) | Chaque type public du module. |

## Démarrage rapide

```sh
composer require phil/commerce-bundle phil/commerce-catalog-bundle phil/commerce-promotions-bundle
```

```php
// config/bundles.php
return [
    // ...
    Phil\CommerceBundle\PhilCommerceBundle::class => ['all' => true],
    Phil\CommerceCatalogBundle\PhilCommerceCatalogBundle::class => ['all' => true],
    Phil\CommercePromotionsBundle\PhilCommercePromotionsBundle::class => ['all' => true],
];
```

## Prérequis

PHP 8.5 ou plus récent avec `ext-mbstring` ; `phil/commerce-bundle`, `phil/commerce-catalog-bundle`,
`phil/ddd`, `phil/doctrine-behaviours`, `phil/locale-dimensions` et `phil/money` 0.1 ; Doctrine ORM 3.7 ;
`psr/clock` 1.0, dont l'application fournit l'horloge ; `symfony/config` et `symfony/dependency-injection` 8.2 ou plus
récent ; `symfony/translation-contracts` 3.6 ou plus récent.

Le bundle exige aussi `phil/ddd-bundle` 0.5, 0.6 ou 0.7, le vocabulaire commun des bundles qui ont une couche Domain,
qui amène `phil/ddd`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et le
[code de conduite](CODE_OF_CONDUCT.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voyez
[LICENSE](LICENSE).
