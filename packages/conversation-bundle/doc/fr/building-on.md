<!-- phil-dev source-sha256=4ec4091fca652a40eb98ba1a2c768d32662423744a66b1907ddb465e230d6f74 -->
# Bâtir sur le bundle

Un paquet bâti sur les conversations — un service d'assistance dont les demandes sont des conversations,
`phil/live-chat` avec des visiteurs — emploie quatre choses que le bundle lui donne, et décide lui-même de l'accès.

## Conversations ouvertes

`startOpen()` démarre une conversation de groupe avec son seul auteur : une demande à un service d'assistance, un
clavardage avec un visiteur. Aucun réglage de réception ne s'applique, puisque personne d'autre n'y est encore.

```php
$request = $conversations->startOpen(ParticipantId::fromString('visitor-31'), 'Where is my order?', 'Ordered on Monday.');
```

Un paquet qui doit noter la conversation avant qu'elle existe tire l'identifiant par `ConversationId::generate()` et le
donne en quatrième argument.

## Rejoindre

`join()` fait entrer un participant dans une conversation de groupe, ou l'y ramène. Appelée sans `$by`, c'est la
décision du paquet lui-même — un agent qui prend une demande — et aucun réglage de réception ne s'applique ; appelée
avec un participant actif comme `$by`, les réglages du nouvel arrivant s'appliquent, comme lorsqu'un membre ajoute un
ami à un groupe.

```php
$conversations->join($request->id, ParticipantId::fromString('agent-4'));
$conversations->reply($request->id, ParticipantId::fromString('agent-4'), 'It left the warehouse this morning.');
```

Une fois entré, l'agent est un participant comme les autres : il écrit, lit, met en sourdine et quitte, et reçoit les
notifications et les mises à jour Mercure de la conversation.

## Lire sans en faire partie

`ConversationReader`, que `Conversations` implémente, lit une conversation, ses messages par page et ses participants
sans vérifier que le lecteur y participe : un agent qui lit les demandes de sa file avant d'en prendre une. Le paquet
vérifie l'accès avant de l'appeler.

```php
use Phil\ConversationBundle\Application\Contract\ConversationReader;

$conversation = $reader->conversation($id);
$messages = $reader->messages($id, 20);
$participants = $reader->participants($id);
```

## Suivre les messages

`MessageSent` et `ConversationStarted` informent un paquet de ce qui s'est passé, par des identifiants : un service
d'assistance remet une demande à ses agents quand le demandeur répond, un clavardage en direct avertit le personnel
qu'un visiteur a écrit.

## Fermer une conversation

Un participant écrit aussi depuis les pages du bundle, qui ne savent rien d'une demande fermée. Un `WritingGuard` est
consulté avant chaque message conservé dans une conversation qui existe, quel que soit l'appelant de `Conversations`, et
le refuse par `WritingRefused::closed()` : rien n'est écrit, et la page le dit avec le statut 422.

```php
use Phil\ConversationBundle\Application\Contract\WritingGuard;
use Phil\ConversationBundle\Domain\Exception\WritingRefused;

final readonly class ClosedOrders implements WritingGuard
{
    public function __construct(private Orders $orders) {}

    public function check(ConversationId $id, ParticipantId $author): void
    {
        if ($this->orders->isClosed($id->value)) {
            throw WritingRefused::closed();
        }
    }
}
```

Un service autoconfiguré qui l'implémente est consulté ; un bundle étiquette le sien `phil_conversation.writing_guard`.
Une garde qui a besoin de `Conversations` elle-même fermerait une boucle entre les deux : elle lit son propre dépôt.
