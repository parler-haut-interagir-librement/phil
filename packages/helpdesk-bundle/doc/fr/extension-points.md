<!-- phil-dev source-sha256=aabe2ddb49fec862360cc7bb46b5e350bc49c959fe4eb9f0ecfa2606e317e27c -->
# Points d'extension

Le bundle est dans ses versions `0.x` : les ports, le workflow, les événements et les services ci-dessous peuvent
changer dans une version mineure, ce que dit le journal des modifications. Ils sont destinés à être stables à partir de
la version `1.0`.

## `QueueAccess`

Si la personne connectée travaille une file, dans `Phil\HelpdeskBundle\Application\Contract`. `RoleQueueAccess` l'accorde
aux détenteurs de l'un quelconque des rôles de la file, par Symfony Security ; une application nomme son propre service
sous `phil_helpdesk.queue_access`.

```php
interface QueueAccess
{
    public function mayWork(Queue $queue): bool;
}
```

## `CannedReplies`

Les réponses types proposées pour une demande, et le texte de l'une d'elles. `TwigCannedReplies` lit les gabarits de la
configuration, `NoCannedReplies` n'en propose aucune ; voyez [Réponses types](canned-replies.md).

```php
interface CannedReplies
{
    /** @return list<CannedReply> */
    public function for(Ticket $ticket): array;

    public function render(string $id, Ticket $ticket, ?string $locale = null): string;
}
```

## Les ports de phil/conversation-bundle

Qui est connecté, `CurrentParticipant`, et les noms des participants, `ParticipantDirectory`, sont ceux de
phil/conversation-bundle : les demandeurs et les agents sont des participants des conversations.

`ClosedRequestGuard` est un `WritingGuard` de phil/conversation-bundle : il ferme la conversation d'une demande fermée.
`FollowMessages` écoute son `MessageSent` et appelle `Helpdesk::follow()`.

## Le workflow

`phil_helpdesk_ticket`, construit par `TicketWorkflow`, émet les événements du composant Workflow de Symfony par le
répartiteur d'événements de l'application : `workflow.phil_helpdesk_ticket.guard.<transition>` pour retenir une
transition, `…completed.<transition>` pour en suivre une. Voyez [Demandes](requests.md#le-workflow).

## `TicketRepository` et `MailThreadRepository`

Les dépôts des demandes et de leurs courriels, dans `Phil\HelpdeskBundle\Domain\Repository`, chacun avec son
implémentation DBAL. Un autre dépôt en implémente un et en reçoit l'alias. Le dépôt des demandes garde les instants en
UTC et lit les files en commençant par le dernier changement ; `add()` garde une nouvelle demande, et `change()` donne à
la fonction la demande lue sous un verrou, puis écrit sa file, son statut, son responsable et ses instants, jamais son
demandeur. `enter()`, `exit()`, `agents()` et `conversationsOfAgent()` notent les agents que le service d'assistance a
fait entrer dans les conversations. Le dépôt des courriels garde la première demande d'un courriel noté deux fois, et
rend la demande du premier identifiant qu'il connaît, dans l'ordre demandé ; `claim()` note un courriel et fait le
travail qu'il demande dans une seule transaction, ou ni l'un ni l'autre, et `ofRequests()` et `forgetRequests()` servent
à l'exportation et à l'effacement.

## Événements

`TicketOpened` et `TicketAssigned`, dans `Phil\HelpdeskBundle\Application\Event`, par identifiants seulement.

## Gabarits et traductions

Les pages sont les gabarits `@PhilHelpdesk/requests.html.twig`, `new.html.twig`, `request.html.twig`, `desk.html.twig`,
`ticket.html.twig` et `_status.html.twig`, qu'une application remplace dans `templates/bundles/PhilHelpdeskBundle/`, et
les mises en page que nomme la configuration. Leurs libellés, et ceux des files, sont dans le domaine de traduction
`phil_helpdesk` ; les textes de la notification sont dans `phil_notifications`.
