<!-- phil-dev source-sha256=9b50ea01b88a1cd4aa8f6bb7d232294ba48db008634ed3f0a2d3c1b673876cc4 -->
# phil/secrets-rotation-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/secrets-rotation-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/secrets-rotation-bundle)

**Branche phil/secrets-rotation dans Symfony : l'inventaire des secrets en configuration, des anneaux de clés gardés
dans des fichiers, une avance quotidienne sur le Scheduler, des commandes de rotation et de compromission, et KeyRings
pour les bundles qui signent.**

Chaque secret de l'application — la clé des témoins signés, des liens signés, des webhooks, des recherches par
empreinte — est déclaré une fois sous `phil_secrets_rotation.secrets` : quand ses clés précédentes se retirent, à
quelle fréquence il tourne, combien de temps une nouvelle clé prend pour atteindre chaque instance, ce qu'une rotation
brise. Le bundle en construit l'`Inventory` et le `Rotator` de la bibliothèque, et garde chaque **anneau de clés** dans
un fichier lisible par son seul propriétaire, ou dans un magasin propre à l'application.

`KeyRings` donne aux services qui signent les **matériaux** d'un secret : la clé courante d'abord, qui signe, puis la
clé préparée et les précédentes, qui vérifient encore. Il lit le magasin à chaque appel, pour qu'un processus de longue
durée voie une rotation sans redémarrer, et n'écrit jamais : un anneau est initialisé par
`phil:secrets-rotation:advance`.

Avec `symfony/scheduler`, le calendrier `phil_secrets_rotation` franchit une fois par jour chaque étape due : les
anneaux initialisés, une rotation créée dès qu'une clé dépasse son âge maximal, préparée, testée et promue une fois son
délai passé, les clés précédentes retirées. `phil:secrets-rotation:rotate` fait tourner un secret tout de suite, étape
par étape quand une clé doit être posée par une personne ; `phil:secrets-rotation:compromise` remplace sur-le-champ une
clé qui a fui ; `status` donne l'âge de chaque secret et échoue quand une rotation est en retard. Aucun matériau de clé
n'atteint la configuration, le conteneur, la console ni les journaux.

## État

| Partie | État |
|---|---|
| L'inventaire en configuration : retrait, âge maximal, propagation, générateur, impact, pose, testeurs, rechiffrement | Implémenté et testé |
| Des anneaux de clés dans les fichiers d'un dossier créé pour son seul propriétaire, ou dans un magasin propre à l'application | Implémenté et testé |
| `KeyRings` : les matériaux d'un secret, le courant d'abord | Implémenté et testé |
| Le calendrier quotidien `phil_secrets_rotation`, avec état, et son gestionnaire qui ne journalise aucun matériau | Implémenté et testé |
| Commandes : `advance`, `rotate` (avec `--step`), `compromise` (avec `--whole-ring`, `--all`), `status` | Implémenté et testé |
| Les anneaux de clés de `standard-webhooks-bundle` (`signing_key_ring`) | Implémenté et testé, dans ce bundle |
| Les anneaux de clés de `browser-security-bundle`, `spam-protection-bundle`, `doctrine-behaviours-bundle`, `api-keys-bundle`, `share-links-bundle` | Pas écrit |
| Un processeur de variables d'environnement, des testeurs pour les signataires de Symfony | Pas écrit |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, le premier secret, le calendrier. |
| [Configuration](doc/fr/configuration.md) | Chaque option, et les services que le bundle définit. |
| [Commandes](doc/fr/commands.md) | `advance`, `rotate`, `compromise` et `status`. |
| [Points d'extension](doc/fr/extension-points.md) | `KeyRings` pour un bundle qui signe, le magasin, les testeurs et le rechiffrement. |
| [Mise à niveau](doc/fr/upgrading.md) | Quoi changer d'une version à la suivante. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment tester du code qui lit un anneau de clés. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/secrets-rotation-bundle
```

```yaml
# config/packages/phil_secrets_rotation.yaml
phil_secrets_rotation:
    secrets:
        webhooks:
            retirement: after
            retirement_window: P7D
            max_age: P90D
            impact: 'Receivers that know only the old key refuse deliveries after seven days.'
```

```sh
bin/console phil:secrets-rotation:advance --init   # the first installation, once, by hand
bin/console phil:secrets-rotation:advance          # then at each deployment
```

```php
use Phil\SecretsRotationBundle\Application\KeyRings;

$materials = $keyRings->materials('webhooks'); // the current key first, then those that still verify
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-sodium`, Symfony 8.2. `symfony/console` pour les commandes,
`symfony/scheduler` pour l'avance quotidienne.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
