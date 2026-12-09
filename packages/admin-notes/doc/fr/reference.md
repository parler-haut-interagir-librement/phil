<!-- phil-dev source-sha256=306dfcd02be11f52d30cebed0355efcb2126319fada9e33fea54a9e7d09bb9a1 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `AdminNotes` | Le service : `add()`, `edit()`, `delete()`, `pin()`, `unpin()`, `get()`, `notesOn()`, `count()`, `expire()`, `exportOf()`, `forgetMember()`, `forgetRecord()`. |
| `NoteDraft` | Ce qu'un membre demande d'écrire : un corps et une portée ; `fromArray()`, `toArray()`, `body()`. |
| `Note` | Une note gardée : identifiant, fiche, portée, auteur, corps, moments d'écriture, de modification et d'épinglage ; `isPinned()`, `isEdited()`, `withBody()`, `withPinnedAt()`, `withoutAuthor()`, `toArray()`. |
| `Scope` | Personnel ou personnelle. |
| `RecordRef` | Une fiche de l'application par type et identifiant ; `key()`, `equals()`. |
| `Identifier` | Les vérifications des membres et des identifiants de notes. |
| `Contract\NoteAccessPolicyInterface`, `StaffListPolicy` | Qui lit, écrit et gère les notes du personnel d'une fiche ; une liste de personnel et de gestionnaires. |
| `Contract\AdminNotesStoreInterface`, `InMemoryAdminNotesStore` | Où les notes sont gardées. |
| `Event\NoteAdded`, `Event\NoteEdited`, `Event\NoteDeleted` | Diffusés après qu'une note est écrite, modifiée ou supprimée, avec des identifiants seulement. |
| `Event\NotePinned`, `Event\NoteUnpinned` | Diffusés après qu'une note est épinglée ou désépinglée, avec des identifiants seulement. |
| `Event\NotesViewed` | Diffusé après qu'un membre a lu les notes du personnel d'une fiche. |
| `Event\NotesExpired` | Diffusé après que la conservation a supprimé des notes, avec leur compte. |
| `Exception\AdminNotesExceptionInterface` | Toutes les exceptions du paquet. |
| `Exception\InvalidNote` | Un membre, un identifiant, une fiche, un corps, une portée, une taille de page ou un tableau refusés. |
| `Exception\NoteNotFound` | Aucune note de ce nom, ou une note que le membre ne peut pas lire. |
| `Exception\NoteAccessDenied` | Le membre ne peut pas faire cela aux notes de la fiche, sans raison donnée. |
| `Exception\NoteLimitReached` | Le plus de notes, ou de notes épinglées, pour une fiche. |
