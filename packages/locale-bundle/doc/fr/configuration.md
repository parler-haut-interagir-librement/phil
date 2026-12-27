<!-- phil-dev source-sha256=027a94ab0cf9c954e807de9f5dba9114cb1953653352a48c78319267c3b810b4 -->
# Configuration

```yaml
# config/packages/phil_locale.yaml
phil_locale:
    default: fr
    locales:
        fr:
            formats: [fr_CA, fr_FR, fr_BE]
            fallbacks: [en]
        en:
            formats: [en_CA, en_US, en_GB]
        pt_PT:
            accepts: [pt]
            name: Português
    sources: [route, choice, account, accept_language]
    set_php_locale: true
    account_table: true
    entity_manager: ~
    x_default:
        home: start
    cookie:
        name: phil_locale
        lifetime_days: 365
        domain: ~
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `default` | la première langue | La langue d'un visiteur qui n'en a demandé aucune servie par le site. |
| `locales` | obligatoire | Les langues dans lesquelles le site est traduit, `fr` ou `fr_CA` ; une simple liste quand elles n'ont pas d'option. |
| `locales.*.formats` | la langue elle-même | Les langues dans lesquelles ses dates et ses nombres peuvent s'écrire, l'habituelle en premier, toutes de sa langue. |
| `locales.*.fallbacks` | `null` | Les langues servies lues tour à tour quand un contenu manque ; `null` pour les parentes que donne CLDR. |
| `locales.*.accepts` | `[]` | D'autres étiquettes de langue auxquelles elle répond. |
| `locales.*.host` | `null` | L'hôte qui la sert. Chaque langue en a un, ou aucune. Il peut venir d'une variable d'environnement. |
| `locales.*.name` | la langue, dans elle-même | Son nom dans le sélecteur. |
| `sources` | les six ci-dessous, dans cet ordre | Où lire la langue. |
| `set_php_locale` | `true` | Si la langue par défaut de PHP devient celle des dates et des nombres. |
| `account_table` | `true` | Si les langues des comptes vivent dans la table du bundle. |
| `entity_manager` | `null` | Le gestionnaire d'entités Doctrine de cette table ; celui par défaut quand elle vaut `null`. |
| `x_default` | `{}` | La route d'une adresse sans langue, par la route de la page qui en a une. |
| `cookie.name` | `phil_locale` | Le témoin qui garde un choix. |
| `cookie.lifetime_days` | `365` | Sa durée, 400 jours au plus, comme dans les navigateurs. |
| `cookie.domain` | `null` | Le domaine qui partage le choix avec ses sous-domaines ; l'hôte seul quand elle vaut `null`. |

## Les sources

| Nom | Ce qu'elle lit |
|---|---|
| `route` | Le `_locale` de la route. |
| `host` | L'hôte, comparé à `locales.*.host`. |
| `ui_locales` | Le paramètre de l'adresse qu'un client OpenID Connect envoie à une page de connexion : des étiquettes séparées par des espaces. |
| `choice` | Le témoin écrit par le sélecteur. |
| `account` | La langue gardée par le compte connecté. |
| `accept_language` | Les langues que demande le navigateur. |

Une source absente de la liste n'est jamais lue. Une autre entrée est l'identifiant d'un de vos services, comme le
montrent les [points d'extension](extension-points.md). Quand deux fichiers donnent `sources`, le dernier remplace
l'autre ; il en va de même pour `formats`.

## L'adresse sans langue

Un site dont les pages sont à `/fr` et à `/en` a souvent aussi une page à `/`, dans la langue du visiteur. `x_default:
{ home: start }` dit que la route `start` est l'adresse sans langue de la route `home` :

- les moteurs de recherche la reçoivent comme `x-default`, la version pour les langues que le site n'a pas ;
- sur cette page, le sélecteur mène à `/fr` et à `/en`, ce qui en fait la page où choisir une langue.

Chacune est une route à elle, pour une seule page. Les deux prennent les mêmes paramètres.

## Les replis

`fallbacks` ne change pas la langue d'une page : il dit à un paquet qui lit du contenu traduit quoi montrer quand un texte
manque. Ils sont offerts par le service `Phil\LocaleDimensions\DeclaredLocales`. Le traducteur de Symfony garde sa propre
liste, `framework.translator.fallbacks`.
