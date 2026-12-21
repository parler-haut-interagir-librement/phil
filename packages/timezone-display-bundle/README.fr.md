<!-- phil-dev source-sha256=a062fe898fe396e83255e09a31490dc800ef66ab7a5268da4ae54d3fc2b180d1 -->
# phil/timezone-display-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/timezone-display-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/timezone-display-bundle)

**Montrez à chaque visiteur une heure dans son propre fuseau avec Symfony : des fonctions Twig pour l'élément
`<time>`, le fuseau du navigateur proposé par un formulaire, le fuseau du compte gardé dans Doctrine.**

phil/timezone-display-bundle apporte `phil/timezone-display` dans une application Symfony. Un gabarit écrit
`{{ phil_local_time(message.postedAt) }}` ou `{{ phil_event_time(game.startsAt, game.venueZone) }}` : le serveur écrit
l'heure dans le fuseau qu'il connaît — celui du compte, sinon celui de l'événement, sinon celui du site — dans un
élément `<time>`, et le contrôleur Stimulus de la bibliothèque la réécrit dans le fuseau du navigateur. Pour un
événement tenu dans un lieu, l'heure du lieu reste et celle du visiteur s'ajoute à côté quand elle diffère :
« 19 h HNE à Toronto, 1 h UTC+1 chez vous ».

Un compte sans fuseau voit `{{ phil_time_zone_offer() }}` : un formulaire, caché jusqu'à ce que le navigateur y inscrive
son fuseau, qui demande s'il faut le garder. Rien n'atteint le serveur avant la réponse du visiteur ; « oui » enregistre
le fuseau sur le compte, « non » est retenu pour ne plus lui demander. Le fuseau n'est jamais deviné d'après une
adresse IP.

Les fuseaux des comptes vivent dans une table Doctrine DBAL, ajoutée au schéma que génère l'ORM, ou dans le magasin
propre à l'application. Avec phil/privacy-bundle installé, le fuseau d'un compte répond à sa demande d'accès, et son
effacement le supprime.

Aucun service ne garde d'état d'une requête à l'autre, et chacun tourne dans un worker.

## État

| Partie | État |
|---|---|
| `PhilTimezoneDisplayBundle` et sa configuration `phil_timezone_display` | Implémenté et testé |
| Les fonctions Twig `phil_local_time`, `phil_event_time`, `phil_displayed_time` et `phil_time_zone` | Implémenté et testé |
| La proposition du fuseau du navigateur : `phil_time_zone_offer()`, son formulaire et sa réponse derrière un jeton CSRF | Implémenté et testé |
| Le fuseau du compte : celui de l'utilisateur Symfony, lu une fois par requête, dans une table Doctrine DBAL ou le magasin de l'application | Implémenté et testé |
| Export et effacement du fuseau d'un compte par phil/privacy-bundle | Implémenté et testé |
| La recette Flex : le bundle, sa configuration, sa route | Implémenté et testé |
| Le magasin sur MySQL 8.4 et PostgreSQL 17 | Implémenté et testé |
| Un champ des réglages du compte pour changer de fuseau après la proposition | Prévu |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, la table, la route et les contrôleurs Stimulus. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Utilisation](doc/fr/usage.md) | Les fonctions Twig, la proposition et sa réponse, le fuseau du compte. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et les serveurs que lisent ses tests d'intégration. |
| [Référence](doc/fr/reference.md) | Chaque classe et service du bundle. |

## Démarrage rapide

```sh
composer require phil/timezone-display-bundle
```

La recette Flex enregistre le bundle, écrit `config/packages/phil_timezone_display.yaml` et monte la réponse à la
proposition sous `/time-zone`. Indiquez le fuseau du site :

```yaml
# config/packages/phil_timezone_display.yaml
phil_timezone_display:
    site_time_zone: America/Toronto
```

Puis, dans un gabarit :

```twig
<p>Posted {{ phil_local_time(message.postedAt) }}</p>
<p>Starts {{ phil_event_time(game.startsAt, 'America/Toronto') }}</p>
{{ phil_time_zone_offer() }}
```

## Prérequis

PHP 8.5 ou plus récent, avec l'extension `intl`, Symfony 8.2.2 ou plus récent, Twig 3.32.1 ou plus récent et Doctrine
DBAL 4.6 ou plus récent. Les gabarits ont besoin du traducteur de FrameworkBundle, et la proposition de sa protection
CSRF. symfony/security-bundle nomme le compte ; sans lui, chaque visiteur voit le fuseau du site ou de l'événement.
doctrine/orm et phil/privacy-bundle sont facultatifs : chaque partie est branchée quand son paquet est installé.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md)
et le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
