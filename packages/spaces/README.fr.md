<!-- phil-dev source-sha256=76598baa16c82e0163bbb4bb481e85b231c70add7b11c1d6ff2cf6807083cbb9 -->
# phil/spaces

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/spaces/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/spaces)

**Les groupes, les organisations et les cours choisissent chacun leurs modules — forum, sondages, cours, fichiers — dans
un seul registre de ce qu'apporte chaque module : activés espace par espace, avec leurs réglages, leur onglet dans
l'ordre que l'espace préfère et leurs permissions données aux rôles de l'espace.**

phil/spaces est le registre qu'une application partage entre tous les genres d'espaces qu'elle a. Un **module** est
déclaré une seule fois, par le bundle qui le fournit : son nom et son libellé, les genres d'espaces où il s'applique,
les modules dont il a besoin, les permissions qu'il définit avec les rôles qui les détiennent par défaut, ses réglages
avec leurs types et leurs bornes, et son onglet, placé avant ou après d'autres modules — jamais par un nombre. Le
**registre** les vérifie en bloc au démarrage de l'application : chaque nom une seule fois, chaque dépendance installée
et applicable partout où son dépendant s'applique, aucun cycle de dépendances, et un ordre des onglets qui respecte
chaque « avant » et chaque « après ».

Un **espace** — un groupe, une organisation, un cours, tout lieu nommé par un genre et un identifiant — active ensuite
les modules qu'il veut. L'activation vérifie le genre et les dépendances ; la désactivation d'un module dont un autre
module actif a besoin est refusée ; un module désactivé perd son onglet et ses permissions, et garde ses réglages et son
contenu pour le jour où il revient. L'espace fixe les réglages, met ses onglets préférés en premier et choisit lesquels
de ses rôles détiennent chaque permission. Chaque changement est enregistré sous la version lue, de sorte que deux
administrateurs n'écrasent jamais le travail l'un de l'autre, et diffusé par un événement PSR-14 qui ne porte que des
identifiants.

Une page lit une **vue** de l'espace une seule fois — ses modules actifs, ses onglets dans l'ordre, les réglages avec
leurs valeurs par défaut et qui détient chaque permission —, et chaque question qui suit est une simple consultation.

C'est une bibliothèque PHP sur `psr/event-dispatcher`. Ce qu'un espace a choisi vit dans un dépôt de données derrière
une interface, en mémoire pour les tests et les scripts, et un codec l'écrit comme un seul document JSON versionné, lu
strictement, pour un dépôt qui le garde dans une seule colonne. La bibliothèque ne garde aucun état entre les appels et
s'exécute dans un worker. Qui est organisateur ou membre d'un espace, les pages et les tables de la base de données
relèvent de l'application ou d'un bundle.

## État

| Partie | État |
|---|---|
| Les définitions de modules — genres, dépendances, permissions avec rôles par défaut, réglages typés, onglets —, construites ou lues depuis la configuration | Implémenté et testé |
| Le registre, vérifié en bloc, avec l'ordre par défaut des onglets d'après les « avant » et les « après » | Implémenté et testé |
| L'activation, la désactivation, les réglages, l'ordre des onglets et les rôles de chaque permission, par espace, sous une version, avec des événements | Implémenté et testé |
| La vue d'un espace : modules actifs, onglets, réglages avec valeurs par défaut, permissions | Implémenté et testé |
| Le dépôt en mémoire et le codec JSON, avec deux cibles de fuzz et un banc d'essai | Implémenté et testé |
| Un bundle Symfony : modules déclarés par des services étiquetés, un dépôt Doctrine, la page d'administration d'un espace | Non écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la construction du service. |
| [Modules](doc/fr/modules.md) | Déclarer un module, ses permissions, ses réglages et son onglet, le format de configuration, les vérifications du registre. |
| [Espaces](doc/fr/spaces.md) | L'activation et la désactivation, les réglages, les onglets, les rôles, la vue, les versions et les événements, la conservation d'un espace. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, les événements et les arguments qu'une application choisit ou remplace. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, les cibles de fuzz et le banc d'essai, et comment tester du code qui lit des espaces. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/spaces
```

```php
use Phil\Spaces\InMemorySpaceStore;
use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\Permission;
use Phil\Spaces\SettingDefinition;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\Spaces;
use Phil\Spaces\Tab;

$spaces = new Spaces(new ModuleRegistry([
    new ModuleDefinition('members', 'Members', tab: new Tab('space_members', 'Members')),
    new ModuleDefinition(
        'forum',
        'Forum',
        kinds: ['group'],
        requires: ['members'],
        permissions: [new Permission('forum.post', ['member', 'organizer'])],
        settings: [SettingDefinition::boolean('slow_mode', false)],
        tab: new Tab('space_forum', 'Forum', before: ['members']),
    ),
]), new InMemorySpaceStore());

$club = new SpaceRef('group', 'chess-club');
$spaces->enable($club, 'members');
$spaces->enable($club, 'forum', ['slow_mode' => true]);

$view = $spaces->view($club);
$view->tabs();                           // forum, then members
$view->allows(['member'], 'forum.post'); // true
$view->setting('forum', 'slow_mode');    // true
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
