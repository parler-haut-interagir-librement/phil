<!-- phil-dev source-sha256=45016a43efba946aa07ecd1ba113871889f2562f81d6920e59a728e5477f22ae -->
# phil/digital-downloads-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/digital-downloads-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/digital-downloads-bundle)

**Branche phil/digital-downloads dans Symfony : ses magasins et services, la page de téléchargement, les fichiers et
les produits gratuits contre une adresse confirmée, avec leurs routes et courriels, et les achats de
phil/commerce-bundle.**

phil/digital-downloads-bundle est un bundle Symfony. Il enregistre `Downloads` et `Giveaways` de
`phil/digital-downloads` sur le catalogue de l'application, et garde les droits, les pages de téléchargement et les
demandes de produits gratuits dans trois tables. Avec `pages`, il sert la page de téléchargement à son adresse secrète,
les fichiers derrière leurs liens signés, et le formulaire qui donne un produit gratuit à une adresse une fois qu'elle
le confirme, par double inscription ; il envoie les courriels de la confirmation et de la page. Avec
`phil/commerce-bundle`, il accorde les fichiers d'une commande payée à son acheteur, lui envoie sa page par courriel, et
révoque les fichiers une fois la commande remboursée en entier ou annulée.

## État

| Partie | État |
|---|---|
| `PhilDigitalDownloadsBundle` et sa configuration `phil_digital_downloads` | Implémenté et testé |
| `Downloads`, ses magasins Doctrine DBAL ou en mémoire, et l'écouteur du schéma | Implémenté et testé |
| `Giveaways`, ses magasins, et la commande qui purge les demandes jamais confirmées | Implémenté et testé |
| Les routes de la page de téléchargement, des fichiers et des produits gratuits, leurs pages et leurs courriels | Implémenté et testé |
| `CommercePurchases`, le pont avec `phil/commerce-bundle`, qui envoie la page par courriel | Implémenté et testé |
| `phil:digital-downloads:migrate-keys` : les droits de `phil/digital-downloads` 0.1 déplacés vers l'adresse de leur commande | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les étiquettes à compléter, et quand c'est stable. |
| [Pages](doc/fr/pages.md) | Les routes, la double inscription des produits gratuits, les courriels, les gabarits et les fichiers. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et les serveurs que lisent ses tests d'intégration. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\DigitalDownloadsBundle\PhilDigitalDownloadsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_digital_downloads.yaml
phil_digital_downloads:
    catalog: App\Shop\DownloadCatalog
    pages:
        enabled: true
        from: shop@example.org
        directory: '%kernel.project_dir%/var/downloads'
    commerce:
        enabled: true
        recipients: App\Shop\OrderRecipients
```

```yaml
# config/routes/phil_digital_downloads.yaml
phil_digital_downloads:
    resource: '@PhilDigitalDownloadsBundle/config/routes.php'
    prefix: /downloads
```

Vendez un fichier comme un article vendable de type `download` dont l'identifiant est le produit du catalogue : une
fois la commande payée, son acheteur reçoit par courriel l'adresse de sa page de téléchargement. Marquez un produit
`free` dans le catalogue, et faites un lien vers `/downloads/free/{product}` : qui donne son adresse et la confirme
reçoit les fichiers.

## Prérequis

PHP 8.5 ou une version plus récente, et Symfony 8.2.2 ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
