<!-- phil-dev source-sha256=e810a03b2ed89eb1e28338682a8d3a5c131dedcf2693036ec5b862345f69edbf -->
# phil/share-links-bundle

**Branche phil/share-links dans Symfony : ses magasins dans Doctrine DBAL, les routes qu'ouvre un lien avec son
formulaire de mot de passe et les en-têtes d'une page partagée, la page qui gère les liens d'une ressource, et
l'alerte d'un lien comme événement.**

phil/share-links-bundle est un bundle Symfony. Il enregistre `ShareLinks` de `phil/share-links` et garde les liens,
leurs visites et le sel du jour dans trois tables. Avec `pages`, il sert l'adresse d'un lien, `/s/{token}` ou
`/s/{prefix}.{token}`, et les ressources qu'il contient quand le lien les couvre : il vérifie le jeton, l'expiration,
le mot de passe, la politique et la portée, puis confie la page au `SharedPages` de l'application. Un lien protégé
demande son mot de passe, au plus cinq fois en 15 minutes depuis une adresse, et le garde dans un témoin scellé pour
la session du navigateur. Chaque page des routes du bundle est envoyée avec `noindex`, `no-referrer` et `no-store`.
Avec `management`, le propriétaire d'une ressource voit ses liens et leurs visites, en crée un et en révoque un. Passé
son seuil d'alerte, un lien émet `ShareLinkThresholdReached`, pour que l'application avertisse son propriétaire.

## État

| Partie | État |
|---|---|
| `PhilShareLinksBundle` et sa configuration `phil_share_links` | Implémenté et testé |
| `ShareLinks`, ses magasins dans Doctrine DBAL ou en mémoire, et l'écouteur du schéma | Implémenté et testé |
| Les routes qu'ouvre un lien, le formulaire de mot de passe et son limiteur, les en-têtes d'une page partagée | Implémenté et testé |
| La page de gestion : les liens d'une ressource, leurs visites, la création et la révocation | Implémenté et testé |
| L'alerte d'un lien comme événement `ShareLinkThresholdReached` | Implémenté et testé |
| L'abonnement anonyme d'un lecteur aux changements d'une branche partagée | Prévu |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis et installation. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Pages](doc/fr/pages.md) | Les routes, le mot de passe, les en-têtes, la page de gestion et les gabarits. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, l'événement à écouter, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, sa cible de fuzz, et les serveurs que lisent ses tests d'intégration. |
| [Référence](doc/fr/reference.md) | Chaque classe et service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\ShareLinksBundle\PhilShareLinksBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_share_links.yaml
phil_share_links:
    hierarchy: App\Sharing\DocumentTree
    pages:
        enabled: true
        renderer: App\Sharing\DocumentPages
    management: true
```

```yaml
# config/routes/phil_share_links.yaml
phil_share_links:
    resource: '@PhilShareLinksBundle/config/routes.php'
    prefix: /s
phil_share_links_manage:
    resource: '@PhilShareLinksBundle/config/routes/manage.php'
    prefix: /admin/share-links
```

Puis générez la migration des trois tables avec `bin/console doctrine:migrations:diff`.

## Prérequis

PHP 8.5 ou plus récent avec l'extension sodium, Symfony 8.2 ou plus récent, Doctrine DBAL 4.6 et Twig 3.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
