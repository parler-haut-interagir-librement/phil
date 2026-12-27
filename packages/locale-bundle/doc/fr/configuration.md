<!-- phil-dev source-sha256=2283145d824ea5c5208d5d572851b76cf4416bcbe09bcacb40f466f163765b4c -->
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
montrent les [points d'extension](extension-points.md). Quand deux fichiers donnent `sources`, le dernier remplace l'autre ;
il en va de même pour `formats`.

## Les replis

`fallbacks` ne change pas la langue d'une page : il dit à un paquet qui lit du contenu traduit quoi montrer quand un texte
manque. Ils sont offerts par le service `Phil\LocaleDimensions\DeclaredLocales`. Le traducteur de Symfony garde sa propre
liste, `framework.translator.fallbacks`.
