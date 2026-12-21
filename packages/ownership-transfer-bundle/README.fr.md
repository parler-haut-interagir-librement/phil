<!-- phil-dev source-sha256=ded1db66fe155052151ea2251fac5ede68f86d7a45d73efcc6f0f4ac73631c18 -->
# phil/ownership-transfer-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/ownership-transfer-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/ownership-transfer-bundle)

**Confiez pages, cours et groupes à d'autres membres dans Symfony : des offres derrière une connexion récente, des
pages pour accepter ou refuser, les transferts dans Doctrine, les offres expirées à l'horaire.**

phil/ownership-transfer-bundle apporte les transferts de `phil/ownership-transfer` dans une application Symfony. Un
propriétaire offre une ressource — une page, un cours, un groupe, une commande — à un autre membre, qui l'accepte ou la
refuse avant qu'elle expire ; le propriétaire garde le rôle qu'il a choisi, et peut annuler tant qu'elle attend. Un
administrateur que nomme la règle déplace une ressource sans offre, avec une raison. Chaque transfert reste dans
l'historique de sa ressource.

Le bundle inscrit le service `OwnershipTransfers` sur le registre des propriétaires de l'application, qui seul dit qui
possède quoi. Il garde les transferts dans une table Doctrine DBAL, ajoutée au schéma que génère l'ORM, dont l'index
unique tient une seule offre en attente par ressource même quand deux requêtes l'offrent en même temps. Ses pages — les
offres du membre, une offre, la page d'une ressource pour son propriétaire, le formulaire par lequel un administrateur
impose — sont des formulaires simples qui marchent sans JavaScript, et l'offre comme le transfert imposé passent par le
mode sudo de Symfony : un membre dont la connexion n'est pas assez récente la prouve de nouveau, puis revient à la page.

Un message Messenger, un horaire de Symfony Scheduler ou la commande `phil:ownership-transfer:expire` termine les offres
dont le temps est écoulé, pour que chacune envoie son événement à temps. Avec phil/privacy-bundle, les transferts d'un
membre répondent à sa demande d'accès, et son effacement annule ses offres et retire son nom de l'historique.

Aucun service ne garde d'état entre deux requêtes ; tous tournent dans un worker.

## État

| Partie | État |
|---|---|
| `PhilOwnershipTransferBundle` et sa configuration `phil_ownership_transfer` | Fait et testé |
| Le service `OwnershipTransfers`, sur le registre des propriétaires, la règle, l'horloge et le répartiteur d'événements de Symfony | Fait et testé |
| Le magasin Doctrine DBAL, une offre en attente par ressource tenue par un index unique, sa table dans le schéma de l'ORM | Fait et testé |
| Les pages : offres, accepter, refuser, annuler, offrir et imposer derrière le mode sudo | Fait et testé |
| L'expiration des offres par message, horaire et la commande `phil:ownership-transfer:expire` | Fait et testé |
| Export et effacement des transferts d'un membre par phil/privacy-bundle | Fait et testé |
| La recette Flex : le bundle, sa configuration avec l'expiration à l'heure, ses routes | Fait et testé |
| Le magasin sur MySQL 8.4 et PostgreSQL 17 | Fait et testé |
| Avis des offres, écouteur d'audit, redirections des anciennes adresses d'une ressource | Prévu |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, le registre des propriétaires, la table, les routes. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Pages](doc/fr/pages.md) | Les routes, le mode sudo, les formulaires et leurs refus, la mise en page et les traductions. |
| [Stockage](doc/fr/storage.md) | La table, ses colonnes et index, l'enregistrement, l'expiration, la vie privée. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les messages et les événements, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et les serveurs que lisent ses tests d'intégration. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```sh
composer require phil/ownership-transfer-bundle
```

La recette Flex inscrit le bundle, écrit `config/packages/phil_ownership_transfer.yaml` avec l'expiration à l'heure et
monte les pages sous `/transfers`. L'application écrit ensuite son registre des propriétaires :

```php
use Phil\OwnershipTransfer\Contract\OwnerRegistryInterface;
use Phil\OwnershipTransfer\ResourceRef;

final readonly class OwnerRegistry implements OwnerRegistryInterface
{
    public function ownerOf(ResourceRef $resource): ?string
    {
        // read the owner of the page, the course or the group
    }

    public function transfer(ResourceRef $resource, ?string $from, string $to, ?string $keptRole): void
    {
        // make $to the owner, and leave $from the role $keptRole, if any
    }
}
```

```yaml
# config/packages/phil_ownership_transfer.yaml
phil_ownership_transfer:
    owners: App\Ownership\OwnerRegistry
    administrators: ['member-1']
    expire:
        schedule: true
```

Le propriétaire d'une page la confie ensuite depuis un lien vers `/transfers/resource/page/{id}`.

## Prérequis

PHP 8.5 ou plus récent, Symfony 8.2.2 ou plus récent, Twig 3.32.1 ou plus récent et Doctrine DBAL 4.6 ou plus récent.
Les pages demandent symfony/security-bundle et la protection CSRF de FrameworkBundle. symfony/messenger,
symfony/scheduler, symfony/console, doctrine/orm et phil/privacy-bundle sont facultatifs : chaque partie se branche
quand son paquet est installé.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md)
et le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
