<!-- phil-dev source-sha256=fdb354bab2ca416f5c7817dcb26618e58d94201cc31f246534d6d6e64bcb63ea -->
# Bench

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/bench/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/bench)

**Sachez à quelle vitesse tourne vraiment votre code PHP : bancs d'essai déclarés par des attributs natifs, un processus
par mesure, échauffement, mémoire de pointe, essais instables repris.**

phil/bench est une bibliothèque PHP, avec la commande `phil-bench`. Elle ne lit aucune annotation et n'exige aucun
analyseur d'annotations : tout ce qu'un banc dit de lui-même est un attribut PHP.

## État

| Partie | État |
|---|---|
| La découverte des fichiers `*Bench.php`, et les attributs | Implémenté |
| Un processus PHP par itération, échauffement, `hrtime()`, mémoire de pointe | Implémenté |
| Mode, écart relatif, nouvelle série quand la première est instable | Implémenté |
| La commande `phil-bench run` | Implémenté |
| Une référence par machine, comparée par le test de Mann-Whitney | Implémenté |
| Tableaux, JSON | Implémenté |
| Requêtes SQL, mode *worker* à plusieurs locataires, budgets dans PHPUnit | Implémenté |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Bancs d'essai](doc/fr/benchmarks.md) | Écrire un banc, ses attributs, comment il est mesuré, ce que disent les nombres, la référence et les budgets. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, et les serveurs que lisent ses tests d'intégration. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require --dev phil/bench
```

```php
<?php

declare(strict_types=1);

namespace App\Tests\Benchmark;

use App\Slugger;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\ParamProviders;
use Phil\Bench\Attribute\Revs;

final class SluggerBench
{
    #[Revs(1000)]
    #[Iterations(5)]
    #[ParamProviders('titles')]
    public function benchSlug(array $parameters): void
    {
        new Slugger()->slug($parameters['title']);
    }

    public static function titles(): iterable
    {
        yield 'short' => ['title' => 'A title'];
        yield 'long' => ['title' => str_repeat('A long title ', 50)];
    }
}
```

```sh
vendor/bin/phil-bench run tests
```

```text
+-----------+-------+------+- App\Tests\Benchmark\SluggerBench ----+
| Subject   | Set   | Revs | Its | Memory    | Mode      | Deviation |
+-----------+-------+------+-----+-----------+-----------+-----------+
| benchSlug | short | 1000 | 5   | 624.6 KiB | 1.204 µs  | ±1.1 %    |
| benchSlug | long  | 1000 | 5   | 645.1 KiB | 18.350 µs | ±0.8 %    |
+-----------+-------+------+-----+-----------+-----------+-----------+
```

Chaque ligne donne la mémoire de pointe, le mode du temps d'un appel, et l'écart relatif des itérations. `--baseline` les
garde, et `--compare` dit ce qui est devenu plus lent depuis.

## Prérequis

PHP 8.5 ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
