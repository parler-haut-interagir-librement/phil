<!-- phil-dev source-sha256=592ec84d53d4e5a64c849453218ea2a5548c62d2c1e9570ae22e2157a9d1df42 -->
# Intégrer une fonctionnalité

## La page d'une fiche

La page d'administration d'un membre, d'une commande ou d'une demande montre ses notes à côté de la fiche, jamais sur
une page que voit la personne :

```php
$record = new RecordRef('order', (string) $order->id());

$shown = $notes->notesOn($viewer, $record);   // pinned first, then newest first
$badge = $notes->count($viewer, $record);     // for a "Notes (3)" tab, without journaling a read
```

Un formulaire écrit une note à partir de ce qu'il reçoit, et la page propose de la modifier, de l'épingler et de la
supprimer :

```php
$note = $notes->add($viewer, $record, NoteDraft::fromArray($request->getPayload()->all()));
$notes->edit($viewer, $note->id, $newBody);
$notes->pin($viewer, $note->id);
$notes->delete($viewer, $note->id);
```

Un identifiant erroné donne `Exception\InvalidNote`, une note que le visiteur ne peut pas lire
`Exception\NoteNotFound`, une action qu'il ne peut pas faire `Exception\NoteAccessDenied`, une fiche pleine
`Exception\NoteLimitReached`.

Gardez les notes hors de tout ce qu'un membre atteint : les pages publiques, les notifications du membre lui-même,
l'index de recherche que les membres interrogent, et tout export sauf celui de ses données. Rendez-les dans les
gabarits d'administration seulement, derrière la politique, pour qu'aucune erreur de gabarit ne les montre à la
personne.

## La politique d'accès

L'application décide qui lit, écrit et gère les notes du personnel de chaque fiche par
`Contract\NoteAccessPolicyInterface`. Sur la sécurité de Symfony, une politique interroge le vérificateur
d'autorisation, pour que les voteurs de l'application, ou les relations de `phil/resource-permissions`, décident :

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

Chaque réponse tient seule : un membre qui peut écrire sans pouvoir lire ne voit pas ce qu'il a écrit. La politique
peut changer selon le type de fiche — le soutien lit les commandes, les modérateurs lisent les membres — puisque chaque
appel reçoit la fiche.

## Le journal d'audit et qui a consulté les notes

Le diffuseur reçoit `NoteAdded`, `NoteEdited`, `NoteDeleted`, `NotePinned` et `NoteUnpinned`, chacun avec la note, le
type et l'identifiant de la fiche, la portée et le membre qui a agi, et `NotesViewed` après chaque lecture des notes du
personnel d'une fiche. Un écouteur les écrit dans le journal de `phil/audit-bundle`, ou dans celui de l'application :

```php
#[AsEventListener]
public function onViewed(NotesViewed $event): void
{
    $this->journal->record('notes.viewed', $event->member, $event->recordType.':'.$event->recordId);
}
```

Lire ses propres notes personnelles ne diffuse rien. Les événements ne portent jamais de corps : un journal garde qui
a fait quoi, pas ce que dit la note.

## Mentionner un collègue

La librairie ne lit pas le corps pour y chercher des mentions. Un bundle écoute `NoteAdded` pour les notes du
personnel, lit la note, et passe son corps à `phil/mentions-bundle`, en ne gardant que les collègues que la politique
laisse lire la fiche.

## Conservation

Une tâche planifiée supprime les notes modifiées pour la dernière fois depuis plus longtemps que le site les garde :

```php
$deleted = $notes->expire(new DateInterval('P2Y'));                    // every note
$deleted = $notes->expire(new DateInterval('P2Y'), keepPinned: true);  // warnings stay while pinned
```

`NotesExpired` donne le compte et le moment avant lequel les notes sont parties. Un site inscrit sa durée de
conservation dans son registre des traitements.

## Les données d'un membre et l'effacement

L'export des données d'un membre prend ce que la librairie garde sur lui : toutes les notes qu'il a écrites, des deux
portées, et, quand l'application nomme la fiche qui représente le membre, les notes du personnel sur elle, sans le nom
du personnel qui les a écrites :

```php
$data['admin_notes'] = $notes->exportOf($member, new RecordRef('member', $member));
```

Les notes personnelles d'autres membres sur cette fiche leur appartiennent, et restent hors de l'export. Quand le
compte est effacé, `forgetMember()` supprime ses notes personnelles et retire son nom des notes du personnel qu'il a
écrites, qui restent avec les fiches. Quand une fiche est effacée, `forgetRecord()` supprime toutes ses notes.
