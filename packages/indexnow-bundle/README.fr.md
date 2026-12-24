<!-- phil-dev source-sha256=8aae5dc288d32087629e1d333c6992a3b6d68e1ebf54dd44ba969d7bcbd261df -->
# phil/indexnow-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/indexnow-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/indexnow-bundle)

**Prévenez aussitôt les moteurs de recherche quand une page passe en ligne ou hors ligne, dans Symfony : le fichier de
clé IndexNow servi, les adresses envoyées après la réponse.**

phil/indexnow-bundle dit aux moteurs de recherche, par IndexNow, quelles pages d'une application Symfony sont en
ligne, ont changé ou ont été retirées. Il branche `phil/indexnow` dans l'application :

- Les **sites** et leurs clés viennent de la configuration, chaque clé des secrets.
- Le **fichier de clé** que chaque moteur lit pour vérifier le site est servi à `/{key}.txt`, ou à l'adresse de
  `key_location`, en `text/plain` ; toute autre clé, tout autre hôte ou chemin répond 404.
- Chaque `PagePublished` et `PageRetired` de `phil/publishing` **met en file** son adresse canonique, quand la page
  est indexable et que son hôte est déclaré.
- La file est **envoyée une fois le travail fini** : après l'envoi de la réponse (`kernel.terminate`), après une
  commande de console, et après chaque message qu'un travailleur Messenger traite. Un visiteur n'attend jamais
  IndexNow, et une rafale de pages publiées par une requête fait un envoi par hôte. Un point d'accès occupé ou
  injoignable est redemandé une minute plus tard, puis de moins en moins souvent.

Servez-vous-en dans un site dont les pages sont publiées par `phil/publishing` et qui veut que Bing, Yandex, Seznam ou
Naver les explorent aussitôt. La bibliothèque seule convient à une application sans Symfony.

**Ce qu'il ne fait pas** : aucun envoi à Google, qui ne lit pas IndexNow ; aucune file gardée d'un processus à
l'autre : une adresse que le point d'accès a refusée pour l'instant attend un envoi suivant du même processus.

## État

| Partie | État |
|---|---|
| `PhilIndexnowBundle` et sa configuration `phil_indexnow` | Implémenté et testé |
| `KeyFileController` et `config/routes.php` : le fichier de clé | Implémenté et testé |
| L'écouteur de `PagePublished` et `PageRetired` | Implémenté et testé |
| `FlushIndexNow` : l'envoi après la réponse, une commande ou un message, de plus en plus espacé après un échec | Implémenté et testé |
| La recette Flex | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la clé et la route. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les événements écoutés, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et tester une application qui publie des pages. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\IndexnowBundle\PhilIndexnowBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_indexnow.yaml
phil_indexnow:
    sites:
        - { host: example.org, key: '%env(INDEXNOW_KEY)%' }
```

```yaml
# config/routes/phil_indexnow.yaml
phil_indexnow:
    resource: '@PhilIndexnowBundle/config/routes.php'
```

```sh
php -r 'echo bin2hex(random_bytes(16)), PHP_EOL;'
php bin/console secrets:set INDEXNOW_KEY
```

## Prérequis

PHP 8.5 ou une version plus récente, Symfony 8.2.2 ou plus récent, `phil/indexnow`, `phil/publishing` et `phil/url` ;
un client HTTP comme `symfony/http-client` pour envoyer.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
