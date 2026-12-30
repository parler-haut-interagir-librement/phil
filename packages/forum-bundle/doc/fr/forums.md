<!-- phil-dev source-sha256=1716f59a1dc9f3f6a8882ab861cb13e0438307339e9aa4b3242107b953e98a18 -->
# Utiliser les forums

Chaque partie d'un forum a son propre service, public dans le conteneur. Les services prennent des identifiants de
membre — des chaînes stables d'au plus 191 caractères, sans espace finale, jamais un courriel que le membre peut
changer — et les vérifient. Les fils et les réponses sont nommés par des ULID que le bundle tire.

| Service | Ce qu'il fait |
|---|---|
| `Forums` | Crée, renomme, déplace et supprime des forums ; fixe leurs étiquettes, leur mode lent et leur délai d'archivage |
| `Threads` | Lance, révise et supprime des fils ; les épingle, les ferme, les ouvre, les archive, les déplace, les masque, les ralentit et les minute |
| `Replies` | Publie, révise et supprime des réponses ; les masque et les montre |
| `Votes` | Vote pour un fil ou une réponse, et retire le vote |
| `Splits` | Fusionne un fil dans un autre, scinde des réponses vers un nouveau fil |
| `ReadMarks` | Marque des fils comme lus, et dit ce qui est nouveau depuis |
| `ForumPages` | Liste les fils d'un forum, parcourt un fil, donne les anciens textes d'un message, trouve où vit maintenant une réponse |
| `ForumMaintenance` | Exécute les minuteries, archive les fils inactifs, rafraîchit les clés Hot, oublie un membre effacé |

Chaque refus est une exception qui implémente `Domain\Exception\ForumExceptionInterface`, avec un message destiné au
membre :

| Exception | Quand |
|---|---|
| `InvalidForum` | Une valeur mal formée : un titre vide, un lien qui n'est pas http ou https, une étiquette que le forum n'offre pas, une page trop grande |
| `ForumNotFound`, `ThreadNotFound`, `PostNotFound` | Aucun forum, fil ou réponse de ce genre — ou un que le lecteur ne peut pas voir |
| `ActionNotAllowed` | La politique refuse, le membre ne modère pas, ou le membre à qui l'on répond a bloqué l'auteur |
| `PostingRefused` | Le fil est fermé ou plein, un nouveau compte a atteint sa limite, ou le mode lent demande d'attendre : `retryAfter` donne les secondes |
| `ModerationRefused` | Un déplacement, une fusion ou une scission que les fils en cause ne permettent pas |

## Forums

`Forums` est appelé depuis l'administration de l'application, qui décide qui peut l'utiliser : le service vérifie la
forme de l'arbre et rien de la personne qui agit.

```php
$forums->create('course', 'Course', description: 'Everything about the course.');
$forums->create('course/week-1', 'Week 1', parent: 'course');
$forums->offerTags('course/week-1', ['question', 'resource'], required: true);
$forums->slowDown('course/week-1', 30);       // seconds between two replies of a member in a thread
$forums->archiveAfter('course/week-1', 90);   // days without activity; null for never
$forums->childrenOf('course');                // by title, then key
```

Une clé compte de 1 à 191 lettres, chiffres et caractères `._:/-`, et commence par une lettre ou un chiffre. Un forum
se trouve à huit niveaux de profondeur au plus et contient au plus 500 forums ; déplacer un forum sous l'un de ses
propres forums est refusé. Un forum est supprimé quand il ne contient ni fils ni forums.

## Fils

Un fil porte un lien, un texte ou les deux, et jusqu'à cinq étiquettes que son forum offre. Le titre compte de 3 à 150
caractères ; un texte, jusqu'à 50 000 caractères, dans le format que l'application produit en rendu — le bundle le
garde tel quel et n'en produit jamais le rendu. Un lien est une adresse http ou https absolue d'au plus 2 048 octets,
normalisée par `phil/url`.

```php
$thread = $threads->start('member-9', 'course/week-1', 'Question on exercise 3', null, 'Why does…', ['question']);
$threads->revise($thread->id(), 'member-9', 'Question on exercise 3 (solved)', null, 'Why does…', ['question']);
$threads->delete($thread->id(), 'member-9');
```

L'auteur ou un modérateur révise un fil. L'auteur le supprime tant qu'il n'a aucune réponse, un modérateur à tout
moment ; supprimer retire ses réponses, ses votes et ses marques de lecture.

## Réponses

Une réponse répond à l'ouverture de son fil, ou à une autre réponse du même fil, qu'elle garde comme parent.
L'application montre la conversation à plat, par ordre de date, ou imbriquée par parent.

```php
$first = $replies->reply($thread->id(), 'tutor-7', 'Look at the second hint.');
$replies->reply($thread->id(), 'member-9', 'Thanks!', parentId: $first->id());
$replies->revise($first->id(), 'tutor-7', 'Look at the second hint, then the third.');
$replies->delete($first->id(), 'tutor-7');
```

Un fil contient au plus 10 000 réponses. L'auteur révise une réponse tant que le fil accepte des réponses ; un
modérateur à tout moment. Supprimer une réponse retire ses votes ; les réponses qui lui répondaient gardent son
identifiant comme parent.

## Anciens textes

Chaque révision d'un fil ou d'une réponse garde le texte qu'elle remplace, avec son auteur et sa date. Une révision qui
ne change aucun texte ne garde rien, et deux révisions au même moment n'en perdent aucun.

```php
$formerTexts = $pages->history($replyId, viewer: 'member-9', limit: 50);   // the latest first
$formerTexts[0]->body;         // the text, with title and link for a thread
$formerTexts[0]->author;       // who wrote it: the author, or a moderator
$formerTexts[0]->writtenAt;    // null for the text posted first
$formerTexts[0]->replacedAt;
```

- **Seuls l'auteur et les modérateurs les lisent** ; toute autre personne est refusée avec `ActionNotAllowed`. Ceux
  d'un message qu'un modérateur a masqué, ou d'un message dans un fil masqué, sont pour les modérateurs seulement : pour
  son auteur, le message est introuvable.
- **Une correction ne laisse rien**, ni ancien texte ni date de modification, quand son auteur la fait dans les cinq
  minutes qui suivent la publication, que personne d'autre n'a répondu et que le message n'a jamais été modifié.
  `correction_seconds` règle la durée, `0` pour garder chaque révision. La réponse d'une autre personne dans le fil
  répond à son ouverture ; une réponse à une réponse répond à celle-ci. La révision d'un modérateur est toujours gardée.
- Ils durent autant que leur message : supprimés avec lui, déplacés avec lui par une fusion ou une scission, et effacés
  avec le compte de son auteur.

`editedAt()` et `editedBy()` du message disent quand son texte a changé la dernière fois et qui l'a changé.

## Votes

```php
$count = $votes->vote($thread->id(), 'member-3');    // a thread or a reply
$count = $votes->unvote($thread->id(), 'member-3');
```

Un vote par membre et par message, jamais contre, jamais pour son propre message, jamais dans un fil archivé, jamais
pour un message masqué. Voter deux fois n'est pas une erreur et compte une fois ; le compte est relu à partir des votes
après chaque changement.

## Pages

```php
use Phil\ForumBundle\Domain\Enum\PostSort;
use Phil\ForumBundle\Domain\Enum\ThreadSort;

$list = $pages->threads('course/week-1', ThreadSort::Hot, viewer: 'member-9', limit: 30, offset: 0);
$page = $pages->page($threadId, viewer: 'member-9', sort: PostSort::Votes, limit: 50);
$page->thread;        // the thread shown, after the merges
$page->posts;         // its replies
$page->redirected;    // true when $threadId was merged into $page->thread
$voted = $pages->votedBy('member-9', $page);   // the posts of the page the member voted for
$threadNow = $pages->locate($replyId);         // the thread a reply lives in after splits and merges
```

| Tri des fils | Ordre |
|---|---|
| `Latest` | La dernière réponse d'abord, ou le dernier fil quand il n'en a aucune |
| `New` | Le fil le plus récent d'abord |
| `Top` | Le plus de votes d'abord |
| `Hot` | La clé Hot de phil/ranking : les votes, atténués selon l'âge |

Les fils épinglés viennent en premier dans chaque ordre. Les fils archivés quittent les listes sauf avec
`withArchived: true`. Les réponses sont listées de la plus ancienne à la plus récente, de la plus récente à la plus
ancienne, ou par votes — la borne inférieure de Wilson, sur les 1 000 premières réponses. Une page contient de 1 à 200
lignes.

Le lecteur est vérifié auprès de la politique avant toute lecture. Les fils et les réponses masqués ne sont listés que
pour les modérateurs du forum ; pour quiconque d'autre, un fil masqué est introuvable. Sans lecteur, rien de masqué
n'est listé.

## Marques de lecture

Une marque par membre et par fil, avancée à mesure que le membre lit ; jamais une par message.

```php
$marks->markRead($threadId, 'member-9');                   // read until now
$marks->markRead($threadId, 'member-9', $lastPostSeenAt);  // read until the latest post shown
$unread = $marks->unread('member-9', $list);               // the identifiers of the threads with something new
$count = $marks->unreadCount($threadId, 'member-9');
$firstUnread = $marks->firstUnread($threadId, 'member-9'); // open the thread where the member stopped
```

Une marque ne recule jamais, ni ne dépasse le présent.

## Modération

La politique nomme les modérateurs de chaque forum ; ceux d'un forum modèrent les forums qui en dépendent. Les
modérateurs échappent aux limites des nouveaux comptes, au mode lent et à la fermeture d'un fil.

```php
use Phil\ForumBundle\Domain\Enum\TimerAction;
use Phil\ForumBundle\Domain\Enum\Visibility;

$threads->pin($threadId, 'tutor-7');
$threads->close($threadId, 'tutor-7');                    // stays listed and readable
$threads->open($threadId, 'tutor-7');
$threads->archive($threadId, 'tutor-7');                  // no replies nor votes, out of the listings, for good
$threads->move($threadId, 'tutor-7', 'course/week-2');    // a moderator of both forums
$threads->show($threadId, 'tutor-7', Visibility::Hidden);
$replies->show($replyId, 'tutor-7', Visibility::Hidden);
$threads->slowDown($threadId, 'tutor-7', 120);            // apart from the forum's; null to follow it again
$threads->schedule($threadId, 'tutor-7', TimerAction::Open, new DateTimeImmutable('+1 day'));
$threads->clearTimer($threadId, 'tutor-7');
```

Un fil porte une minuterie : `Close`, `Open`, `Archive` ou `Unpin`, au plus dix ans à l'avance. Une fermeture pour un
temps est une fermeture maintenant et une minuterie qui ouvre. Un fil déplacé vers un autre forum garde les étiquettes
que ce forum offre.

Avec `moderation: true`, phil/moderation-bundle reçoit les signalements sur les fils et les réponses sous les types
`forum.thread` et `forum.post`. Ses décisions s'appliquent ici : approuver et rétablir montrent le message, masquer le
masque, retirer le supprime ; rejeter et avertir le laissent tel quel.

## Fusions et scissions

```php
$into = $splits->merge($duplicateId, $originalId, 'tutor-7');
$new = $splits->split($threadId, [$replyId1, $replyId2], 'Exercise 4, separately', 'tutor-7', toForum: 'course/week-2');
```

Une fusion déplace les réponses et les votes d'un fil dans un autre ; son ouverture devient une réponse là-bas, sous le
même identifiant, et le fil fusionné reste comme un pointeur que `ForumPages::page()` suit, sans titre, ni lien, ni
texte. Une scission déplace de 1 à 100 réponses vers un nouveau fil ouvert par la plus ancienne d'entre elles, qui garde
son identifiant ; les autres suivent, avec leurs votes. Chaque message garde son identifiant, ses votes et le message
auquel il répond, si bien que chaque adresse et chaque vote y mènent toujours. Un modérateur de chaque forum en cause.

## Nouveaux comptes

Un nouveau compte lance `threads_per_day` fils et publie `replies_per_day` réponses en 24 heures consécutives
quelconques, et ne publie aucun lien sauf si `links` est vrai : ni le lien d'un fil ni une adresse — `http://`,
`https://` ou `www.` — dans un texte, révisions comprises. Qui est nouveau vient de phil/trust-levels — les membres dont
le niveau n'ouvre pas `newcomers.privilege` — ou du `NewcomersInterface` de l'application.

## Maintenance

`ForumMaintenance` travaille par lots bornés de 1 à 1 000 fils ; la commande `phil:forum:maintain` exécute ses
quatre premières parties, ou une seule avec `--timers`, `--archive`, `--keys` ou `--merged`.

| Méthode | Ce qu'elle fait |
|---|---|
| `runTimers()` | Applique les minuteries échues, la plus ancienne d'abord |
| `archiveInactive()` | Archive les fils sans activité depuis le nombre de jours que fixe leur forum, forum après forum |
| `refreshKeys()` | Recalcule les clés Hot gardées tant qu'elles s'atténuent, la plus ancienne d'abord |
| `emptyMerged()` | Retire le titre, le lien et le texte des fils fusionnés avant la 0.4, par identifiant |
| `forgetMember()` | Oublie un membre effacé : ses votes partent avec les comptes qu'ils ont donnés, ses marques de lecture partent, et ses fils et ses réponses passent à `stand_in`, sans leurs anciens textes |
| `exportMember()` | Donne ce qu'un membre a écrit, messages masqués compris, avec leurs anciens textes : la réponse à une demande d'accès |

L'application appelle `forgetMember()` depuis son propre effacement d'un compte, puis supprime ou réécrit les textes si
ses règles l'exigent.

Avec `privacy: true`, `ForumPrivacy` répond aux demandes d'effacement et d'accès de `phil/privacy-bundle` par ces deux
méthodes, comme module `forum`. Un ancien texte écrit par un modérateur est indiqué comme n'étant pas du membre ; le
modérateur n'est pas nommé.

## Événements

Chaque changement est envoyé au répartiteur d'événements PSR-14 du conteneur, quand il y en a un. Les événements ne
portent que des identifiants, jamais un texte : un écouteur lit ce dont il a besoin auprès des services.

| Événement | Envoyé quand |
|---|---|
| `ThreadStarted` | Un membre a lancé un fil |
| `ReplyPosted` | Un membre a répondu, avec le message auquel il répond |
| `ThreadDeleted`, `PostDeleted` | Un fil ou une réponse a été supprimé, par un membre ou par la file de modération (`by: "moderation"`) |
| `ThreadClosed`, `ThreadOpened`, `ThreadArchived` | Un modérateur a agi, ou une minuterie ou l'inactivité l'a fait (`by: null`) |
| `ThreadMoved` | Un fil a été déplacé vers un autre forum |
| `VisibilityChanged` | Un fil ou une réponse a été masqué ou montré, par un modérateur ou par la file de modération (`by: null`) |
| `ThreadsMerged`, `ThreadSplit` | Un modérateur a fusionné ou scindé des fils |

Une notification, un index de recherche ou un fil d'activité les écoute ; les messages de Messenger construits à partir
d'eux portent les mêmes identifiants.
