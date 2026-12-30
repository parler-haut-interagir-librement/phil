<!-- phil-dev source-sha256=c7bb9570e1f3bb68cf5c1f8d2eea1411471ad3d795e65df5a8712e496d5f29db -->
# phil/forum-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/forum-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/forum-bundle)

**Tenez des forums communautaires où les fils restent faciles à retrouver : sections imbriquées, fils à lien ou à
texte, tri Hot, mode lent, minuteries, limites des nouveaux comptes, fusions et scissions.**

phil/forum-bundle apporte des forums à une application Symfony. Les forums forment un **arbre** d'au plus huit
niveaux ; les modérateurs d'un forum modèrent les forums qui en dépendent. Un **fil** porte un lien, un texte ou les
deux, avec les étiquettes que son forum offre ; ses **réponses** gardent le message auquel elles répondent, si bien
qu'une conversation peut s'afficher imbriquée ou à plat. Les membres votent pour les fils et les réponses, jamais
contre ; un forum liste ses fils par dernière activité, par date, par nombre de votes ou par **Hot** — les votes
atténués selon l'âge, par `phil/ranking` — et les réponses d'un fil par date ou par la borne inférieure de Wilson de
leurs votes.

Les modérateurs épinglent, ferment et ouvrent, archivent, déplacent, masquent et montrent les fils, fixent un **mode
lent** sur un forum ou un fil, et règlent une **minuterie** qui ferme, ouvre, archive ou désépingle un fil plus tard.
Ils **fusionnent** un fil dans un autre et **scindent** des réponses vers un nouveau fil : chaque message garde son
identifiant, ses votes et le message auquel il répond, si bien que les anciennes adresses y mènent toujours. Un forum
archive ses fils après le nombre de jours sans activité qu'il fixe.

Les **nouveaux comptes** lancent moins de fils et de réponses par jour et ne publient aucun lien tant que
l'application n'en décide pas autrement — par `phil/trust-levels` ou par son propre service. Avec
`phil/user-blocks`, un membre qui en bloque un autre ne reçoit aucune réponse de lui. Avec
`phil/moderation-bundle`, les signalements sur les fils et les réponses vont à sa file d'attente et ses décisions les
masquent, les montrent ou les suppriment.

Une **marque de lecture** par membre et par fil dit ce qui est nouveau depuis la dernière visite, sans suivre chaque
message. Chaque changement est envoyé comme événement PSR-14 qui ne porte que des identifiants. Chaque service ne garde
aucun état entre les requêtes et s'exécute dans un worker.

## État

| Partie | État |
|---|---|
| `PhilForumBundle` et sa configuration `phil_forum` | Implémenté et testé |
| L'arbre des forums, leurs étiquettes, le mode lent et le délai d'archivage | Implémenté et testé |
| Des fils portant un lien, un texte ou les deux ; des réponses qui gardent le message auquel elles répondent | Implémenté et testé |
| Les votes, les tris Latest, New, Top et Hot, les réponses triées par date ou par votes | Implémenté et testé |
| Modération : épingler, fermer, ouvrir, archiver, déplacer, masquer, montrer, mode lent, minuteries | Implémenté et testé |
| Des fusions et des scissions qui gardent identifiants, votes et réponses | Implémenté et testé |
| Marques de lecture : fils non lus, nombre de non-lus, première réponse non lue | Implémenté et testé |
| Limites des nouveaux comptes, par niveau de confiance ou par le service de l'application | Implémenté et testé |
| Réponses refusées entre membres qui se bloquent, par phil/user-blocks | Implémenté et testé |
| Les cibles `forum.thread` et `forum.post` de phil/moderation-bundle | Implémenté et testé |
| Le magasin Doctrine ORM, et un magasin en mémoire pour les tests | Implémenté et testé |
| La commande `phil:forum:maintain` : minuteries, archivage, clés Hot, fils fusionnés | Implémenté et testé |
| L'oubli d'un membre effacé | Implémenté et testé |
| Fils reflétés dans un canal de clavardage | Non écrit |
| Brouillons gardés sur le serveur par phil/forms-autosave-bundle | Non écrit |
| Gabarits Twig des fils d'un forum et d'un fil, en anglais et en français | Implémenté et testé |
| Contrôleurs et formulaires | Non écrit : l'application affiche les gabarits depuis ses propres contrôleurs |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les paquets facultatifs, les tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Utiliser les forums](doc/fr/forums.md) | Forums, fils, réponses, votes, pages, marques de lecture, modération, fusions et scissions, minuteries, nouveaux comptes, événements, effacement. |
| [Gabarits](doc/fr/templates.md) | Les gabarits Twig des fils d'un forum et d'un fil, leurs variables et leurs blocs. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les événements, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment tester le code qui utilise les forums. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```sh
composer require phil/forum-bundle
```

```php
// config/bundles.php
Phil\ForumBundle\PhilForumBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_forum.yaml
phil_forum:
    moderators: ['member-1']
    forum_moderators:
        course: ['tutor-7']
```

```php
use Phil\ForumBundle\Application\ForumPages;
use Phil\ForumBundle\Application\Forums;
use Phil\ForumBundle\Application\Replies;
use Phil\ForumBundle\Application\Threads;
use Phil\ForumBundle\Domain\Enum\ThreadSort;

$forums->create('course', 'Course');
$forums->create('course/week-1', 'Week 1', parent: 'course');

$thread = $threads->start('member-9', 'course/week-1', 'Question on exercise 3', link: null, body: 'Why does…');
$reply = $replies->reply($thread->id(), 'tutor-7', 'Look at the second hint.');

$hot = $pages->threads('course/week-1', ThreadSort::Hot, viewer: 'member-9');
$page = $pages->page($thread->id(), viewer: 'member-9');
```

## Prérequis

PHP 8.5 ou une version plus récente avec mbstring, Symfony 8.2 ou une version plus récente et Doctrine ORM 3.8 ou une
version plus récente. phil/trust-levels, phil/user-blocks, phil/moderation-bundle et symfony/console sont facultatifs :
chaque partie est câblée quand la configuration la nomme ou que son paquet est installé.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
