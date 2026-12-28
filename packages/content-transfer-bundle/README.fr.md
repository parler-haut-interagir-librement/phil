<!-- phil-dev source-sha256=0c9e39ecab6369d681e6905775750dc7b40a3d4c350c877320c73d7ebaa66927 -->
# phil/content-transfer-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/content-transfer-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/content-transfer-bundle)

**Déplacer du contenu entre sites Symfony : des paquets tirés sans risque de l'API d'un autre site, gardés dans
Doctrine jusqu'à leur import, et une table des correspondances qui met à jour au lieu de copier.**

phil/content-transfer-bundle apporte les transferts de `phil/content-transfer` dans une application Symfony, des deux
côtés. Le **site cible** tire un paquet de l'export d'un site source qu'il connaît par son nom, ou le reçoit d'un
fichier ; le paquet est lu sans confiance, gardé dans une table Doctrine DBAL avec sa provenance, puis prévisualisé
élément par élément et importé par le site cible de l'application. La **table des correspondances**, dans une autre
table, retient pour chaque site source quel enregistrement vient de quel élément : un deuxième transfert du même
contenu le met à jour au lieu de le copier deux fois, et un import arrêté en chemin reprend.

Le tirage passe par phil/safe-http : aucun réseau privé, chaque redirection vérifiée, la durée et les octets bornés, le
jeton envoyé au seul hôte de la source. Un paquet doit porter l'identifiant du site dont il a été tiré, pour qu'un site
ne puisse pas écrire dans les correspondances d'un autre. Une fois importé, le paquet est libéré et son reçu garde ce
que l'import a fait ; la configuration peut le garder à la place.

Le **site source** répond aux tirages par un export derrière des jetons porteurs, un par site cible, qui suit les
références des éléments demandés jusqu'à la profondeur permise. Le site source de l'application ne donne que ce qui
peut quitter le site.

Les commandes `phil:content-transfer:pull`, `phil:content-transfer:receive` et `phil:content-transfer:import` mènent
le côté du site cible, et `phil:content-transfer:purge`, lancée chaque jour, efface les paquets et les reçus trop vieux ;
aucun service ne garde d'état entre deux requêtes, et tous tournent dans un worker.

## État

| Partie | État |
|---|---|
| `PhilContentTransferBundle` et sa configuration `phil_content_transfer` | Implémenté et testé |
| La table des correspondances dans Doctrine DBAL, identifiants comparés octet par octet, sa table dans le schéma de l'ORM | Implémenté et testé |
| Les paquets reçus, gardés jusqu'à leur import, avec leur provenance, leur empreinte et le résultat de leur import | Implémenté et testé |
| Le tirage depuis l'export d'un site source par phil/safe-http, le paquet vérifié contre son site | Implémenté et testé |
| L'aperçu et l'import selon les règles configurées, le paquet libéré ensuite | Implémenté et testé |
| L'export derrière des jetons porteurs, jusqu'à une profondeur bornée par la configuration | Implémenté et testé |
| Les commandes pour tirer, recevoir d'un fichier, prévisualiser et importer | Implémenté et testé |
| La recette Flex ; les tables sur MySQL 8.4 et PostgreSQL 17 | Implémenté et testé |
| Pages d'aperçu et d'import, droits par membre, imports par message | Prévu |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, les sites de l'application, les tables, la route de l'export. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Transferts](doc/fr/transfers.md) | Tirer, recevoir, prévisualiser et importer ; l'export ; ce qui est cru et ce qui ne l'est pas. |
| [Stockage](doc/fr/storage.md) | Les deux tables, leurs colonnes et leurs clés, et ce qui est gardé après un import. |
| [Points d'extension](doc/fr/extension-points.md) | Les interfaces que l'application implémente et les services qu'elle peut remplacer. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment tester une application qui transfère du contenu. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```sh
composer require phil/content-transfer-bundle
```

La recette Flex inscrit le bundle et écrit `config/packages/phil_content_transfer.yaml`. L'application écrit son site
cible, une implémentation de `Phil\ContentTransfer\Contract\TargetSiteInterface`, et nomme les sites dont elle tire :

```yaml
phil_content_transfer:
    import:
        target: App\Transfer\TargetSite
        rules:
            kinds:
                author: attach
        sources:
            site-a:
                url: 'https://site-a.example/content-transfer/export'
                origin: site-a.example
                token: '%env(SITE_A_TRANSFER_TOKEN)%'
```

```sh
bin/console phil:content-transfer:pull site-a page:42 --depth=2
bin/console phil:content-transfer:import 01JD5Z… --dry-run
bin/console phil:content-transfer:import 01JD5Z…
```

## Prérequis

PHP 8.5 ou plus récent, Symfony 8.2.2 ou plus récent, Doctrine DBAL 4.6 ou plus récent.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md)
et le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
