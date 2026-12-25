<!-- phil-dev source-sha256=dadfa416e8729528c1a801b37236e1657343df6068b9a257d4696937f8431253 -->
# Points d'extension

Le bundle est dans ses versions `0.x` : les ports, les événements et les services ci-dessous peuvent changer dans une
version mineure, ce que dit le journal des modifications. Ils sont destinés à être stables à partir de la version `1.0`.

## `CurrentParticipant`

Qui lit et écrit dans la requête servie, dans `Phil\ConversationBundle\Application\Contract` ; nul quand personne n'est
connecté, et les pages sont alors refusées. `SecurityCurrentParticipant` lit l'identifiant de l'utilisateur de Symfony
Security et le refuse quand il contient un `@` ; une application dont les membres se connectent avec leur adresse
courriel nomme son propre service sous `phil_conversation.current_participant`.

```php
interface CurrentParticipant
{
    public function current(): ?ParticipantId;
}

final readonly class MemberParticipant implements CurrentParticipant
{
    public function __construct(private Security $security) {}

    public function current(): ?ParticipantId
    {
        $user = $this->security->getUser();

        return $user instanceof Member ? ParticipantId::fromString($user->publicId()) : null;
    }
}
```

## `ParticipantDirectory`

Le nom que les pages et les libellés de notification montrent pour un participant. `IdentifierDirectory` montre
l'identifiant.

```php
interface ParticipantDirectory
{
    public function displayName(ParticipantId $participant): string;
}
```

## `ContactRelation`

Si deux participants sont des contacts, pour ceux qui ne reçoivent de nouvelles conversations que de leurs contacts.
`NoContacts` n'en connaît aucun.

```php
interface ContactRelation
{
    public function areContacts(ParticipantId $one, ParticipantId $other): bool;
}
```

## `ParticipantInteractions` et `BlockList`

Qui peut écrire à qui, et qui est averti, selon les mesures que les membres prennent les uns envers les autres ; et les
personnes qu'un participant bloque, que les pages montrent et changent. `UserBlocksInteractions` lit les deux dans
phil/user-blocks, au service que nomme [`user_blocks`](configuration.md#user_blocks). Une application qui garde ses
blocages ailleurs fait des deux un alias de son propre service ; avec `ParticipantInteractions` seul, et sans service de
phil/user-blocks, les pages ne proposent aucun blocage.

```php
interface ParticipantInteractions
{
    public function mayWrite(ParticipantId $author, ParticipantId $recipient): bool;

    /**
     * @param list<ParticipantId> $recipients
     *
     * @return list<ParticipantId>
     */
    public function toNotify(ParticipantId $author, array $recipients, string $body): array;
}

interface BlockList
{
    public function block(ParticipantId $participant, ParticipantId $other): void;

    public function unblock(ParticipantId $participant, ParticipantId $other): void;

    /** @return list<ParticipantId> */
    public function blockedBy(ParticipantId $participant): array;
}
```

## `MessageSealer`

Scelle et ouvre les sujets et les corps, liés à leur contexte, et nomme la clé maîtresse courante.
`KeyManagementMessageSealer` emploie le composant KeyManagement de Symfony ; une application qui fait de `MessageSealer`
un alias de son propre service le garde, et le bundle n'appelle alors jamais le composant. Un sceau maison garde les
garanties du [Chiffrement au repos](encryption.md) : un texte lié à son contexte, sa clé maîtresse nommée, une version
dans son format.

```php
interface MessageSealer
{
    public function seal(#[SensitiveParameter] string $text, string $context): string;

    public function open(string $sealed, string $context): string;

    public function currentKey(): string;
}
```

## `WritingGuard`

Consultée avant chaque message conservé dans une conversation qui existe, par l'étiquette
`phil_conversation.writing_guard` ; voyez [Fermer une conversation](building-on.md#fermer-une-conversation).

```php
interface WritingGuard
{
    /** @throws WritingRefused */
    public function check(ConversationId $id, ParticipantId $author): void;
}
```

## `ConversationReader`

Les conversations lues sans la vérification du participant, pour les paquets bâtis sur le bundle ; voyez
[Bâtir sur le bundle](building-on.md). `Conversations` l'implémente, et le conteneur en fait un alias.

## `ConversationRepository` et `ReceptionRepository`

Les dépôts, dans `Phil\ConversationBundle\Domain\Repository`, avec leurs implémentations DBAL. Un autre dépôt
implémente les deux interfaces et en reçoit l'alias ; il scelle les textes au repos, garde les instants en UTC et donne
à chaque message une séquence qui ordonne les conversations.

Chaque méthode de `ConversationRepository` écrit une action : `start()` une conversation, ses participants et son
premier message ensemble, `append()` un message suivant, `join()`, `rejoin()`, `read()`, `mute()` et `leave()` une part
d'une participation. `start()` ne garde rien et lève `DirectConversationExists` quand les deux participants d'une
conversation directe en partagent déjà une. `append()` vérifie que l'auteur est encore actif dans la transaction qui
garde le message, et lève sinon `NotAParticipant` ; `join()` seul ajoute un participant.

## Événements

`ConversationStarted` et `MessageSent`, dans `Phil\ConversationBundle\Application\Event`, émis par le répartiteur
d'événements de l'application ; voyez [Conversations](conversations.md#événements). Les deux ne portent que des
identifiants.

## Gabarits et traductions

Les pages sont les gabarits `@PhilConversation/inbox.html.twig`, `thread.html.twig`, `_messages.html.twig`,
`start.html.twig` et `settings.html.twig`, qu'une application remplace dans `templates/bundles/PhilConversationBundle/`,
et la mise en page que nomme `phil_conversation.layout`. Leurs libellés sont dans le domaine de traduction
`phil_conversation`.

Les libellés qui suivent un nombre — `inbox.unread`, `inbox.new` — sont dans le catalogue
`phil_conversation+intl-icu`, en ICU MessageFormat : une application les redéfinit dans son propre
`translations/phil_conversation+intl-icu.<locale>.*`, où `{count}` choisit la forme du pluriel et `#` l'écrit.

Le titre et le corps de la notification sont dans le domaine `phil_notifications` de phil/notifications-bundle, le corps
dans son catalogue ICU `phil_notifications+intl-icu` ; une application les redéfinit sous les mêmes noms.
