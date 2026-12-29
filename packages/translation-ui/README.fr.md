<!-- phil-dev source-sha256=970b3a2d36225cf83daaf5ca91ffef078b6976944ab1b04100b32b0bd00c6dec -->
# phil/translation-ui

**Une interface pour traduire le contenu et les messages d'un site, et pour relire les traductions d'un contenu langue
par langue.**

phil/translation-ui est une bibliothèque PHP qui ajoute des pages à une application avec `phil/translation-bundle`, qui
range les traductions. Les contenus du site et ses messages se traduisent au même endroit, et depuis les pages du site
lui-même.

**Écrit et testé, pas encore sorti.**

## État

| Partie | État |
|---|---|
| Un contenu avec ses langues côte à côte, une page par texte, l'aperçu avec le texte surligné | Écrit et testé |
| La file de relecture de chaque langue, avec les textes lus dans une autre langue et ceux restés identiques à la source | Écrit et testé |
| Le rapport avant publication, langue par langue | Écrit et testé |
| Les messages du site, lus et écrits dans leurs fichiers de catalogue, avec un aperçu des pluriels | Écrit et testé |
| Les liens vers les traductions dans les pages du site | Écrit et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, les services, les routes et les styles. |
| [Contenus](doc/fr/contents.md) | Vos contenus, les pages, la file de relecture et le rapport avant publication. |
| [Messages](doc/fr/messages.md) | Les fichiers des catalogues, à l'aller et au retour, et les pluriels. |
| [Traduire depuis le site](doc/fr/site.md) | Les liens dans les pages publiques, et leurs limites. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, et quoi tester dans une application. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/translation-ui
```

## Prérequis

PHP 8.5 ou une version plus récente, `phil/translation-bundle` 0.3.1, Twig et les recettes de
`phil/ux-kit-bundle`. Voir [Installation](doc/fr/installation.md).

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
