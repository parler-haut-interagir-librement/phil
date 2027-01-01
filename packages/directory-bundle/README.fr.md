<!-- phil-dev source-sha256=744776d48bfd8667448ed8457f92ea23ef9d18d09bbce989bac1fac2120a71ab -->
# phil/directory-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/directory-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/directory-bundle)

**Un répertoire de fiches, comme des balados ou des boutiques, que les membres rédigent et que les administrateurs
publient.**

phil/directory-bundle conserve des fiches classées par genre, comme des balados, des boutiques locales ou des terrains
de GN, dans une seule table. Ajouter un genre demande une ligne de configuration et aucune classe. Chaque fiche est un
contenu de phil/content-bundle : chaque modification est donc une version, et l'historique est conservé, page par page.
En plus du titre, de la description, du *slug*, du corps et du référencement de content-bundle, une fiche porte une
fiche de contact, une adresse, une position sur la carte, les fiches qu'elle nomme et l'auteur de chaque version. Le
bundle donne à chaque genre ses routes, ses formulaires et ses pages, ainsi qu'une section du plan du site. Son auteur
décide qui trouve une fiche, comme le nomme phil/indexing-consent : tout le monde, les visiteurs du site mais pas les
moteurs de recherche, ou seulement qui a son adresse.

Il s'adresse à un site communautaire où les gens inscrivent ce qu'ils connaissent. Toute personne connectée rédige une
fiche et en devient l'auteur. L'auteur, les rédacteurs que l'auteur nomme et les administrateurs la modifient, et un
administrateur la publie, sauf si `publish_every_change` publie chaque modification sur-le-champ. Les genres sont liés
comme le dit la configuration (un GN se joue sur des terrains de GN), et une fiche montre à la fois les fiches qu'elle
nomme et celles qui la nomment. Pour des pages que seuls des rédacteurs écrivent, phil/content-bundle suffit à lui seul.

C'est un bundle Symfony construit sur phil/content-bundle, avec Doctrine, Symfony Form et un *voter* de Symfony Security
pour les attributs `phil_directory.edit`, `phil_directory.editors` et `phil_directory.publish`. Il ajoute ses propres
capacités au pipeline de content-bundle, et tire les fiches de contact, les adresses et les coordonnées de
phil/contact-bundle, phil/address-bundle et phil/geo-bundle.

## État

| Partie | État |
|---|---|
| `Listing` et `ListingDimension` : une table, des genres, des versions | Implémenté et testé |
| Les capacités contact, adresse, position, liens, ce que le genre ajoute et auteur de la version | Implémenté et testé |
| `Directory` : créer, modifier, publier, rédacteurs, historique | Implémenté et testé |
| Les relations entre genres, déclarées dans la configuration, montrées sur les deux fiches | Implémenté et testé |
| Les formulaires, le contrôleur, les routes de chaque genre | Implémenté et testé |
| Le *voter* `phil_directory.edit`, `.editors`, `.publish` | Implémenté et testé |
| Le plan du site : une section par genre | Implémenté et testé |
| L'exportation et l'effacement de `phil/privacy-bundle`, s'il est installé | Implémenté et testé |
| Champs, catégories et heures d'ouverture par genre, chacun avec son propre bundle facultatif | Implémenté et testé |
| Cartes de contact, publiques ou réservées, et prix par genre | Implémenté et testé |
| Les fiches publiées et retirées à un moment choisi, avec `phil/scheduled-transitions-bundle` | Implémenté et testé |
| L'adresse et la fiche de contact sur la page, selon le genre | Implémenté et testé |
| Les fiches fermées, depuis un jour quand il est connu | Implémenté et testé |
| Les brouillons refusés avec un motif, les fiches confirmées comme à jour | Implémenté et testé |
| Les fiches signalées, cachées et rétablies, avec `phil/moderation-bundle` | Implémenté et testé |
| Les demandes sur une fiche, qu'un administrateur tranche | Implémenté et testé |
| Les fiches par distance, depuis la position de la personne dans le navigateur ou depuis une ville | Implémenté et testé |
| `ListingImporter` : des fiches créées par lot, avec leurs adresses et leurs dates | Implémenté et testé |
| Qui trouve une fiche : listée, gardée hors des moteurs de recherche, non listée (phil/indexing-consent) | Implémenté et testé |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, l'enregistrement, la sécurité que lit le bundle. |
| [Configuration](doc/fr/configuration.md) | Les genres et ce que chacun ajoute, le rôle d'administrateur, la publication, les mots des adresses. |
| [Fiches](doc/fr/listings.md) | La rédaction, la modification, les rédacteurs, la publication, l'historique, qui peut faire quoi, qui trouve une fiche, les fiches fermées, et l'effacement d'un utilisateur. |
| [Réponses, signalements et demandes](doc/fr/claims-and-reports.md) | Refuser un brouillon, confirmer, signaler et demander une fiche. |
| [Les fiches par distance](doc/fr/nearby.md) | Trier un genre par distance sans envoyer la position de la personne. |
| [Importer des fiches](doc/fr/import.md) | Amener les tables d'une application dans le répertoire, avec leurs adresses et leurs dates. |
| [Routes et pages](doc/fr/routes.md) | Les routes de chaque genre, les gabarits, les traductions, le plan du site. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application implémente, configure, remplace ou utilise. |
| [Tests](doc/fr/testing.md) | La façon dont le bundle est testé, et comment exécuter ses tests. |
| [Référence](doc/fr/reference.md) | Chaque type du bundle. |

## Démarrage rapide

```sh
composer require phil/directory-bundle
```

```php
// config/bundles.php
return [
    // ...
    Phil\DirectoryBundle\PhilDirectoryBundle::class => ['all' => true],
];
```

```yaml
# config/packages/phil_directory.yaml
phil_directory:
    genres:
        podcast: { path: podcasts, title: Podcasts }
```

```yaml
# config/routes/phil_directory.yaml
phil_directory:
    resource: .
    type: phil_directory
```

## Prérequis

PHP 8.5 ou plus récent ; `phil/content-bundle`, `phil/contact-bundle`, `phil/address-bundle`, `phil/geo-bundle` et
`phil/ddd-bundle` 0.1 ; `phil/indexing-consent` 0.1 ; Doctrine ORM 3.7 ; Symfony 8.2.2 (form, routing, security-core) ;
Twig 3.32.1. Un genre qui a des champs, des catégories ou des heures d'ouverture exige `phil/custom-fields-bundle` 0.2,
`phil/taxonomy-bundle` 0.2.2 ou `phil/opening-hours-bundle` 0.2.2, et un genre qui a des prix `phil/money-bundle` 0.2.3.
`phil/sitemap` énumère les pages lorsque `phil/sitemap-bundle` est installé.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et le
[code de conduite](CODE_OF_CONDUCT.md). Signalez une vulnérabilité en privé, comme l'explique la [politique de
sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
