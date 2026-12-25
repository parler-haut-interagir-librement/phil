<!-- phil-dev source-sha256=997a6718f2a5944ba2f988399f1137eb9487f8c41586e7e55e2ea0b7de138d69 -->
# phil/ideas-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/ideas-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/ideas-bundle)

**Recueillez les idées d'une communauté et dites ce que devient chacune : appuis avec un budget, statuts publics
avec une raison, doublons fusionnés, tri Hot, sondages.**

phil/ideas-bundle apporte une boîte à idées à une application Symfony. Les idées sont soumises à un **tableau** que
l'application nomme : un produit, un cours, un groupe. Les membres **appuient** les idées des autres, jamais les leurs
et jamais contre ; un tableau peut donner à chaque membre un **budget** d'appuis actifs à la fois, qu'une idée faite ou
refusée rend.

Les modérateurs donnent à chaque idée un **statut** public — ouverte, à l'étude, prévue, en cours, faite ou refusée —
et la raison qu'ils donnent devient sa **réponse officielle** ; une idée refusée dit toujours pourquoi. Une idée dont
les appuis atteignent le **seuil de réponse** du tableau est signalée une fois et listée jusqu'à ce qu'on y réponde.
Les **doublons** sont fusionnés dans l'idée qu'ils répètent : leurs appuis passent une fois par membre, et leur
adresse mène à cette idée.

Un tableau liste ses idées par **Hot** — les appuis atténués selon l'âge, par `phil/ranking` —, par nombre d'appuis,
par date ou par dernière activité, ainsi que sa **feuille de route**, les idées prévues et en cours. Avec
`phil/poll-bundle`, un modérateur ouvre une **consultation**, un choix parmi 2 à 20 idées soumis à un sondage, dont le
résultat est gardé une fois à sa clôture.

Chaque changement est envoyé comme événement PSR-14 qui ne porte que des identifiants. Chaque service ne garde aucun
état entre les requêtes et tourne dans un *worker*.

## État

| Partie | État |
|---|---|
| `PhilIdeasBundle` et sa configuration `phil_ideas` | Implémenté et testé |
| Les idées par tableau : soumises, révisées, supprimées, montrées à travers leurs fusions | Implémenté et testé |
| Les appuis, un par membre et par idée, jamais pour sa propre idée, avec un budget facultatif par tableau | Implémenté et testé |
| Les statuts publics, la raison d'un statut comme réponse officielle, les réponses seules, l'historique d'une idée | Implémenté et testé |
| Le seuil de réponse, signalé une fois, et les idées qui attendent une réponse | Implémenté et testé |
| Les doublons fusionnés, qui déplacent les appuis une fois par membre | Implémenté et testé |
| Les tris Hot, Top, New et Active, les filtres par statut et la feuille de route | Implémenté et testé |
| Les consultations par phil/poll-bundle, leur résultat gardé une fois | Implémenté et testé |
| Le magasin Doctrine ORM, et un magasin en mémoire pour les tests | Implémenté et testé |
| La commande `phil:ideas:maintain` : clés Hot, consultations échues | Implémenté et testé |
| L'oubli d'un membre effacé | Implémenté et testé |
| Les gabarits Twig d'un tableau, d'une idée et du bouton d'appui, en anglais et en français | Implémenté et testé |
| L'export et l'effacement d'un membre pour phil/privacy-bundle | Implémenté et testé |
| Les contrôleurs | Non écrit : l'application affiche les gabarits depuis ses propres contrôleurs |
| Les abonnés avisés de chaque statut par phil/follow-bundle et phil/notifications-bundle | Non écrit : écoutez les événements |
| Les doublons proposés par phil/duplicate-detector | Non écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les paquets facultatifs, les tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Utiliser les idées](doc/fr/ideas.md) | Les idées, les appuis et les budgets, les statuts et les réponses, le seuil, les fusions, les listes, les consultations, les événements, l'effacement. |
| [Gabarits](doc/fr/templates.md) | Les gabarits Twig d'un tableau, d'une idée et du bouton d'appui, leurs variables et leurs blocs. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les événements, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment tester le code qui utilise les idées. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```sh
composer require phil/ideas-bundle
```

```php
// config/bundles.php
Phil\IdeasBundle\PhilIdeasBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_ideas.yaml
phil_ideas:
    moderators: ['member-1']
    support_budget: 10
    response_threshold: 50
```

```php
use Phil\IdeasBundle\Domain\Enum\IdeaSort;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;

$idea = $ideas->submit('member-9', 'product', 'A dark theme for the editor', 'Easier on the eyes at night.');
$supports->support('member-4', $idea->id());
$statuses->change('member-1', $idea->id(), IdeaStatus::Planned, 'Coming in the spring release.');

$hot = $pages->list('product', IdeaSort::Hot);
$roadmap = $pages->roadmap('product');
$pressed = $supports->supportedAmong('member-4', array_map(fn ($idea) => $idea->id(), $hot));
```

## Prérequis

PHP 8.5 ou une version plus récente avec mbstring, Symfony 8.2 ou une version plus récente et Doctrine ORM 3.8 ou une
version plus récente. phil/poll-bundle et symfony/console sont facultatifs : les consultations sont branchées quand la
configuration les active, la commande quand la console est installée.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
