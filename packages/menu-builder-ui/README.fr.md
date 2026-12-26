<!-- phil-dev source-sha256=8de53a6829b0ff23b4fcd1947068ddbdbfc955e2260985b458024865a15c39b7 -->
# phil/menu-builder-ui

**Un éditeur pour les menus de phil/menu-bundle : éléments déplacés à la souris, au doigt ou au clavier, menant
seulement aux pages que votre application offre.**

phil/menu-builder-ui est une bibliothèque PHP pour une application Symfony qui utilise `phil/menu-bundle`. L'équipe du
site peut modifier les menus que vous choisissez ; les autres restent dans le code.

- **Sans souris aussi.** Un élément se déplace par quatre boutons, par les flèches du clavier sur sa poignée, ou en le
  glissant. Chaque déplacement est annoncé aux lecteurs d'écran, et le focus reste où il était. Sans JavaScript, les
  mêmes boutons fonctionnent.
- **Aucune adresse ne se tape.** Un élément mène à une destination offerte par votre application : une route, ou une
  adresse que vous avez écrite vous-même. Personne ne peut en publier une autre depuis l'éditeur.
- **Enregistré en entier.** Le menu tient en une ligne, écrite en une transaction. Le public le voit avant
  l'enregistrement ou après, jamais entre les deux. Quand deux personnes enregistrent en même temps, la deuxième est
  prévenue, et rien n'est écrasé.
- **Plat ou en arbre.** Le même éditeur fait un pied de page à un niveau et un en-tête qui en a jusqu'à cinq. Les
  boutons, le pointeur et le serveur vérifient tous le nombre de niveaux que vous fixez.
- **En plusieurs langues.** Chaque élément a un libellé dans chaque langue du site.

## État

Alpha : les noms et la configuration peuvent encore changer d'une version mineure à l'autre.

| Partie | État |
|---|---|
| Le plan d'un menu et ses déplacements | Fait |
| Les destinations | Fait |
| Le rangement avec Doctrine, les conflits, le menu par défaut | Fait |
| Les pages, le contrôleur Stimulus, les textes en anglais et en français | Fait |
| Les tests | PHP, Node.js et Chrome ; SQLite, MySQL et PostgreSQL |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, les services, les routes, les gabarits et les scripts. |
| [Menus](doc/fr/menus.md) | Déclarer un menu à modifier, son menu par défaut, ses langues, ce qui est affiché. |
| [Destinations](doc/fr/destinations.md) | Les endroits où un élément peut mener. |
| [Modifier un menu](doc/fr/editing.md) | La page, le clavier, qui peut modifier, les conflits et les limites. |
| [Rangement](doc/fr/storage.md) | La table, sa migration et les événements. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Lancer les tests, et tester vos destinations. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/menu-builder-ui
```

Une fois le paquet [installé](doc/fr/installation.md), déclarez un menu et les endroits où ses éléments peuvent mener :

```yaml
# config/services.yaml
services:
    app.menu.footer:
        class: Phil\MenuBuilderUi\Application\StoredMenu
        autowire: true
        autoconfigure: true
        arguments:
            $name: footer
            $title: 'Footer'
            $maxLevels: 1

    app.menu.destinations:
        class: Phil\MenuBuilderUi\Application\FixedDestinations
        autoconfigure: true
        arguments:
            $destinations:
                home: { title: 'Home', route: app_home }
                contact: { title: 'Contact', route: app_contact }
                mastodon: { title: 'Mastodon', url: 'https://social.example/@site', group: 'Elsewhere' }
```

Le menu s'affiche comme tout autre menu de `phil/menu-bundle`, et se modifie à la route `phil_menu_builder_ui_edit` :

```twig
{{ include('@PhilMenu/menu.html.twig', {menu: menu('footer')}) }}

<a href="{{ path('phil_menu_builder_ui_edit', {menu: 'footer'}) }}">Edit the footer</a>
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-intl` et `ext-mbstring`, `phil/menu-bundle`, Doctrine ORM, Twig et la
sécurité de Symfony.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
