<!-- phil-dev source-sha256=bf38b79fdfcd40c4edbdf4588598a522d7a4f2a3acdbbe4307c437ece84bd7c9 -->
# phil/spaces-bundle

**Des pages où chaque groupe, organisation ou cours de votre site Symfony active ses propres modules, les règle et choisit qui peut s'en servir.**

phil/spaces-bundle est un bundle Symfony, sur [phil/spaces](https://github.com/parler-haut-interagir-librement/spaces).

**Écrit plus loin que ses tests.** Le code est complet pour sa première version ; ses tests restent à écrire, et son API
peut changer avant sa publication.

Un groupe veut un forum, un autre seulement ses rencontres. phil/spaces tient les règles : les modules, leurs
dépendances, leurs réglages, leurs onglets et leurs permissions. Ce bundle les branche dans Symfony. Vous déclarez un
module en service ou dans la configuration, ce que chaque espace a choisi est gardé dans Doctrine, et une page demande
`is_granted('forum.post', space)`.

Les personnes qui gèrent un espace ont des pages pour activer et désactiver les modules, les régler, ordonner leurs
onglets et choisir les rôles qui ont chaque permission. Ces pages fonctionnent sans script et refusent quiconque ne gère
pas cet espace précis.

Le bundle ne garde aucun membre : votre application dit quels espaces existent et qui y a quel rôle.

## État

| Partie | État |
|---|---|
| Le registre, depuis les services et la configuration | Écrit, pas encore testé |
| Le magasin Doctrine, qui refuse les changements simultanés | Écrit, pas encore testé |
| Les permissions des modules dans Symfony Security | Écrit, pas encore testé |
| Les pages des modules, réglages, permissions et onglets | Écrit, pas encore testé |
| Les fonctions Twig et le gabarit des onglets | Écrit, pas encore testé |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, table, sortes d'espace et routes. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec sa valeur par défaut. |
| [Utilisation](doc/fr/usage.md) | Les modules, les permissions, les pages, les onglets, et un espace supprimé. |
| [Points d'extension](doc/fr/extension-points.md) | Ce que l'application fournit ou remplace, les événements, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | L'état des tests du bundle, et comment tester une application. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```yaml
# config/packages/phil_spaces.yaml
phil_spaces:
    modules:
        - name: forum
          label: Forum
          kinds: [group]
          permissions: { forum.read: [member, organizer], forum.post: [member, organizer] }
          settings: { posts_per_page: { type: integer, default: 20, min: 5, max: 100 } }
          tab: { route: app_group_forum, label: Forum }
```

```php
$space = new SpaceRef('group', $group->id());
$spaces->enable($space, 'forum');

$this->denyAccessUnlessGranted('forum.post', $space);
$perPage = $spaces->view($space)->setting('forum', 'posts_per_page');
```

Le droit demande un service qui décrit la sorte `group` : voir [Installation](doc/fr/installation.md).

## Prérequis

PHP 8.5 ou plus récent, Symfony 8.2 ou plus récent et Doctrine ORM 3.8 ou plus récent.

## Contribuer

Les contributions sont les bienvenues dans le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md) et
le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans une issue publique.

## Licence

MIT, © Philippe Gamache, faisant affaire sous le nom Le Gnome Archiviste ; un projet Parler Haut Interagir Librement.
Voir [LICENSE](LICENSE).
