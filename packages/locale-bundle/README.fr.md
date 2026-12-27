<!-- phil-dev source-sha256=d3a07cca11175fc670edc17922229c61b57610e96a443779b4c55bf62a757182 -->
# phil/locale-bundle

**La langue de chaque requête : des sources ordonnées, la langue servie la plus proche selon CLDR, et un sélecteur qui
garde la page.**

phil/locale-bundle est un bundle Symfony.

Un site en plusieurs langues doit décider, à chaque requête, dans laquelle répondre. L'adresse peut le dire, ou
l'hôte, le `ui_locales` d'une connexion, un choix fait plus tôt, le compte, le navigateur. Le bundle interroge ces
sources dans un ordre que vous écrivez dans la configuration, et garde la première qui nomme une langue servie par le
site.

La demande correspond rarement mot pour mot. Le bundle suit les langues parentes de CLDR : `fr-BE` reçoit `fr`, `es-MX`
reçoit `es`, et `zh-TW`, écrit en caractères traditionnels, ne reçoit jamais `zh`. Une variante régionale n'en remplace
jamais une autre sans que vous le disiez : `pt-BR` ne reçoit pas `pt_PT` par accident.

La langue des textes n'est pas celle des dates. Un site traduit une seule fois en français peut écrire ses dates et ses
prix comme au Canada, en France ou en Belgique, selon la région du visiteur.

Le sélecteur mène à la même page dans l'autre langue, avec sa requête, sur l'hôte de cette langue quand chacune a le sien.
Il ne devine rien d'après une adresse IP, et ne redirige jamais de lui-même : un visiteur qui demande une langue que le
site n'a pas se voit offrir celles qu'il a.

## État

| Partie | État |
|---|---|
| Les sources dans l'ordre de la configuration : route, hôte, `ui_locales`, choix, compte, navigateur | Fait |
| La langue servie la plus proche, par les langues parentes et les écritures de CLDR | Fait |
| La langue des dates et des nombres, distincte de celle des textes | Fait |
| Le sélecteur et les adresses de la page dans chaque langue | Fait |
| L'offre d'une langue au visiteur dont la sienne n'est pas servie | Fait |
| Le `hreflang` des versions d'une page, `x-default` compris | Fait |
| Le choix, gardé dans un témoin et sur le compte | Fait |
| Les demandes d'accès et d'effacement, par `phil/privacy-bundle` | Fait |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, table et route. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Utilisation](doc/fr/usage.md) | Comment une langue est trouvée, les dates et les nombres, le sélecteur, les caches, ce qui est gardé d'un visiteur. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports à implémenter, l'événement, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Comment le bundle est testé, et comment tester une application. |
| [Référence](doc/fr/reference.md) | Chaque classe et service du bundle. |

## Démarrage rapide

```yaml
# config/packages/phil_locale.yaml
phil_locale:
    locales:
        fr: { formats: [fr_CA, fr_FR] }
        en: { formats: [en_CA, en_US] }
```

```twig
<html lang="{{ phil_language_tag() }}">
    <head>
        {{ phil_locale_alternates() }}
    </head>
    <body>
        {{ phil_locale_offer() }}
        {{ phil_locale_switcher() }}
    </body>
</html>
```

## Prérequis

PHP 8.5 ou plus récent avec `ext-intl` et `ext-mbstring`, et Symfony 8.2.2 ou plus récent. Le sélecteur est dessiné
avec trois recettes de `phil/ux-kit-bundle`. Doctrine ORM, symfony/security-bundle et `phil/privacy-bundle` sont
facultatifs : chaque partie est branchée quand son paquet est installé.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md)
et le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
