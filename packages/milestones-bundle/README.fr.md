<!-- phil-dev source-sha256=4940281bb2dce9d216522e933058992dcc67b9f71e14f7acaacc5daa442d1f13 -->
# phil/milestones-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/milestones-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/milestones-bundle)

**Montrez à vos soutiens où en est un objectif et débloquez ses paliers une seule fois, comptés à partir de vos
événements Symfony : Doctrine sous verrou, Messenger, barre Twig.**

phil/milestones-bundle apporte les objectifs de [`phil/milestones`](https://packagist.org/packages/phil/milestones) à
une application Symfony. Un objectif compte un montant, des personnes, les jours depuis son début ou une valeur saisie
à la main ; ses paliers se débloquent seuls quand le compteur les atteint, ou par l'administration. Le bundle garde le
compteur et les déblocages de chaque objectif dans une seule rangée de la base, les change sous le verrou de cette
rangée, pour que deux comptes simultanés comptent tous deux et qu'un palier se débloque une fois, et envoie un
événement par déblocage. La librairie seule convient à une application sans Symfony.

## Fonctionnalités

- Des objectifs définis dans la configuration, vérifiés à la construction du conteneur : un objectif mal défini
  n'atteint jamais une requête.
- Les événements de l'application comptés vers les objectifs par la seule configuration, chacun d'un pas fixe ou de ce
  que l'événement dit par `CountsTowardGoalsInterface` (le montant d'une commande, un remboursement retiré).
- Un message Messenger, `CountTowardGoal`, qui ne porte que l'identifiant de l'objectif et le compte, pour compter
  depuis un worker.
- `add()`, `set()`, `unlock()`, `revoke()`, `close()` et `refresh()` sur le service `Milestones`, chacun sous le
  verrou de l'objectif ; les événements `MilestoneUnlocked`, `MilestoneRevoked` et `GoalClosed` partent une fois le
  changement enregistré.
- Les objectifs qui comptent des jours lisent leur compteur à l'horloge ; `phil:milestones:advance` débloque les jours
  venus.
- Des commandes console pour afficher un objectif, régler son compteur, débloquer ou retirer un palier, et le fermer.
- Des fonctions Twig et un gabarit de barre de progression accessible, `<progress>` avec son libellé, que
  l'application surcharge.
- Aucune donnée personnelle : un objectif garde un compteur et des dates de déblocage, jamais qui a compté.

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation et table à créer. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Objectifs et comptes](doc/fr/goals.md) | Compter depuis les événements, les messages et le code ; déblocages, retraits, fermeture ; le verrou et les événements. |
| [Commandes console](doc/fr/commands.md) | Afficher, régler, débloquer, fermer et faire avancer les objectifs. |
| [Twig](doc/fr/twig.md) | Les fonctions et le gabarit de barre de progression. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests et le banc du bundle. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\MilestonesBundle\PhilMilestonesBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_milestones.yaml
phil_milestones:
    goals:
        members:
            counter: people
            milestones:
                - { id: first-hundred, threshold: 100, label: 'A hundred members' }
                - { id: bonus-chapter, threshold: 500, unlock: by_administration }
            count:
                - { event: App\Event\MemberJoined }
```

```twig
{{ milestones_bar('members', {title: 'Our members'}) }}
```

## Prérequis

PHP 8.5 ou une version plus récente, Symfony 8.2 ou une version plus récente, et Doctrine DBAL 4.6 ou une version plus
récente. Messenger et TwigBundle sont facultatifs.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
