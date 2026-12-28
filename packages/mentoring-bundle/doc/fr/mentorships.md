<!-- phil-dev source-sha256=dc03b00315bad08f259021c2754f4b3de3069e6938260aced2485ac849a68ad7 -->
# Mentorats

`Phil\MentoringBundle\Application\Mentoring` est le seul service qu'une application appelle. Chaque méthode prend des
identifiants — d'un programme, d'un profil, d'un mentorat, et de la personne qui agit — et rend l'entité lue ou
changée.

## Programmes et profils

Un programme est le cercle où les gens sont jumelés : une cohorte, un service, une communauté. Ce qu'il ajoute — une
description, des dates, qui peut s'y joindre — reste dans les tables de l'application, par l'identifiant du programme.

```php
$program = $mentoring->createProgram('Newcomers 2027');

$mentoring->declare($program->id, 'account-17', Role::Mentor, ['php', 'public-speaking'], ['en', 'fr'], capacity: 2);
$mentoring->declare($program->id, 'account-42', Role::Mentee, ['public-speaking'], ['fr']);
```

Une personne déclare un profil par rôle et par programme, et peut en tenir un de chaque rôle. Déclarer de nouveau
remplace les critères du même profil. La personne est un identifiant que l'application donne — un compte, un membre —,
jamais un nom : un identifiant qui ressemble à une adresse courriel est refusé.

| Critère | Forme | Bornes |
|---|---|---|
| Sujets | Clés en minuscules de lettres, chiffres et traits d'union : `php`, `public-speaking` | Au plus 20, chacun d'au plus 64 caractères |
| Langues | Codes ISO 639 de deux ou trois lettres : `en`, `fr` | Au plus 10 |
| Capacité | Les mentorats qu'un mentor mène à la fois | 1 à `max_mentees` ; toujours 1 pour un mentoré |

Sujets et langues sont épurés, mis en minuscules, gardés une fois chacun et triés. `open($profileId, false)` ferme un
profil : il n'est plus suggéré ni proposé, et ses mentorats continuent.

## Suggestions

`suggest($programId, $mentee, $limit)` classe les mentors ouverts du programme pour un mentoré qui a déclaré un profil
de mentoré. Un mentor est suggéré quand :

- c'est quelqu'un d'autre que le mentoré, et il lui reste une place ;
- il partage une langue avec le mentoré, quand les deux ont déclaré des langues ;
- il partage un sujet avec le mentoré, quand le mentoré a déclaré des sujets ;
- il n'a pas déjà de mentorat proposé ou actif avec le mentoré.

Les mentors qui partagent le plus de sujets viennent d'abord ; puis ceux qui mènent le moins de mentorats ; puis par
identifiant, pour que l'ordre soit le même d'un appel à l'autre. Chaque `Suggestion` porte le profil du mentor, les
sujets et les langues qu'il partage avec le mentoré, les mentorats qu'il mène et `freePlaces()`. Les raisons sont là
pour être montrées : le bundle ne classe jamais sur ce qu'une personne n'a pas déclaré.

## Propositions et acceptation

```php
$mentorship = $mentoring->propose($program->id, 'account-17', 'account-42', proposedBy: 'account-42');
$mentoring->accept($mentorship->id, 'account-17');
```

Une proposition demande les profils du mentor et du mentoré dans le programme. Elle passe sous le verrou du profil du
mentoré, puis du mentor : elle lit les mentorats de chacun, décide et enregistre avant qu'une autre proposition sur
l'un ou l'autre ne lise quoi que ce soit. Elle est refusée, par un `MentoringRefused` dont la `reason` dit pourquoi,
quand :

| `RefusalReason` | Quand |
|---|---|
| `NoMenteeProfile` | Le mentoré n'a pas déclaré de profil de mentoré dans le programme |
| `NoMentorProfile` | Le mentor n'a pas déclaré de profil de mentor dans le programme |
| `MenteeTaken` | Le mentoré a un mentorat proposé ou actif avec un autre mentor dans le programme |
| `MentorClosed` | Le profil du mentor est fermé |
| `MentorFull` | Le mentor mène autant de mentorats proposés et actifs que sa capacité |

Proposer une paire qui a un mentorat proposé ou actif le rend tel quel. Une proposition faite par l'une des deux
personnes compte comme son acceptation ; l'application qui propose pour elles ne passe pas de `proposedBy`. Le mentorat
commence à la seconde acceptation ; d'ici là, l'une ou l'autre personne peut le refuser par `decline()`, ce qui libère
la place du mentor.

## L'entente

```php
$mentoring->agree($mentorship->id, 'account-42', ['Give a lightning talk', 'Ship a package'], frequencyDays: 14, endsOn: new DateTimeImmutable('2027-06-30'));
$mentoring->reachGoal($mentorship->id, 'account-42', 0);
```

L'entente d'un mentorat proposé ou actif tient ses objectifs dans l'ordre, la fréquence des rencontres (1 à 365 jours)
et la date de fin, dans l'avenir. La redéfinir garde le moment où chaque objectif gardé sous le même titre a été
atteint. `reachGoal()` marque atteint un objectif d'un mentorat actif, à un moment gardé en UTC ; un objectif déjà
atteint reste tel quel.

## Rencontres

```php
$mentoring->recordMeeting($mentorship->id, 'account-17', $startsAt, $endsAt);
$mentoring->nextMeetingDue($mentorship->id); // the end of the last meeting plus the agreed days
```

Une rencontre d'un mentorat actif se consigne une fois terminée, et dure au plus 24 heures. `nextMeetingDue()` donne le
nombre de jours convenu après la fin de la dernière rencontre, ou après le début quand aucune n'a eu lieu ; null quand
le mentorat n'est pas actif ou ne fixe pas de fréquence. Réserver la rencontre d'avance, dans un agenda ou un système
de réservation, revient à l'application. `meetings()` les liste, la plus récente d'abord.

## Notes

```php
$mentoring->addNote($mentorship->id, 'account-17', 'Outline by Friday.', Visibility::Shared);
$mentoring->addNote($mentorship->id, 'account-42', 'Practise in front of a mirror.'); // private
$mentoring->notes($mentorship->id, 'account-42');
```

L'une ou l'autre personne écrit des notes de 1 à 10 000 caractères sur un mentorat, ouvert ou clos. Une note est
privée par défaut : son auteur seul la lit. Une note partagée est lue par les deux. `notes()` rend ce que la personne
donnée lit — ses notes et les notes partagées de l'autre —, la plus récente d'abord ; la requête elle-même écarte les
notes privées de l'autre.

## Clore un mentorat

`complete()` termine un mentorat actif ; `MentorshipCompleted` est le moment de demander leur bilan aux deux personnes,
par un sondage ou un formulaire de l'application. `withdraw()` retire une proposition ou arrête tôt un mentorat actif.
Un mentorat clos garde son entente, ses rencontres et ses notes.

## Qui peut agir

Chaque méthode sur un mentorat prend la personne qui agit, et refuse toute autre que son mentor ou son mentoré par
`MentoringRefused` et la raison `NotAParticipant`. Qu'une personne puisse agir pour une autre — une coordonnatrice, un
administrateur — est la décision de l'application, prise avant d'appeler le service.

Deux changements à un même mentorat au même moment sont attrapés par sa version : le second échoue par
l'`OptimisticLockException` de Doctrine, à retenter.

## Oublier une personne

`forget($participant)` retire tous les mentorats proposés et actifs de la personne, supprime les notes qu'elle a
écrites et ses profils. Ses mentorats clos restent, sous l'identifiant que l'application a donné, pour ses registres.

`export($participant)` donne ses profils, tous ses mentorats — le rôle, le statut, les objectifs, le temps entre deux
rencontres et les dates, sans le nom de l'autre personne —, les rencontres de ceux-ci, et les notes qu'elle a écrites,
jamais celles de l'autre personne. Une rencontre et une note nomment leur mentorat par son `id`.

Quand phil/privacy-bundle est installé, `MentoringPrivacy` fait les deux dans les demandes d'accès et d'effacement
d'une personne, comme module `mentoring`, sans rien configurer. Le rapport dit que les mentorats et leurs rencontres
restent : la politique de confidentialité du site le dit aussi.

## Événements

| Événement | Quand | Porte |
|---|---|---|
| `MentorshipProposed` | Un mentorat est proposé | `mentorshipId`, `programId` |
| `MentorshipStarted` | La seconde personne accepte | `mentorshipId` |
| `MentorshipDeclined` | Une proposition est refusée | `mentorshipId` |
| `GoalReached` | Un objectif est marqué atteint | `mentorshipId`, `goal` |
| `MeetingRecorded` | Une rencontre est consignée | `meetingId`, `mentorshipId` |
| `SharedNoteAdded` | Une note partagée est écrite ; une note privée n'envoie rien | `noteId`, `mentorshipId` |
| `MentorshipCompleted` | Un mentorat est complété | `mentorshipId` |
| `MentorshipWithdrawn` | Un mentorat est retiré | `mentorshipId` |

Chacun part une fois le changement enregistré, par le service `event_dispatcher`, et ne porte que des identifiants :
un écouteur relit le reste auprès du service.
