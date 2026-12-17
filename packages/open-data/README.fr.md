<!-- phil-dev source-sha256=9797b3a8a546a3093ef115117688f27370f08883c08302661bffa1697713f32b -->
# phil/open-data

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/open-data/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/open-data)

**Publie les données ouvertes d'un site en versions datées jamais réécrites : CSV avec son Data Package, catalogue
DCAT et Dataset de schema.org. Un agrégat de renseignements personnels n'est publié que tant que son anonymisation
tient, petits nombres supprimés, et il est retiré avec toutes ses versions dès qu'elle échoue.**

phil/open-data est une bibliothèque PHP.

Un site déclare les jeux de données qu'il publie : un budget, des heures d'ouverture, le catalogue d'une bibliothèque,
ou le nombre de membres dans chaque région. Chaque publication est une version du jour, un fichier CSV jamais
réécrit : une correction est une version plus récente. Chaque version vient avec son `datapackage.json` (Frictionless
Data Package 2.0), qui donne ses colonnes, sa licence et son SHA-256 ; le site liste ses jeux dans un catalogue DCAT 3,
que moissonnent les portails de données ouvertes, et donne à chaque page un `Dataset` de schema.org, que lit Google
Dataset Search.

Un agrégat tiré de renseignements personnels est un renseignement anonymisé au sens de l'article 23 de la *Loi sur la
protection des renseignements personnels dans le secteur privé* du Québec : tout le processus du règlement
(chapitre A-2.1, r. 0.1) s'applique. La bibliothèque prend la part qu'un site peut faire respecter :

- l'agrégat contient des dimensions et un compte par ligne, rien qui identifie directement une personne (article 5) ;
- il n'est publié que tant que sa ligne du registre des anonymisations (article 9) le dit anonymisé, les fins, la
  personne qui supervise, les techniques et l'analyse y étant consignées, par exemple par phil/privacy-bundle ;
- un compte de 1 au seuil moins un est supprimé, 5 par défaut et jamais moins de 3, puis les comptes qui le
  trahiraient par différence dans sa ligne (suppression complémentaire) ;
- dès que la réévaluation périodique (article 8) échoue ou est en retard, le jeu est retiré avec toutes ses versions
  datées : leurs fichiers sont effacés, leur jour, leur taille et leur empreinte restent.

Une cellule CSV qu'un tableur exécuterait comme une formule est précédée d'une apostrophe.

La bibliothèque ne garde aucun état et ne lit aucune horloge : l'application lui donne les magasins, le registre et le
moment.

## État

| Partie | État |
|---|---|
| `Dataset` et `Field` : jeux de faits et agrégats de renseignements personnels, leurs colonnes et leurs types | Implémenté |
| `OpenData` : versions datées jamais réécrites, retrait, revue selon le registre des anonymisations | Implémenté |
| Petits nombres supprimés, avec suppression complémentaire | Implémenté |
| CSV (RFC 4180) neutralisé contre les formules | Implémenté |
| `datapackage.json`, catalogue DCAT 3 en JSON-LD, `Dataset` de schema.org | Implémenté |
| Les magasins en mémoire, pour les tests | Implémenté |
| Un magasin Doctrine, les routes et l'intégration Symfony | Pas encore prévu |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Utilisation](doc/fr/usage.md) | Déclarer les jeux, publier, les agrégats et le registre des anonymisations, retirer, servir les fichiers. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/open-data
```

```php
use Phil\OpenData\Dataset;
use Phil\OpenData\Field;
use Phil\OpenData\FieldType;
use Phil\OpenData\Licence;
use Phil\OpenData\OpenData;

$members = Dataset::aggregate(
    'members-by-region', 'Members by region', 'How many members live in each region.', Licence::CcBy, 'The club',
    [new Field('region', FieldType::String, 'Region')],
    new Field('members', FieldType::Integer, 'Members'),
    anonymizationId: $lineOfTheRegister,
);

$openData = new OpenData([$members], $versionStore, $anonymizationStatuses);
$version = $openData->publish('members-by-region', '2026-12-16', $rows, $now);
$openData->review($now);
```

Lancez la revue chaque jour : elle retire les agrégats qui ne sont plus anonymisés.

## Prérequis

PHP 8.5 ou une version plus récente. Le nœud de schema.org est construit avec phil/structured-data, installé avec le
paquet.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
