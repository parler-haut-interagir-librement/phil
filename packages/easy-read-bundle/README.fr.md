<!-- phil-dev source-sha256=88e1a7f800ee8cc637d7566c404bc10d8fb725b6f5f0c5ec31e145fd089244d8 -->
# phil/easy-read-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/easy-read-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/easy-read-bundle)

**phil/easy-read dans Symfony : des versions gardées dans Doctrine, des formulaires pour les écrire et les relire, et
la version validée affichée à côté de sa source dans Twig.**

phil/easy-read-bundle apporte les versions en langage clair et en facile à lire de `phil/easy-read` dans une
application Symfony :

- le service `EasyRead`, avec les règles de son vérificateur, leurs limites et les approbations de lecteurs qu'exige
  une version en facile à lire réglées dans la configuration ; la voix passive reste hors des règles par défaut,
  puisqu'elle trouve aussi les verbes de mouvement qui prennent « être » ;
- les versions et leurs relectures dans deux tables de Doctrine DBAL, qui gardent **une seule version validée par
  contenu, niveau et langue** sous un index unique, quel que soit le processus qui l'enregistre ;
- quatre formulaires : le brouillon, avec son public et les obstacles entre ces lecteurs et la source, la révision,
  les justifications de ce que les règles trouvent encore, et la relecture ;
- `phil_easy_read_current()` et le gabarit `@PhilEasyRead/version.html.twig`, qui montrent la version validée à côté
  de sa source, dans sa langue, avec le logo du facile à lire seulement là où la version peut le porter ;
- l'export et l'effacement de `phil/privacy-bundle`, qui retirent le nom d'un membre des versions et gardent le texte.

La bibliothèque seule convient à une application sans Symfony.

## État

| Partie | État |
|---|---|
| `PhilEasyReadBundle` et sa configuration `phil_easy_read` : règles, limites, approbations de lecteurs, langues | Implémenté et testé |
| Magasin Doctrine : deux tables, une seule version validée par contenu, niveau et langue, sur MySQL, PostgreSQL et SQLite | Implémenté et testé |
| Formulaires du brouillon, de la révision, des justifications et de la relecture, avec les bornes de la bibliothèque sur chaque champ | Implémenté et testé |
| La version validée à côté de sa source dans Twig, son logo, chaque mot traduit en anglais et en français | Implémenté et testé |
| Export et effacement de `phil/privacy-bundle` | Implémenté et testé |
| Recette Flex | Implémenté et testé |
| Brouillons par `phil/ai-bundle`, déclarés par `phil/creation-disclosure` | Pas écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les tables et les paquets facultatifs. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Écrire et montrer les versions](doc/fr/usage.md) | Les formulaires dans un contrôleur, la version à côté de sa source, les données d'un membre. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les règles à ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, les serveurs que lisent ses tests d'intégration, et le test du code qui emploie les versions. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```sh
composer require phil/easy-read-bundle
bin/console doctrine:migrations:diff
```

```twig
{% set easy = phil_easy_read_current('page', page.id, 'easy-read', app.request.locale, page.revision) %}
{% if easy is not null %}
    {{ include('@PhilEasyRead/version.html.twig', {version: easy}) }}
{% endif %}
```

## Prérequis

PHP 8.5 ou une version plus récente, Symfony 8.2.2 ou une version plus récente et Doctrine DBAL 4.6 ou une version plus
récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
