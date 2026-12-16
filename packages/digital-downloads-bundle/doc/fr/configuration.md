<!-- phil-dev source-sha256=870a2e8f24a1072980353075c3a36fbd7cae5607c8193df04f65d7eb858b67da -->
# Configuration

La configuration du bundle se trouve sous `phil_digital_downloads` :

```yaml
# config/packages/phil_digital_downloads.yaml
phil_digital_downloads:
    enabled: true
    catalog: App\Shop\DownloadCatalog
    link_lifetime: 900
    confirmation_lifetime: 86400
    store: doctrine
    connection: default
    pages:
        enabled: true
        from: shop@example.org
        layout: '@PhilDigitalDownloads/layout.html.twig'
        directory: '%kernel.project_dir%/var/downloads'
        reader: ~
        stamp_cache: cache.app
    commerce:
        enabled: true
        recipients: App\Shop\OrderRecipients
        sellable_types: [download]
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `catalog` | aucune, obligatoire | Le service des produits en vente, une implémentation de `Phil\DigitalDownloads\Contract\Catalog`. |
| `link_lifetime` | `900` | La durée de validité d'un lien de téléchargement, en secondes, de 60 à 86 400. |
| `confirmation_lifetime` | `86400` | La durée de validité du lien qui confirme une demande de produit gratuit, en secondes, de 600 à 604 800. |
| `store` | `doctrine` | Où sont gardés les droits, les pages de téléchargement et les demandes de produits gratuits : `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. |
| `pages.enabled` | `false` | Enregistre les contrôleurs de `config/routes.php` et les courriels. |
| `pages.from` | aucune, obligatoire avec `pages` | L'adresse d'où partent les courriels. |
| `pages.layout` | `@PhilDigitalDownloads/layout.html.twig` | Le gabarit que les pages étendent, qui définit les blocs `title` et `downloads`. |
| `pages.directory` | aucune | Le répertoire qui contient les fichiers sous leurs clés de stockage ; un fichier sans marque est servi par `BinaryFileResponse`. |
| `pages.reader` | aucune | Au lieu de `directory`, le service qui lit les fichiers, une implémentation de `Phil\DigitalDownloads\Contract\FileReader`. L'un des deux est obligatoire. |
| `pages.stamp_cache` | aucune | Le pool de cache qui garde les PDF marqués, une implémentation de `Symfony\Contracts\Cache\CacheInterface` ; sans lui, chaque téléchargement marque de nouveau. |
| `commerce.enabled` | `false` | Accorde les téléchargements des commandes de `phil/commerce-bundle`, qui doit être installé. |
| `commerce.recipients` | aucune, obligatoire avec `commerce` | Le service qui donne l'adresse de l'acheteur d'une commande, une implémentation de `Application\Port\Recipients`. Avec `pages`, l'acheteur reçoit sa page par courriel. |
| `commerce.sellable_types` | `[download]` | Les types d'article vendable dont les lignes de commande sont des téléchargements ; l'identifiant de l'article est le produit. |

Le bundle signe les liens avec le service `uri_signer` de FrameworkBundle, et lit l'heure de son `clock`.

## Les tables

Avec le magasin `doctrine`, l'écouteur du schéma ajoute `phil_download_entitlements`, `phil_download_pages` et
`phil_download_claims` au schéma que l'ORM génère pour la connexion : `doctrine:migrations:diff` écrit la migration
qui les crée.
