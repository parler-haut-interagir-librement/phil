<!-- phil-dev source-sha256=df01a23bd34a6c054e90a7f85a97baac596db2cde456c002050dc02305bd1603 -->
# Demandes

## Une demande est une conversation

`Helpdesk` est le point d'entrée. Une demande ouvre une conversation de phil/conversation-bundle avec son seul
demandeur, par `Conversations::startOpen()`, et garde à côté d'elle une file, un statut et un responsable :

```php
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\HelpdeskBundle\Application\Helpdesk;
use Phil\HelpdeskBundle\Domain\ValueObject\QueueName;

$ticket = $helpdesk->open(ParticipantId::fromString('member-7'), QueueName::fromString('billing'), 'Wrong invoice', 'I was charged twice.');
```

La demande est nommée par l'identifiant de sa conversation, `$ticket->conversation`. Son sujet et ses messages sont ceux
de la conversation : scellés au repos, lus et non lus, notifiés à ses participants. Une file non déclarée lève
`InvalidQueue` ; un sujet ou un corps que les conversations refusent lève leur `InvalidConversation`.

## Une conversation commencée ailleurs

`adopt()` prend comme demande une conversation qui existe déjà, sans recopier ses messages : un clavardage de
phil/live-chat laissé pendant que personne ne répondait, par exemple, dont le `HelpdeskHandoff` l'appelle. Le demandeur
doit être un participant actif de la conversation, sinon l'appel lève le `NotAParticipant` des conversations ; une
conversation qui est déjà une demande reste telle quelle, dans sa file.

```php
$ticket = $helpdesk->adopt($conversationId, ParticipantId::fromString('visitor-01JE…'), QueueName::fromString('support'));
```

La demande est nouvelle, assignée à personne, et `TicketOpened` est diffusé comme pour `open()`. Les agents de sa file
répondent dans la conversation, où ses participants lisent déjà.

## Les réponses par courriel

Le service d'assistance note à quelle demande appartient chaque courriel, par son `Message-ID`, pour qu'une réponse
trouve sa demande par `In-Reply-To` ou `References` (RFC 5322, section 3.6.4) même quand son objet est celui d'une
autre :

```php
$helpdesk->noteMail($id, $messageId);               // a mail about the request
$helpdesk->ofMail($inReplyTo, $references);         // the request a mail replies to, or null
$helpdesk->answerByMail($requester, $reply, $messageId, $inReplyTo, $references);
$helpdesk->answerMail($id, $requester, $reply, $messageId); // a request the application found by itself
$helpdesk->openByMail($requester, QueueName::fromString('support'), $subject, $body, $messageId);
```

Un courriel envoyé au sujet d'une demande prend un identifiant que l'application écrit, noté avant le départ du
courriel, pour qu'une réponse trouve sa demande même quand le worker s'arrête entre les deux :

```php
// One identifier for each mail, the same when it is sent again: the request and the message it tells about.
$messageId = \sprintf('%s.%d@desk.example.org', $id->value, $message->sequence());

$helpdesk->noteMail($id, $messageId);
$email->getHeaders()->addIdHeader('Message-ID', $messageId);
$mailer->send($email);
```

Un courriel renvoyé après un échec garde son identifiant et sa demande ; le demandeur peut quand même le recevoir deux
fois. Certains fournisseurs écrivent leur propre identifiant par-dessus : notez-le aussi, `SentMessage::getMessageId()`,
dans un écouteur du `SentMessageEvent` de Symfony Mailer.

`ofMail()` cherche `In-Reply-To`, puis les cent dernières `References` en commençant par la plus récente ; les
identifiants sont comparés sans chevrons et en minuscules, et celui qu'aucun serveur n'aurait pu écrire est laissé de
côté. Un courriel déjà noté garde sa première demande : un identifiant contrefait ne déplace jamais un fil.
`answerByMail()` ajoute la réponse comme celle du demandeur — la demande doit être la sienne et ne pas être fermée,
comme sur sa page — ; il rend null quand le courriel ne répond à aucune demande, pour que l'application en ouvre une
avec `openByMail()`. phil/inbound-mail-bundle donne à un traitement ces en-têtes déjà lus.

Ces trois méthodes notent le `Message-ID` du courriel et font leur travail dans une seule transaction, les deux ou
aucun : un courriel remis deux fois, même à deux workers en même temps, reçoit une seule réponse ou ouvre une seule
demande, et un courriel remis après un échec n'est pas perdu. Les écouteurs de `MessageSent`, de `TicketOpened` et du
workflow s'exécutent alors dans cette transaction : un courriel que l'un d'eux envoie tout de suite n'est pas rappelé
quand elle est annulée, envoyez-le donc par Messenger. Un courriel sans identifiant lisible est traité chaque fois qu'il
arrive.

Les notes vivent autant que leur demande, et partent quand les données de son demandeur sont effacées : une réponse
tardive ouvre alors une nouvelle demande.

## Le demandeur

```php
$helpdesk->requests($requester);                    // their requests, latest change first, by pages of 50
$helpdesk->ofRequester($id, $requester);            // one of them; someone else's is not found
$helpdesk->answer($id, $requester, 'Any news?');
$helpdesk->withdraw($id, $requester);               // closes it
```

Un demandeur qui a quitté la conversation lit encore sa demande, et sa réponse l'y ramène.

Ce que le demandeur écrit dans la conversation même, sur les pages de phil/conversation-bundle ou dans un clavardage,
compte comme une réponse : la demande revient aux agents. Un message de toute autre personne y note seulement que la
demande a changé.

## Les agents

Un agent travaille les files que `QueueAccess` accorde à la personne connectée :

```php
$helpdesk->queues();                                // the queues they work
$helpdesk->desk();                                  // the requests of those queues, latest change first
$helpdesk->desk(QueueName::fromString('billing'), Status::Waiting, $agent, page: 2);
$ticket = $helpdesk->forAgent($id);                 // a request of another queue is not found

$helpdesk->reply($id, $agent, 'We are on it.');     // joins the conversation, assigns it to them if it was to nobody
$helpdesk->replyWith($id, $agent, 'thanks', 'fr');  // a canned reply, written for the request
$helpdesk->assign($id, $colleague, $agent);         // the colleague joins the conversation; null unassigns
$helpdesk->move($id, QueueName::fromString('tech'), $agent); // to another queue they work, assigned to nobody
$helpdesk->apply($id, 'resolve');                   // take, resolve, reopen or close
$helpdesk->transitions($ticket);                    // those they may apply now
```

Un agent qui répond ou à qui une demande est assignée rejoint la conversation : il reçoit ses prochains messages, et le
demandeur le voit comme un participant. Une demande d'une file que l'agent ne travaille pas lève `TicketNotFound`,
comme une demande qui n'existe pas.

Les agents que le service d'assistance a fait entrer dans la conversation la quittent, et ne la lisent plus, quand la
demande les quitte :

- déplacée vers une autre file, elle perd son responsable et tous partent ;
- assignée à une autre personne, ou à personne, le responsable qu'elle avait part.

Une personne qui prenait part à la conversation avant qu'elle devienne une demande reste, comme le demandeur. Le service
d'assistance ne voit pas un rôle retiré : l'application le lui dit.

```php
$helpdesk->releaseAgent($agent, [QueueName::fromString('billing')]); // the queues they work no more, or every queue without them
```

## Deux personnes à la fois

Chaque changement se fait sur la demande telle qu'elle est gardée à ce moment, sous un verrou : une demande retirée
pendant qu'un agent répond reste fermée, une demande déplacée reste dans sa nouvelle file, et un demandeur effacé reste
effacé. Un agent qui assigne, déplace ou change une demande qui vient de quitter ses files apprend qu'elle n'existe pas.

## Le workflow

Le statut passe par la machine à états de Symfony Workflow `phil_helpdesk_ticket` :

| Transition | De | Vers | Appliquée |
|---|---|---|---|
| `take` | nouvelle | ouverte | quand la demande est assignée, ou par un agent |
| `wait` | nouvelle, ouverte | en attente | quand un agent répond |
| `answer` | en attente, résolue | ouverte | quand le demandeur répond |
| `resolve` | nouvelle, ouverte, en attente | résolue | par un agent |
| `reopen` | résolue | ouverte | par un agent |
| `close` | nouvelle, ouverte, en attente, résolue | fermée | par un agent, ou le demandeur |

Une demande fermée ne prend plus de messages : une réponse, du demandeur ou d'un agent, lève `TransitionRefused`, comme
une transition que le workflow n'autorise pas depuis l'état où se trouve la demande. Sa conversation est fermée aussi :
un message écrit là sans le service d'assistance lève le `WritingRefused` de phil/conversation-bundle. Le workflow émet
les événements du composant par le répartiteur d'événements de l'application : une garde retient une transition et un
écouteur la suit :

```php
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\GuardEvent;

#[AsEventListener('workflow.phil_helpdesk_ticket.guard.close')]
final class CloseAfterTheSurvey
{
    public function __invoke(GuardEvent $event): void
    {
        // $event->getSubject() is the Ticket; $event->setBlocked(true, 'Ask the survey first.') holds the transition.
    }
}
```

Les gardes et les écouteurs s'exécutent pendant que la demande est verrouillée, dans la transaction qui la change :
gardez-les courts, et laissez le travail lent à Messenger. Un écouteur qui échoue annule le changement.

`workflow.announce` n'est pas répartie sauf si `workflow_announce` est vrai
([Configuration](configuration.md#workflow_announce)) : après chaque transition, elle demanderait à chaque garde des
transitions alors permises.

## Événements

`TicketOpened` suit chaque demande ouverte, `TicketAssigned` chaque assignation, et chaque déplacement qui retire la
demande à son responsable quand `move()` sait qui la déplace, les deux par identifiants seulement ;
les messages d'une demande sont les `MessageSent` de phil/conversation-bundle, et ses changements de statut les
événements du workflow.

## Le lien vers une demande dans un courriel

`TicketLinks::for($ticket, $recipient)`, ou `phil_helpdesk_link(ticket, recipient)` dans un gabarit Twig, écrit le lien
absolu vers une demande pour la personne à qui va un courriel : la page du demandeur pour son demandeur, celle des
agents pour toute autre personne. Un courriel lu sur un autre appareil ouvre la même demande là où son lecteur peut la
voir. Hors d'une requête, dans un worker, le routeur bâtit le lien sur `framework.router.default_uri`.

## Les pages

Les routes des demandeurs, de `config/routes.php` :

| Route | Chemin | Ce qu'elle montre |
|---|---|---|
| `phil_helpdesk_requests` | `/` | Les demandes du demandeur et leur statut |
| `phil_helpdesk_new` | `/new` | Le formulaire qui ouvre une demande : file, sujet, question |
| `phil_helpdesk_request` | `/{id}` | Une demande : sa file, son statut et sa conversation, les formulaires qui y répondent et la ferment |
| `phil_helpdesk_read` | `/{id}/read` | Soumise par le formulaire qui marque la conversation lue, jusqu'au dernier message montré |
| `phil_helpdesk_answer`, `phil_helpdesk_withdraw` | `/{id}/answer`, `/{id}/withdraw` | Soumises par ces formulaires |

Les routes des agents, de `config/routes_agents.php`, et greffées sur les tableaux de bord d'EasyAdmin :

| Route | Chemin | Ce qu'elle montre |
|---|---|---|
| `phil_helpdesk_desk` | `/` | Le bureau : les demandes des files de l'agent, filtrées par file, statut et « assignées à moi » |
| `phil_helpdesk_ticket` | `/{id}` | Une demande : son demandeur, sa file, son statut, son responsable et sa conversation, les formulaires qui y répondent, l'assignent, appliquent une transition et la déplacent |
| `phil_helpdesk_canned_reply` | `/{id}/canned-reply?reply=` | Une réponse type telle qu'elle est écrite pour la demande, et le formulaire qui l'envoie |
| `phil_helpdesk_reply`, `phil_helpdesk_assign`, `phil_helpdesk_transition`, `phil_helpdesk_move` | `/{id}/reply`, `/{id}/assign`, `/{id}/transition/{transition}`, `/{id}/move` | Soumises par ces formulaires |

Afficher une demande ne change rien : le contrôleur Stimulus de phil/conversation-bundle, quand l'application a les
[ressources de ce bundle](https://github.com/parler-haut-interagir-librement/conversation-bundle/blob/main/doc/fr/installation.md#les-ressources),
soumet le formulaire qui la marque lue à l'ouverture de la page ; sans lui, le demandeur presse son bouton.

Chaque formulaire est soumis avec le jeton CSRF sans état de Symfony `phil_helpdesk` ; une requête que le navigateur dit
provenir d'un autre site est refusée. Un changement refusé est dit sur la page, avec le statut 422. Les pages ne sont pas
mises en cache ; leurs libellés existent en anglais et en français, dans le domaine de traduction `phil_helpdesk`, où
les libellés des files sont aussi traduits.
