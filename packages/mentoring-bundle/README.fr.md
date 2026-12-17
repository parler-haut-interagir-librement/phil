<!-- phil-dev source-sha256=a9e2705c82c3af2fe9038a663b77c2a42e1281920cf28f8918bcc575f5ea0131 -->
# phil/mentoring-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/mentoring-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/mentoring-bundle)

**Le mentorat pour Symfony : des mentors suggérés selon les critères que chacun déclare, des mentorats qui commencent
une fois acceptés par les deux personnes, et un suivi par objectifs, rencontres et notes.**

phil/mentoring-bundle garde dans Doctrine des programmes de mentorat, les profils que les gens y déclarent et les
mentorats qui jumellent un mentor et un mentoré. Un profil dit quels sujets une personne apporte ou cherche, quelles
langues elle parle et, pour un mentor, combien de mentorats il mène à la fois. Un mentoré voit les mentors qui lui
conviennent, classés selon ce qu'ils ont en commun, avec les sujets et les langues partagés pour raisons : rien n'est
deviné et aucun score n'est caché. Un mentorat est proposé par l'une ou l'autre personne ou par l'application, et ne
commence qu'une fois accepté par les deux ; un mentor ne mène jamais plus de mentorats que sa capacité, ni un mentoré
plus d'un par programme. Son entente fixe les objectifs, la fréquence des rencontres et la date de fin ; les
rencontres sont consignées, la prochaine arrive à échéance, et chaque personne écrit des notes partagées avec l'autre
ou gardées pour elle. Il se termine complété, le moment de demander aux deux leur bilan, ou retiré. Chaque changement
est un événement qui ne porte que des identifiants.

Il sert toute application qui jumelle des gens pour qu'ils apprennent les uns des autres : une cohorte de nouveaux,
une communauté de pratique, une école, une association professionnelle. Il garde des identifiants de personnes, jamais
leur nom ni leur adresse. Réserver les rencontres, envoyer les rappels et demander le bilan restent à l'application,
sur les événements du bundle.

## État

| Partie | État |
|---|---|
| `Program`, `Profile`, `Mentorship`, `Meeting` et `Note` dans Doctrine, moments en UTC | Implémenté et testé sur SQLite |
| `Matcher` et `Suggestion` : mentors classés par sujets, langues déclarées et charge | Implémenté et testé |
| `Mentoring` : déclarer, suggérer, proposer sous les verrous des profils, accepter, refuser, convenir, consigner, noter, compléter, retirer, oublier | Implémenté et testé |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, enregistrement du bundle, schéma. |
| [Configuration](doc/fr/configuration.md) | Les options de `phil_mentoring`. |
| [Mentorats](doc/fr/mentorships.md) | Programmes et profils, suggestions, propositions et acceptation, entente, rencontres, notes, clôture, oubli d'une personne, événements. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, événements et options qu'une application choisit ou remplace. |
| [Tests](doc/fr/testing.md) | Les tests du bundle et son banc. |
| [Référence](doc/fr/reference.md) | Chaque type du bundle et son rôle. |

## Démarrage rapide

```sh
composer require phil/mentoring-bundle
```

```php
use Phil\MentoringBundle\Application\Mentoring;
use Phil\MentoringBundle\Domain\Status\Role;
use Phil\MentoringBundle\Domain\Status\Visibility;

$program = $mentoring->createProgram('Newcomers 2027');
$mentoring->declare($program->id, $mentorId, Role::Mentor, ['public-speaking', 'php'], ['en', 'fr'], capacity: 2);
$mentoring->declare($program->id, $menteeId, Role::Mentee, ['public-speaking'], ['fr']);

$suggestions = $mentoring->suggest($program->id, $menteeId); // the best first, with what each shares

$mentorship = $mentoring->propose($program->id, $mentorId, $menteeId, proposedBy: $menteeId);
$mentoring->accept($mentorship->id, $mentorId); // both accepted: it starts

$mentoring->agree($mentorship->id, $menteeId, ['Give a lightning talk'], frequencyDays: 14);
$mentoring->addNote($mentorship->id, $mentorId, 'Outline by Friday.', Visibility::Shared);
$mentoring->complete($mentorship->id, $menteeId);
```

## Prérequis

PHP 8.5 ou plus récent, Symfony 8.2 ou plus récent, Doctrine ORM 3.8 ou plus récent.

## Contribuer

Les contributions sont les bienvenues dans le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md) et
le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
