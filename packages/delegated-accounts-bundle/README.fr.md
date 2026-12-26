<!-- phil-dev source-sha256=578ad57e30802468e5c4cfccff4090669eedcdcd78501e68c599405e68f4b6c4 -->
# phil/delegated-accounts-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/delegated-accounts-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/delegated-accounts-bundle)

**Laissez quelqu'un agir pour un autre sans partager de mot de passe, dans Symfony : qui peut agir pour qui, le compte
pour lequel agit chaque session, une commande de purge.**

Un parent gère le compte de son enfant ; une bénévole vend des billets à l'accueil pour la soirée. La bibliothèque
`phil/delegated-accounts` décide qui peut agir pour qui, avec quels droits exacts, à quel moment. Ce bundle lui donne
une place dans une application Symfony : `DelegatedAccounts` en service, construit à partir de la configuration.

Les délégations vivent dans une table, celles terminées ou révoquées gardées comme l'historique de qui a agi pour qui ;
les comptes pour lesquels agit chaque session vivent dans une autre, indexée par le SHA-256 de l'identifiant de
session, pour qu'une copie de la table ne livre pas les sessions qu'elle nomme. Les deux tables rejoignent le schéma
que génère l'ORM, et `doctrine:migrations:diff` écrit leur migration. Les instants sont gardés à la microseconde en
entiers, comparés de la même façon sur SQLite, MySQL, MariaDB et PostgreSQL ; une ligne qui enfreint une règle d'une
délégation est refusée à la lecture plutôt que crue.

Quand phil/identity-provider-bundle est installé, son port `Delegations` répond à partir des délégations : ses jetons
nomment le compte qui agit dans la revendication `act`, et chaque maillon est vérifié de nouveau chaque fois qu'un
jeton est émis, renouvelé, inspecté ou lu. Les services que l'application marque comme écouteurs de bascule sont
avertis quand une session change de compte, et `phil:delegated-accounts:purge-sessions` oublie les chaînes des
sessions disparues depuis longtemps.

## État

| Partie | État |
|---|---|
| `DelegatedAccounts` en service, à partir de la configuration : limite de chaîne, droits retenus, source des mineurs | Implémenté et testé |
| Les délégations dans une table DBAL, les comptes pour lesquels agit chaque session dans une autre, les deux dans le schéma de l'ORM | Implémenté et testé sur SQLite, MySQL 8.4 et PostgreSQL 17 |
| Le port `Delegations` de phil/identity-provider-bundle | Implémenté et testé |
| Les écouteurs de bascule trouvés par autoconfiguration | Implémenté et testé |
| `phil:delegated-accounts:purge-sessions` | Implémenté et testé |
| Des pages pour accorder, révoquer et basculer ; les délégations dans l'export et l'effacement de phil/privacy-bundle | Pas écrit |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, les tables, le fournisseur d'identité. |
| [Configuration](doc/fr/configuration.md) | Chaque option, et les services que définit le bundle. |
| [Points d'extension](doc/fr/extension-points.md) | La source des mineurs, les écouteurs de bascule, les stockages. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment tester une application qui s'en sert. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |
| [Mise à niveau](doc/fr/upgrading.md) | D'une version à la suivante. |

## Démarrage rapide

```sh
composer require phil/delegated-accounts-bundle
bin/console doctrine:migrations:diff
```

```php
use Phil\DelegatedAccounts\DelegatedAccounts;

$accounts->switchTo($sessionId, 'parent', 'child', $now);    // DelegatedAccounts, tiré du conteneur
$accounts->may('parent', 'child', 'profile.edit', $now);
```

## Prérequis

PHP 8.5 ou plus récent, Symfony 8.2, Doctrine DBAL 4.6. `doctrine/orm` pour ajouter les tables à son schéma,
`symfony/console` pour la purge.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et le
[code de conduite](CODE_OF_CONDUCT.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
