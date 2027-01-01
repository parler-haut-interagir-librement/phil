<!-- phil-dev source-sha256=d2fcc9a92fc90888a85bfc5268d6b8cca44ea0e4cca4fff20184fe9c86dfc9bc -->
# Mener une élection

## Les phases

| Phase | Ce qui se passe | Prend fin |
|---|---|---|
| `draft` | Les gestionnaires préparent l'élection ; eux seuls la voient. | Quand un gestionnaire l'annonce. |
| `scheduled` | L'élection est publique et attend ses candidatures. | À `nominationsOpenAt`. |
| `nominations` | Les membres se portent candidats, révisent leur candidature, la retirent. | À `nominationsCloseAt`. |
| `questionnaire` | Plus personne ne se porte candidat ; les candidats répondent aux questions. Ne dure pas quand le scrutin s'ouvre à la fermeture des candidatures. | À `primaryOpensAt` quand le calendrier prévoit une primaire qui n'est pas sautée, sinon à `votingOpensAt`. |
| `primary` | Les membres approuvent les candidats qu'ils veulent au scrutin. | À `votingOpensAt`. |
| `voting` | Le scrutin est ouvert. | À `votingClosesAt`. |
| `counting` | Le scrutin est fermé ; les scrutateurs voient le dépouillement. | Quand un scrutateur le publie. |
| `published` | Le résultat est à tous. | — |
| `cancelled` | Un gestionnaire a annulé l'élection, avec un motif. | — |

`Schedule::of()` prend les quatre instants, gardés en UTC : les candidatures se ferment après leur ouverture, au plus
tard à l'ouverture du scrutin, et le scrutin se ferme en dernier ; une élection dure au plus un an. Il peut aussi
prendre l'instant où s'ouvre une primaire et les finalistes qu'elle retient ; voir [La primaire](#la-primaire). Le
titre, la description, les sièges, les questions et le calendrier changent tant que l'élection est un brouillon ou
annoncée (`Elections::revise()`, `Elections::reschedule()`), jamais une fois ses candidatures ouvertes.

`ElectionCycle::advance()` fait passer une élection par chaque phase dont la date est passée, et `ElectionCycle::run()`
le fait pour chaque élection due ; voir [Installation](installation.md#appliquer-le-calendrier).

## Les candidatures et le questionnaire

`Candidacies::stand()` prend le membre, l'élection, le nom affiché sur le bulletin (1 à 100 caractères sur une ligne)
et une déclaration (jusqu'à 5 000 caractères). Un membre se porte candidat une fois par élection, pendant que ses
candidatures sont ouvertes, quand la politique le lui permet, et une élection garde au plus `max_candidacies`
candidatures, en lice ou non.

Jusqu'à l'ouverture de la primaire ou du scrutin, le candidat révise le nom et la déclaration (`revise()`), répond au questionnaire
(`answer()`, les réponses selon la position de leur question à partir de 0, chacune remplaçant les réponses données
avant, une réponse vide retirant la sienne), ou se retire (`withdraw()`) ; un gestionnaire disqualifie une candidature
avec un motif montré à tous (`disqualify()`). Une candidature retirée, disqualifiée ou éliminée reste au dossier et son
membre ne se porte plus candidat à l'élection. Une fois la primaire ou le scrutin ouvert, les candidatures du bulletin
restent telles quelles.

## La primaire

Quand beaucoup se présentent, une primaire retient les finalistes avant le scrutin, comme Stack Exchange le fait pour
ses modérateurs. Le calendrier en prévoit une quand `Schedule::of()` reçoit ses cinquième et sixième arguments :
l'instant où elle s'ouvre, une fois les candidatures fermées et avant l'ouverture du scrutin, et les finalistes qu'elle
retient, de 2 à 100 et plus que les sièges de l'élection.

À l'ouverture de la primaire, elle n'a lieu que si plus de candidats sont en lice que ses finalistes ; sinon elle est
**sautée**, le questionnaire dure jusqu'à l'ouverture du scrutin, et les candidats peuvent encore réviser, répondre et
se retirer jusque-là. Une primaire tenue est un sondage de phil/poll-bundle :

- des bulletins multiples, d'un candidat à tous, dépouillés choix par choix (`choices`) : le score de chaque candidat
  est le nombre de membres qui l'ont approuvé ;
- anonymes quand l'élection l'est, ses options dans un ordre tiré au sort ;
- qui se ferme de lui-même à `votingOpensAt`, ses résultats montrés à personne par le bundle de sondages.

`Ballots::vote()`, `change()` et `withdraw()` fonctionnent dans la primaire comme au scrutin, avec les candidatures
approuvées dans n'importe quel ordre ; `hasVoted()`, `turnout()` et `ElectionPages::ballot()` lisent la primaire tant
qu'elle est ouverte, le scrutin ensuite.

À l'ouverture du scrutin, les finalistes les plus approuvés restent, avec chaque candidat à égalité pour la dernière
place parmi eux, pour qu'aucun tirage au sort ne décide qui se présente : une primaire qui retient 3 finalistes et
classe deux candidats troisièmes en retient 4. Les autres sont **éliminés**, dans la même écriture qui ouvre le scrutin.
Une primaire sans bulletin retient tout le monde. `ElectionPages::primaryCount()` donne le dépouillement de la
primaire, les approbations et la place de chaque candidat, à tous une fois la primaire fermée ; il vaut `null` quand
aucune primaire n'a eu lieu.

## Le scrutin et le tirage au sort

À l'ouverture du scrutin, les candidatures encore en lice deviennent les options d'un sondage de phil/poll-bundle :

- des bulletins classés, d'un candidat à tous, dépouillés par `meek_stv`, le vote unique transférable de Meek, sur les
  sièges de l'élection ;
- anonymes à moins que l'élection ait été créée autrement : chaque bulletin est gardé à l'écart de son électeur et ne
  se modifie que par le reçu remis avec lui, une fois ;
- qui se ferme de lui-même à `votingClosesAt`, que le calendrier ait été appliqué ou non ;
- dont les résultats ne sont montrés à personne par le bundle de sondages : l'élection montre elle-même son
  dépouillement.

Les candidats sont déclarés dans un ordre tiré au sort avec le moteur sûr de `Random\Randomizer`. Cet ordre est celui
du bulletin (`ElectionPages::ballot()`), pour qu'aucun candidat ne gagne à être nommé en premier, et le dernier recours
du dépouillement quand deux candidats sont à égalité à chaque tour.

`Ballots::vote()` prend le membre, l'élection et les identifiants des candidatures dans l'ordre de préférence ;
`change()` remplace un bulletin, par son reçu quand l'élection est anonyme ; `withdraw()` retire un bulletin
nominatif. `hasVoted()` et `turnout()` lisent la participation. Un classement qui nomme une candidature absente du
bulletin, ou la même deux fois, est refusé par `InvalidBallot` de phil/poll ; un second bulletin, par `AlreadyVoted`.

Un électeur qui clique deux fois reçoit `AlreadyVoted` quoi que contienne le deuxième formulaire, et même une fois le
scrutin fermé. Lui dire que son vote a été pris en compte et que rien n'a été ajouté, sans montrer son choix ; le reçu d'un
bulletin anonyme a été donné avec la première réponse et ne peut pas l'être de nouveau :

```php
try {
    $receipt = $ballots->vote($member, $electionId, $choices)->receipt;
} catch (AlreadyVoted) {
    return $this->render('election/already_voted.html.twig');
}
```

## L'acclamation

Quand le scrutin s'ouvrirait avec pas plus de candidats en lice que de sièges, il n'y a rien à dépouiller : les
candidats sont **élus par acclamation**, l'élection passe directement à `counting`, et les scrutateurs publient le
résultat comme pour un scrutin. Une élection sans candidat est acclamée sans personne d'élu.

## Le dépouillement et sa publication

Une fois le scrutin fermé, les scrutateurs — jamais un membre qui s'est porté candidat — voient le dépouillement avec
`ElectionPages::count()` : l'`Election` de phil/poll-bundle, avec les bulletins comptés, les candidatures élues dans
l'ordre de leur élection et chaque tour avec son quota, ses voix, ses facteurs de rétention, ses transferts et ses
exclusions, en valeurs simples avec `toArray()`, pour que quiconque détient les bulletins le rejoue.
`Elections::publish()` consigne alors les candidatures élues ; dès lors tout le monde voit le dépouillement et
`ElectionPages::elected()` liste les candidatures élues. Une élection par acclamation n'a pas de dépouillement.

## L'annulation et la suppression

Un gestionnaire annule une élection qui n'est pas terminée avec un motif public (`Elections::cancel()`) ; sa primaire et
son scrutin, s'ils étaient ouverts, sont supprimés avec les bulletins déposés. Une élection se supprime
(`Elections::delete()`), avec ses candidatures, son journal, sa primaire et son scrutin, tant qu'elle est un brouillon
ou annoncée, ou une fois terminée ; une élection en cours s'annule d'abord.

## Le journal

Chaque décision sur une élection s'écrit à son journal dans la même écriture que l'élection, ou pas du tout :

| Type | Décidé par | Avec |
|---|---|---|
| `created`, `revised`, `rescheduled`, `announced`, `cancelled` | Un gestionnaire | Le motif d'une annulation. |
| `disqualified` | Un gestionnaire | La candidature et le motif. |
| `nominations_opened`, `nominations_closed`, `primary_opened`, `primary_skipped`, `ballot_opened`, `acclaimed`, `ballot_closed` | Le calendrier | — |
| `eliminated` | Le calendrier, à la fermeture de la primaire | La candidature. |
| `published` | Un scrutateur | — |

`ElectionPages::decisions()` le liste, la décision la plus ancienne d'abord, en valeurs `Decision` : le type, le rôle
(`manager`, `scrutineer` ou `schedule`), l'instant, la candidature et le motif public. Le membre qui a décidé n'est
montré qu'aux gestionnaires et aux scrutateurs de l'élection ; les autres voient le rôle. Le journal d'un brouillon est
à ses gestionnaires, comme le brouillon. Rien n'y change ensuite, sauf un membre effacé, remplacé par le remplaçant.

## Les écritures concurrentes

Chaque écriture d'une élection, ou d'une de ses candidatures, est conditionnelle à la révision de l'élection lue avant
elle. De deux écritures qui ont lu la même élection, la seconde n'écrit rien et lève `ElectionChanged` : relisez-la et
réessayez. Une candidature qui court contre l'ouverture de la primaire ou du scrutin y figure donc ou est refusée, et
deux workers qui appliquent le calendrier ouvrent une seule primaire et un seul scrutin : le sondage créé par celui qui
a perdu est supprimé, et les candidatures qu'il a éliminées restent en lice.

## Qui voit quoi

| Qui regarde | Voit |
|---|---|
| Un gestionnaire de la portée | Ses brouillons, en plus de ce que tout le monde voit. |
| Tout le monde, connecté ou non | Les élections annoncées, leurs candidatures avec leurs états et motifs, la primaire et le bulletin une fois ouverts, le dépouillement de la primaire une fois fermée, le résultat et le dépouillement une fois publiés, le journal avec les rôles qui ont décidé. |
| Un scrutateur | Le dépouillement une fois le scrutin fermé. |
| Un gestionnaire ou un scrutateur qui ne s'est pas présenté | Les membres qui ont décidé, dans le journal. |

## Les événements

Chaque changement diffuse un événement qui ne porte que des identifiants ; voir
[Points d'extension](extension-points.md#les-événements).

## L'export et l'effacement

`ElectionMaintenance::export()` donne ce que les élections gardent d'un membre : les élections qu'il a créées, ses
candidatures avec leurs déclarations et leurs réponses, et les décisions qu'il a prises, sans nommer le candidat visé
par une décision.

`ElectionMaintenance::forget()` oublie un membre effacé : les élections qu'il a créées passent au remplaçant ; ses
candidatures lui passent aussi, sous son nom, sans leurs déclarations ni leurs réponses, en gardant leur état, pour
qu'un résultat publié tienne toujours. Une élection garde une candidature par membre : chaque candidat effacé est nommé
par le remplaçant suivi de l'identifiant de la candidature, `deleted-member-01JDRZ0000000000000000001A`. Les décisions
qu'il a prises nomment le remplaçant dans les journaux. Les bulletins restent dans phil/poll-bundle : un bulletin
anonyme ne nomme pas d'électeur, et `phil/poll-bundle` efface un bulletin nominatif dans la même demande quand son option
`privacy.account_kind` est le `member_kind` des élections : mettez-la à `member`, son défaut étant `user`, ou demandez
l'effacement de `member:<identifiant>`. Le nom sous lequel un candidat s'est présenté reste l'étiquette de l'option du
sondage.

Quand phil/privacy-bundle est installé, `ElectionsPrivacy` fait les deux dans les demandes d'accès et d'effacement d'une
personne, comme module `elections`, sans rien configurer.
