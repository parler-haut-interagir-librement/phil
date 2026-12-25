<!-- phil-dev source-sha256=9320c89b39828c857126d95ed44c16fff3c5689cbb2b1a3a36613c4b3e4db99a -->
# Conversations

## Participants

Un participant est nommé par l'identifiant stable que l'application donne à ses membres : `ParticipantId::fromString()`
accepte de 1 à 190 caractères, sans espaces ni caractères de contrôle, et refuse un identifiant contenant `@` — une
adresse courriel change, et dit qui est la personne. Le même identifiant nomme la personne concernée de
phil/privacy-bundle.

## Démarrer une conversation

`Conversations` est le point d'entrée :

```php
use Phil\ConversationBundle\Application\Conversations;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;

$ada = ParticipantId::fromString('member-7');
$bob = ParticipantId::fromString('member-42');

// Direct: the two share one conversation, started the first time, taken up again afterwards.
$direct = $conversations->startDirect($ada, $bob, 'Is the lamp still for sale?');

// A group, its subject optional.
$group = $conversations->startGroup($ada, [$bob, ParticipantId::fromString('member-9')], 'Friday game', 'Who comes?');
```

Une conversation directe entre deux participants est unique : la personne qui écrit en premier la démarre, et un
`startDirect()` ultérieur, dans un sens ou dans l'autre, y écrit et ramène un participant qui l'avait quittée. Quand les
deux écrivent leur premier message au même instant, le dépôt refuse la seconde conversation, n'en garde rien et
`startDirect()` écrit dans celle que l'autre a démarrée ; un seul `ConversationStarted` est émis. Une conversation de
groupe contient de 2 à `limits.group_size` participants, son auteur compris ; les autres sont donnés une seule fois
chacun, l'auteur omis.

Un corps est rogné, ne peut pas être vide ni plus long que `limits.body_length` caractères ; un sujet est rogné, vide
signifie aucun, et il ne peut pas être plus long que `limits.subject_length`. Les octets qui ne sont pas de l'UTF-8 sont
remplacés avant tout, comme le fait `mb_scrub()`. Chaque refus lève `InvalidConversation`.

## Qui peut écrire à qui

Les `ReceptionSettings` de chaque participant disent qui peut démarrer une conversation avec lui —
`WhoCanWrite::Everyone`, la valeur par défaut, `Contacts`, tels que le `ContactRelation` de l'application les connaît,
ou `Nobody` :

```php
use Phil\ConversationBundle\Application\Reception;
use Phil\ConversationBundle\Domain\Reception\WhoCanWrite;

$reception->allow($bob, WhoCanWrite::Contacts);
```

Les blocages sont ceux de phil/user-blocks, dans le service que nomme
[`phil_conversation.user_blocks`](configuration.md#user_blocks) ; le bundle n'en garde aucun. Un participant est le
membre du même identifiant :

```php
use Phil\UserBlocks\UserBlocks;

$userBlocks->block('bob', 'ada');
```

Un blocage, dans un sens ou dans l'autre, refuse une nouvelle conversation entre les deux et tout message dans leur
conversation directe. Une mise en ignoré refuse les seuls messages du membre ignoré. Dans un groupe, l'auteur écrit
encore, mais n'est pas averti celui qui le bloque, l'ignore ou le met en sourdine, celui qu'il bloque, ni celui dont les
filtres cachent le message. Un message que les réglages refusent lève `WritingRefused`, dont le message ne dit pas
pourquoi, afin que personne n'apprenne qu'on l'a bloqué. Qui peut démarrer une conversation s'applique au démarrage et
quand un participant fait entrer quelqu'un dans un groupe ; une conversation déjà en cours n'est pas fermée par un
changement de réglages.

## Écrire et lire

```php
$message = $conversations->reply($direct->id, $bob, 'It is!');

$page = $conversations->thread($direct->id, $ada);                  // the latest messages, oldest first
$older = $conversations->thread($direct->id, $ada, 20, $page[0]->sequence());
$conversations->markRead($direct->id, $ada, end($page)->sequence()); // read up to the last message shown
```

Seuls les participants actifs d'une conversation la lisent et y écrivent ; toute autre personne, comme une conversation
qui n'existe pas, rencontre `NotAParticipant`, la même pour les deux. Chaque message a une séquence, donnée quand il est
conservé, qui ordonne la conversation et sert de curseur aux pages. Un message dont les données de l'auteur ont été
effacées garde sa place, avec un auteur et un corps nuls, et la conversation qu'il a ouverte perd son sujet.
`markRead()` marque la conversation comme lue jusqu'à la séquence donnée, jamais au-delà du dernier message, ou jusqu'au
dernier message sans séquence : un message arrivé après la page montrée reste non lu.

Lire, mettre en sourdine, quitter et écrire ne changent chacun que leur part d'une participation : une page qui marque
une conversation comme lue au moment où son lecteur la quitte ne l'y ramène pas. Un message et l'effacement de son
auteur passent l'un après l'autre : l'effacement vide le message, ou le message est refusé par `NotAParticipant`.

## La boîte de réception

```php
$inbox = $conversations->inbox($ada);                                // latest message first
$next = $conversations->inbox($ada, 20, end($inbox)->conversation->lastSequence());
$count = $conversations->unreadConversations($ada);
```

Chaque `InboxEntry` contient la conversation, la place du participant dans celle-ci, et le nombre de messages des autres
arrivés depuis sa dernière lecture. Le message d'un participant marque la conversation comme lue jusqu'à lui.

## Sourdine et départ

`mute()` garde la conversation dans la boîte de réception mais n'en notifie rien ; `mute($id, $participant, false)` la
refait entendre. `leave()` la retire de la boîte de réception, et ses nouveaux messages ne sont pas reçus ; une
conversation directe revient quand l'autre participant écrit de nouveau, un groupe non.

## Événements

Chaque conversation démarrée émet `ConversationStarted`, et chaque message conservé `MessageSent`, par le répartiteur
d'événements de l'application. Les deux ne portent que des identifiants, jamais un sujet ni un corps. `MessageSent`
nomme les participants actifs qui reçoivent le message, et parmi eux ceux à notifier : qui n'ont pas mis la conversation
en sourdine et qu'aucune mesure de phil/user-blocks n'en écarte.

```php
use Phil\ConversationBundle\Application\Event\MessageSent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final class CountMessages
{
    public function __invoke(MessageSent $event): void
    {
        // $event->conversation, $event->message, $event->sequence, $event->author, $event->recipients, $event->notified
    }
}
```

## Les pages

Une fois les routes importées, le bundle sert, pour le participant connecté :

| Route | Chemin | Ce qu'elle montre |
|---|---|---|
| `phil_conversation_inbox` | `/` | La boîte de réception, son compte de non lus et le lien vers les conversations plus anciennes |
| `phil_conversation_start` | `/new/{participant}` | Le formulaire qui écrit à un membre, sa conversation directe démarrée ou reprise |
| `phil_conversation_thread` | `/{id}` | Une conversation, son formulaire de réponse, le formulaire qui la marque comme lue, les formulaires qui la mettent en sourdine ou la quittent et ceux qui bloquent les autres |
| `phil_conversation_messages` | `/{id}/messages` | Les derniers messages seuls, que le temps réel recharge |
| `phil_conversation_read` | `/{id}/read` | Soumise par le formulaire qui la marque comme lue, jusqu'au message `up_to` que la page a montré |
| `phil_conversation_reply` | `/{id}/reply` | Soumise par le formulaire de réponse |
| `phil_conversation_mute` | `/{id}/mute` | Soumise par le formulaire qui met en sourdine |
| `phil_conversation_leave` | `/{id}/leave` | Soumise par le formulaire qui quitte |
| `phil_conversation_settings` | `/settings` | Les réglages de réception et le formulaire qui les change, les personnes bloquées et les formulaires qui les débloquent |

Un lien vers le profil d'un membre lui écrit par `path('phil_conversation_start', {participant: member.id})`. Chaque
formulaire est soumis avec le jeton CSRF sans état de Symfony `phil_conversation` ; une requête que le navigateur dit
provenir d'un autre site est refusée. Montrer une conversation ne la marque pas comme lue, puisqu'une page qu'une
requête d'un autre site charge ne doit rien changer : le contrôleur Stimulus `phil--conversation-bundle--thread` soumet
le formulaire qui la marque comme lue à l'ouverture de la page, et le formulaire reste un bouton sans JavaScript. Un
message refusé est dit sur la page, avec le statut 422 ; une conversation à laquelle le participant ne participe pas est
introuvable. Les pages ne sont pas mises en cache. Leurs libellés existent en anglais et en français, dans le domaine de
traduction `phil_conversation`.
