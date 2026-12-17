# Automatic sources

**State: implemented and tested.** Four sources record events by themselves, each behind its own key under
`phil_audit.sources` and off by default. Each writes through the `AuditTrail`, so it needs `serializer`; turning one on
without it, or without the component it listens to, fails the container build. Every row they write is chained,
anchored and verified like any other.

```yaml
phil_audit:
    serializer: App\Audit\CanonicalSerializerV1
    transaction_id: true
    sources:
        doctrine:
            segment: entities                       # the default
            ignore: [updatedAt]                     # fields left out of every entity
            personal_values: App\Audit\PersonalValues   # a PersonalValueKeeper; null, salts are dropped
        security: { segment: security }
        console: { segment: console, exclude: ['app:heartbeat'] }
        messenger: { segment: messages, exclude: ['App\Message\Ping'] }
```

None of them writes a personal value in clear. An account is named by its `AuditActor` identifier, never by its
e-mail address; a command by its name, never its arguments; a message by its class, never its content.

## Doctrine

The changes of entities that implement `Auditable`, recorded once a flush succeeds, by the current actor:

| Action | Subject | Payload |
|---|---|---|
| `entity.<type>.created` | The subject the entity names after the flush, its identifier known | `<field>.new` for each field set |
| `entity.<type>.updated` | The subject the entity names | `<field>.old` and `<field>.new` for each field changed |
| `entity.<type>.deleted` | The subject the entity named before the flush | None |

The action is cut to 64 characters. The changes are collected in `onFlush` — the identifier of a removed entity is
gone after the flush — and written in `postFlush`, after the transaction of the flush: a flush that fails records
nothing.

- **Ignored fields.** A property marked `#[AuditIgnore]`, or a field named in `ignore`, is left out. An update that
  changes ignored fields only, such as a timestamp touched on every save, records no row.
- **Personal fields.** A property marked `#[AuditPersonal]` is written as the hexadecimal salted commitment of its
  value ([commitments-and-erasure.md](commitments-and-erasure.md)), one salt per row and per side. The salt and the value
  go to the `PersonalValueKeeper` named by `personal_values`, with the row and the payload key, such as `email.new`;
  the application keeps them where it can erase them. Without a keeper, the salt is dropped as the row is written:
  the field is erased from the start, and the commitment shows only that the value changed. A personal value that is
  `null` stays `null`.
- **Embeddables.** A field of an embeddable, such as `address.city`, takes the mark of the property that holds it.
- **Values.** An instant to the microsecond with its offset; an enumeration by its value, or its name; an `Auditable`
  entity by `type:id`; a `Stringable` as a string; a list or a map in JSON; any other object as `null`. To-many
  collections are not followed.
- **Marks up the hierarchy.** The private properties of a mapped superclass are read; the closest declaration wins.

```php
use Phil\AuditBundle\Application\Attribute\AuditIgnore;
use Phil\AuditBundle\Application\Attribute\AuditPersonal;

#[ORM\Entity]
class Customer implements Auditable
{
    #[ORM\Column] #[AuditPersonal] public string $email;
    #[ORM\Column] #[AuditIgnore] public int $loginCount = 0;
    // …
}
```

## Security

| Action | Actor | Subject | Payload |
|---|---|---|---|
| `security.login` | The account logged in | — | `firewall`, `authenticator` |
| `security.login_failure` | Nobody: the identifier typed is often an e-mail address | — | `firewall`, `authenticator`, `reason` (the generic message key, such as `Invalid credentials.`) |
| `security.logout` | The account logged out | — | — |
| `security.switch_user` | The impersonator | The account taken (`account`) | — |
| `security.switch_user_exit` | The account given back | The same | — |

A user that does not implement `AuditActor` is named by nobody.

### Under an account taken

Every event recorded while a `SwitchUserToken` is in the token storage — by a source or by the application, the
`security.switch_user_exit` included — carries in its payload `impersonator_identifier`, the `AuditActor` identifier of
the account that switched, beside the actor, which is the account taken. A payload that already has an
`impersonator_identifier` keeps its own. An impersonator that does not implement `AuditActor` is not named. The field
is inside the row hash like every field. Another way of switching names its impersonator by aliasing
`ImpersonatorResolver` to the application's own service ([integrations.md](integrations.md)).

## Console

`console.command` at the end of each command, by the current actor: `command`, `exit_code` and `signal`, the signal
that interrupted it or `null`. The names in `exclude` are not recorded, nor a command without a name.

## Messenger

| Action | Payload |
|---|---|
| `messenger.sent` | `message`, `transports` (their names, separated by commas) |
| `messenger.handled` | `message`, `receiver` |
| `messenger.failed` | `message`, `receiver`, `error` (the class of the handler's own exception), `will_retry` |

`message` is the class. The classes in `exclude`, and their subclasses, are not recorded, nor the bundle's own
`AuditRecorded`: each row would dispatch another.

## One unit of work

With `transaction_id: true`, the payload of every event the `AuditTrail` records — by a source or by the application —
carries `transaction_id`: 128 random bits in hexadecimal, the same for every event of one main request (from
`kernel.request` to `kernel.terminate`), one console command, or one message a worker handles. Units nest: the
messages of `messenger:consume` each have their own, and the command's comes back after each. A payload that already
has a `transaction_id` keeps its own. The field is inside the payload, so inside the row hash: it cannot be changed
without breaking the chain.

A message sent to a transport carries the unit of work that sent it in a `TransactionStamp`, and the worker that
handles it opens that same unit: the events of the handling, and the messages it sends in turn, carry the
`transaction_id` of the request, command or message that started it all. A message stamped already keeps its stamp
when it is sent again for a retry. A stamp that is not an identifier of 1 to 64 letters, digits, `.`, `_`, `:` or `-`
— a transport is not trusted — opens a unit of its own. `AuditQuery::inTransaction()` reads every row of one unit
([reading.md](reading.md#one-unit-of-work)).
