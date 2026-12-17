<!-- phil-dev source-sha256=c93692380bc54cb219879618ccd377207c828f05611bd631ba5d4816fc0dc2ff -->
# phil/milestones

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/milestones/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/milestones)

**Débloquez les jalons d'un but à mesure que son compteur grandit, et ne fabriquez un article que si assez de commandes
arrivent avant une échéance.**

phil/milestones est une bibliothèque PHP simple pour les buts collectifs : les objectifs bonis d'une collecte de fonds,
les inscriptions qui ouvrent une deuxième session, les heures qu'une cohorte apprend ensemble, les récompenses de chaque
jour d'une campagne. Un but compte une seule chose et porte des jalons à des seuils de ce compte ; la bibliothèque dit
quels jalons le compteur atteint, les débloque et indique ce que la page doit montrer. L'application garde le compteur,
les titres et les récompenses des jalons, et les déblocages conservés.

- **Quatre compteurs** : un montant dans la plus petite unité de sa devise, un nombre de personnes, le jour du but
  calculé depuis son début dans le fuseau horaire du début, ou une valeur qu'un administrateur saisit.
- **Débloqués d'eux-mêmes ou par un administrateur** : un jalon automatique se débloque dès que le compteur l'atteint ;
  un autre attend dans une liste l'approbation d'un administrateur, et un administrateur peut débloquer n'importe quel
  jalon d'avance.
- **Jamais débloqués deux fois** : le premier instant est gardé, un compteur qui baisse après un remboursement ne
  reverrouille rien, et chaque déblocage donne un événement `MilestoneUnlocked`, avec des identifiants seulement, que
  l'application annonce ou récompense.
- **Publiés ou cachés** : un jalon caché est une surprise, hors de ce que voit le public et du prochain jalon jusqu'à
  son déblocage.
- **Des récompenses qui durent ou finissent avec le but** : une fois le but fermé, plus rien ne se débloque ; une
  récompense gardée, comme une annonce ou un chapitre ajouté, reste, et une récompense qui dure jusqu'à la fermeture,
  comme un rabais, prend fin.
- **Le prochain jalon** : ce qu'il manque encore au compteur et la distance parcourue, de 0 à 99 %.
- **Des seuils de production** : un article fabriqué seulement si assez de commandes arrivent avant une échéance est
  ouvert, confirmé ou annulé.
- **Des déblocages conservés qui échouent bruyamment** : un court texte JSON dans une limite de taille ; un texte
  endommagé est refusé plutôt que lu comme moins de déblocages, ce qui les annoncerait de nouveau.
- **Sûre en mode worker** : chaque type est une valeur immuable, si bien qu'un seul worker de longue durée sert un
  nombre quelconque de buts.

## État

| Partie | État |
|---|---|
| Jalons, buts et les quatre compteurs | Implémenté et testé |
| Avancer, débloquer par l'administration, événements | Implémenté et testé |
| Progression : atteints, en attente d'approbation, visibles, prochain, récompenses | Implémenté et testé |
| Déblocages conservés et fermeture | Implémenté et testé, fuzzé |
| Seuils de production | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, un premier but. |
| [Buts et jalons](doc/fr/goals.md) | Compteurs, seuils, déblocage, visibilité et durée des récompenses. |
| [Déblocages](doc/fr/unlocks.md) | Faire avancer le compteur, le déblocage d'un administrateur, les événements, la fermeture et la conservation. |
| [Progression](doc/fr/progress.md) | Ce que montre la page d'un but : atteints, en attente d'approbation, visibles, prochain et récompenses. |
| [Seuils de production](doc/fr/production.md) | Un article fabriqué seulement si assez de commandes arrivent avant une échéance. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et ce qui est stable. |
| [Tests](doc/fr/testing.md) | Les tests, la cible de fuzz et le banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/milestones
```

```php
use Phil\Milestones\CounterKind;
use Phil\Milestones\Goal;
use Phil\Milestones\Milestone;
use Phil\Milestones\Unlock;
use Phil\Milestones\Unlocks;

$goal = new Goal('spring-drive', CounterKind::Amount, [
    new Milestone('new-chapter', 500_000),                          // 5,000.00 in cents
    new Milestone('second-cohort', 1_000_000, Unlock::ByAdministration),
]);

$advance = $goal->advance($totalInCents, Unlocks::fromString($row->unlocks), $clock->now());

if ($advance->changed()) {
    $row->unlocks = $advance->unlocks->toString();

    foreach ($advance->events as $event) {
        $dispatcher->dispatch($event);
    }
}

$progress = $goal->progress($totalInCents, $advance->unlocks);
$progress->next();             // the next milestone to show
$progress->percentToNext();    // how far the counter is towards it
```

## Prérequis

PHP 8.5 ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et le
[code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la [politique
de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
