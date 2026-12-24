<!-- phil-dev source-sha256=958aefc9d0570a6aaeaaad03c65d70f80039ed832a8a1f71fb37f712c1309bbf -->
# phil/commerce-storefront-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/commerce-storefront-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/commerce-storefront-bundle)

**Vendez depuis une boutique Symfony sans écrire ses pages : liste de produits et filtres, fiche produit,
panier, passage en caisse avec ou sans compte, commandes des clients.**

phil/commerce-storefront-bundle est la vitrine d'une boutique construite sur `phil/commerce-bundle` et
`phil/commerce-catalog-bundle`. Chaque page est une page HTML simple, qui fonctionne sans JavaScript et tient sur un
écran de 375 pixels. Ses gabarits sont des gabarits Twig que vous remplacez, mis en forme par les classes du kit PHIL
UX, et les quantités du panier changent sans rechargement grâce à un Live Component.

- **Liste** : les produits qu'un canal affiche, page par page avec le curseur du catalogue, restreints par catégorie,
  disponibilité et prix, chaque filtre étant un lien à partager.
- **Page de produit** : les variantes d'une famille, le prix des listes de prix du canal, la disponibilité, et le
  `Product` de schema.org du produit en JSON-LD.
- **Panier** : une commande à l'état de panier, retrouvée par un jeton aléatoire dans un témoin de connexion
  `HttpOnly`, `Secure`, `SameSite=Lax`, stocké sous forme d'empreinte ; les paniers inactifs sont balayés par une
  commande quotidienne.
- **Passage à la caisse** : l'adresse et la livraison, les taxes du noyau, le paiement par le `PaymentGateway`
  configuré, une seconde soumission sans effet, et une page de confirmation sans pistage. Un prix changé, une ligne
  qui n'est plus vendue ou un mode retiré est montré à la révision et bloque la commande jusqu'à ce que l'acheteur le
  règle, et une commande qui a changé depuis la révision est montrée de nouveau au lieu d'être passée.
- **Payer de nouveau** : une commande dont le paiement a échoué ou a été abandonné se paie plus tard par un lien de
  paiement limité dans le temps, ses articles et ses prix gardés, depuis la confirmation ou depuis la page de la
  commande dans le compte du client.
- **Passage à la caisse en invité** : le courriel et l'adresse ne sont conservés qu'avec la commande ; aucune fiche
  de client, sauf si l'acheteur en demande une ; la commande est rattachée ensuite à un compte, si l'acheteur le
  souhaite, par un lien à usage unique envoyé à l'adresse de la commande.
- **Compte** : les commandes du client connecté, chacune refusée à tout autre par un *voter*.

## État

| Partie | État |
|---|---|
| Liste, filtres et pagination par curseur | Implémenté et testé |
| Page de produit, variantes, listes de prix, JSON-LD | Implémenté et testé |
| Panier, son témoin de connexion et son Live Component | Implémenté et testé |
| Passage à la caisse, livraison, taxes, paiement, idempotence | Implémenté et testé |
| Passage à la caisse en invité et liens de revendication | Implémenté et testé |
| Problèmes du panier à la révision, liens de paiement pour payer de nouveau | Implémenté et testé |
| Compte et son *voter* | Implémenté et testé |
| Tests de navigateur à 375 pixels et axe-core | Écrits ; ignorés là où aucun chromedriver ne pilote le Chrome installé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les routes, la feuille de style et les tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Parcours](doc/fr/journeys.md) | Chaque page, ce qu'elle lit et ce que chaque formulaire change. |
| [Vie privée](doc/fr/privacy.md) | Ce qui est conservé pour un invité et pour un client, et pour combien de temps. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports à implémenter, les gabarits à remplacer, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et les serveurs que lisent ses tests d'intégration. |
| [Mise à niveau](UPGRADE.fr.md) | Ce qui change d'une version mineure à la suivante, et quoi faire. |
| [Référence](doc/fr/reference.md) | Chaque classe, service, route et gabarit du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\CommerceStorefrontBundle\PhilCommerceStorefrontBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_commerce_storefront.yaml
phil_commerce_storefront:
    payment_methods: [card]
    tax_zones: { CA-QC: QC, CA-ON: ON }

# config/routes/phil_commerce_storefront.yaml
phil_commerce_storefront:
    resource: '@PhilCommerceStorefrontBundle/config/routes.php'
    prefix: /shop
```

## Prérequis

PHP 8.5 ou une version plus récente, Symfony 8.2 ou une version plus récente, Twig 3.32.1 ou une version plus
récente, Symfony UX LiveComponent 3.8.1 ou une version plus récente, `phil/commerce-bundle` 0.5 et
`phil/commerce-catalog-bundle` 0.1.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
