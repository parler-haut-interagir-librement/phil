<!-- phil-dev source-sha256=63405003449b9824d4f38998c5104d27909b464e698d9c54dcfbe6984c4b3ade -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/admin-notes` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-09

### Ajouté

- `AdminNotes`, le service : `add()`, `edit()`, `delete()`, `pin()`, `unpin()`, `get()`, `notesOn()`, `count()`,
  `expire()`, `exportOf()`, `forgetMember()` et `forgetRecord()` ; cinq cents notes par fiche et par portée, trois
  épinglées, des pages de 1 à 100 notes.
- `NoteDraft` : un corps de 1 à 5 000 caractères de texte brut, rogné, fins de ligne en `\n`, sans caractère de
  contrôle sauf le saut de ligne, et une portée ; `fromArray()` le lit strictement, `toArray()` le redonne.
- `Scope` : personnel, lue par qui la politique d'accès laisse, ou personnelle, lue par son auteur seul.
- `Note`, une note gardée : son identifiant, un ULID, sa fiche, sa portée, son auteur, son corps, et quand elle a été
  écrite, modifiée et épinglée ; `isPinned()`, `isEdited()`, `withBody()`, `withPinnedAt()`, `withoutAuthor()`,
  `toArray()`.
- `RecordRef`, une fiche de l'application par type et identifiant, jamais copiée ; `key()`, `equals()`.
- `Contract\NoteAccessPolicyInterface`, consultée pour savoir si un membre lit, écrit ou gère les notes du personnel
  d'une fiche, et `StaffListPolicy`, une liste de personnel et de gestionnaires.
- Une note que le membre ne peut pas lire se lit comme aucune note : `Exception\NoteNotFound` dans les deux cas.
- Les notes épinglées d'abord, la dernière épinglée en tête, puis les autres des plus récentes aux plus anciennes ; la
  page suivante commence après une note.
- `Contract\AdminNotesStoreInterface` et `InMemoryAdminNotesStore`.
- `Identifier`, les vérifications des membres et des identifiants de notes.
- Les événements `NoteAdded`, `NoteEdited`, `NoteDeleted`, `NotePinned`, `NoteUnpinned` et `NotesViewed`, avec des
  identifiants seulement, et `NotesExpired`, avec un compte.
- La conservation, `expire()`, qui peut garder les notes épinglées ; l'export des données d'un membre, sans le nom du
  personnel ; l'oubli d'un membre ou d'une fiche.
- Les exceptions `InvalidNote`, `NoteNotFound`, `NoteAccessDenied` et `NoteLimitReached`, sous
  `Exception\AdminNotesExceptionInterface`.
- La cible de fuzz `admin-note-draft` et le banc `AdminNotesBench`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
