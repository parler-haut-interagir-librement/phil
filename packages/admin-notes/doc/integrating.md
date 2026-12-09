# Integrating a feature

## The page of a record

The administration page of a member, an order or a request shows its notes beside the record, never on a page the
person sees:

```php
$record = new RecordRef('order', (string) $order->id());

$shown = $notes->notesOn($viewer, $record);   // pinned first, then newest first
$badge = $notes->count($viewer, $record);     // for a "Notes (3)" tab, without journaling a read
```

A form writes a note from what it receives, and the page offers to edit, pin and delete it:

```php
$note = $notes->add($viewer, $record, NoteDraft::fromArray($request->getPayload()->all()));
$notes->edit($viewer, $note->id, $newBody);
$notes->pin($viewer, $note->id);
$notes->delete($viewer, $note->id);
```

A wrong identifier is `Exception\InvalidNote`, a note the viewer may not read `Exception\NoteNotFound`, an action they
may not take `Exception\NoteAccessDenied`, a full record `Exception\NoteLimitReached`.

Keep the notes out of everything a member reaches: public pages, the member's own notifications, the search index
members query, and any export but the export of their data. Render them in administration templates only, behind
the policy, so that no template mistake shows them to the person.

## The access policy

The application decides who reads, writes and manages the staff notes of each record through
`Contract\NoteAccessPolicyInterface`. On Symfony's security, a policy asks the authorization checker, so the voters of
the application, or `phil/resource-permissions` relations, decide:

```php
use Phil\AdminNotes\Contract\NoteAccessPolicyInterface;
use Phil\AdminNotes\RecordRef;

final readonly class RolePolicy implements NoteAccessPolicyInterface
{
    public function __construct(private Roles $roles)
    {
    }

    public function mayRead(string $member, RecordRef $record): bool
    {
        return $this->roles->has($member, 'support') || $this->roles->has($member, 'moderator');
    }

    public function mayWrite(string $member, RecordRef $record): bool
    {
        return $this->mayRead($member, $record);
    }

    public function mayManage(string $member, RecordRef $record): bool
    {
        return $this->roles->has($member, 'admin');
    }
}
```

Each answer stands alone: a member who may write but not read cannot see what they wrote. The policy may differ by
record type — support reads orders, moderators read members — since each call receives the record.

## The audit log and who consulted the notes

The dispatcher receives `NoteAdded`, `NoteEdited`, `NoteDeleted`, `NotePinned` and `NoteUnpinned`, each with the
note, the record's type and identifier, the scope and the member who acted, and `NotesViewed` after each read of a
record's staff notes. A listener writes them to `phil/audit-bundle`'s journal, or to the application's own:

```php
#[AsEventListener]
public function onViewed(NotesViewed $event): void
{
    $this->journal->record('notes.viewed', $event->member, $event->recordType.':'.$event->recordId);
}
```

Reading one's own personal notes dispatches nothing. The events never carry a body: a log keeps who did what, not
what the note says.

## Mentioning a colleague

The library does not read the body for mentions. A bundle listens to `NoteAdded` for staff notes, reads the note, and
hands its body to `phil/mentions-bundle`, keeping only the colleagues the policy lets read the record.

## Retention

A scheduled task deletes the notes last changed longer ago than the site keeps them:

```php
$deleted = $notes->expire(new DateInterval('P2Y'));                    // every note
$deleted = $notes->expire(new DateInterval('P2Y'), keepPinned: true);  // warnings stay while pinned
```

`NotesExpired` gives the count and the moment before which notes went. A site writes its retention in its record of
processing activities.

## A member's data and erasure

The export of a member's data takes what the library keeps on them: every note they wrote, of both scopes, and, when
the application names the record that stands for the member, the staff notes on it, without the names of the staff
who wrote them:

```php
$data['admin_notes'] = $notes->exportOf($member, new RecordRef('member', $member));
```

Other members' personal notes on that record are theirs, and stay out. When the account is erased,
`forgetMember()` deletes their personal notes and takes their name off the staff notes they wrote, which stay with
the records. When a record is erased, `forgetRecord()` deletes every note on it.
