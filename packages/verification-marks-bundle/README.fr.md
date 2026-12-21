<!-- phil-dev source-sha256=180b058e90cebfc7ec2dcfb402d9c81c6b77ca48918396f0c44549031e99f6a2 -->
# phil/verification-marks-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/verification-marks-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/verification-marks-bundle)

**Marques de vérification dans Symfony : sites et domaines prouvés par HTTP sûr et DNS, marques gardées dans Doctrine,
pages pour prouver, accorder et révoquer, revérifications à l'horaire.**

phil/verification-marks-bundle apporte les marques de `phil/verification-marks` dans une application Symfony. Un membre
confirme son site, dont une page renvoie à son profil avec `rel="me"`, prouve un domaine par une valeur publiée dans un
enregistrement TXT ou dans un fichier du domaine, ou déclare son compte automatisé. Un vérificateur que nomme la règle
accorde une marque avec une déclaration précise, un porte-parole reconnaît un membre de son organisation, et chacun
révoque avec une raison. Chaque marque dit ce qui a été vérifié, par qui et depuis quand ; une marque révoquée reste
dans l'historique.

Le bundle lit les sites par phil/safe-http, qui refuse les adresses privées et réservées, borne la taille et la durée de
chaque lecture et vérifie chaque redirection, et les enregistrements TXT par le résolveur du système ou celui de
l'application. Il garde les marques et les défis de domaine dans deux tables Doctrine DBAL, ajoutées au schéma que
génère l'ORM, dont les index uniques tiennent une seule marque en vigueur par déclaration et cinquante par sujet même
quand des requêtes les donnent à la fois. Ses pages sont des formulaires simples qui marchent sans JavaScript, qui
accordent et révoquent après une connexion récente, et des fonctions Twig montrent les marques à côté d'un nom dans
n'importe quel gabarit, une organisation par son nom avec phil/organizations-bundle. Avec phil/well-known-bundle, le
site sert le fichier qui prouve son propre domaine à un autre site.

Un message Messenger, un horaire de Symfony Scheduler ou la commande `phil:verification-marks:recheck` vérifie de
nouveau les liens et les domaines et retire les défis de domaine expirés : une preuve disparue est révoquée, un site
illisible garde sa marque pendant un délai de grâce. Avec phil/privacy-bundle, les marques d'un membre répondent à sa
demande d'accès, et son effacement les retire.

Aucun service ne garde d'état entre deux requêtes ; tous tournent dans un worker.

## État

| Partie | État |
|---|---|
| `PhilVerificationMarksBundle` et sa configuration `phil_verification_marks` | Fait et testé |
| Le service `VerificationMarks`, sur le magasin, la règle ou ses vérificateurs et porte-parole, l'horloge et le répartiteur d'événements de Symfony | Fait et testé |
| Les preuves : un site lu par phil/safe-http, les enregistrements TXT par `dns_get_record()` ou le résolveur de l'application, le fichier d'un domaine | Fait et testé |
| Le magasin Doctrine DBAL, une marque en vigueur par déclaration et cinquante par sujet tenues par des index uniques, ses tables dans le schéma de l'ORM | Fait et testé |
| Les pages : les marques du membre, confirmer un site, prouver un domaine, déclarer le compte automatisé, retirer une marque ; accorder, reconnaître et révoquer pour les vérificateurs, après une connexion récente | Fait et testé |
| Les fonctions Twig `verification_marks()`, `is_automated_account()` et `verification_mark_organization()`, et le gabarit des marques, qu'une application remplace | Fait et testé |
| Les noms des organisations de phil/organizations-bundle | Fait et testé |
| Le fichier de preuve du domaine du site, servi par phil/well-known-bundle | Fait et testé |
| Les revérifications par message, horaire et la commande `phil:verification-marks:recheck`, avec une grâce pour un site illisible, et la purge des défis de domaine expirés | Fait et testé |
| Export et effacement des marques d'un membre par phil/privacy-bundle | Fait et testé |
| La recette Flex : le bundle, sa configuration avec les revérifications à l'heure, ses routes | Fait et testé |
| Le magasin sur MySQL 8.4 et PostgreSQL 17 | Fait et testé |
| Avis d'une marque révoquée, page d'administration des marques | Prévu |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, l'adresse du profil, les tables, les routes, les revérifications. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Preuves](doc/fr/proofs.md) | Comment un lien et un domaine sont lus, ce qui empêche une lecture, et les revérifications. |
| [Pages](doc/fr/pages.md) | Les routes, les formulaires et leurs refus, les fonctions Twig, la mise en page et les traductions. |
| [Stockage](doc/fr/storage.md) | Les tables, leurs colonnes et index, l'enregistrement, la vie privée. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les messages et les événements, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et les serveurs que lisent ses tests d'intégration. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```sh
composer require phil/verification-marks-bundle
```

La recette Flex inscrit le bundle, écrit `config/packages/phil_verification_marks.yaml` avec les revérifications à
l'heure et monte les pages sous `/verification`. L'application dit ensuite où est le profil d'un membre, la page vers
laquelle un site renvoie, et qui accorde les marques :

```yaml
# config/packages/phil_verification_marks.yaml
phil_verification_marks:
    profile:
        route: app_profile          # /@{id}, the profile page of a member
    verifiers: ['member-1']
    http:
        user_agent: 'ExampleSite (+https://example.org/bots)'
    recheck:
        schedule: true
```

Un membre ouvre alors `/verification/` pour confirmer son site ou prouver son domaine, et un gabarit montre ses
marques :

```twig
{{ include('@PhilVerificationMarks/_marks.html.twig', {marks: verification_marks('member', author.id)}) }}
```

## Prérequis

PHP 8.5 ou plus récent, Symfony 8.2.2 ou plus récent, Twig 3.32.1 ou plus récent et Doctrine DBAL 4.6 ou plus récent.
Les pages demandent symfony/security-bundle et la protection CSRF de FrameworkBundle. symfony/messenger,
symfony/scheduler, symfony/console, doctrine/orm et phil/privacy-bundle sont facultatifs : chaque partie se branche
quand son paquet est installé.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
