<!-- phil-dev source-sha256=19205ae51af1c9c76aa433dedc62a57b8b2f9b15032e0b898cf392ea4a9246ef -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les notes ailleurs | Implémentez `Contract\AdminNotesStoreInterface` et passez-le à `AdminNotes`. |
| Décider qui lit, écrit et gère les notes du personnel | Implémentez `Contract\NoteAccessPolicyInterface` et passez-la à `AdminNotes`. |
| Journaliser chaque changement | Écoutez `Event\NoteAdded`, `Event\NoteEdited`, `Event\NoteDeleted`, `Event\NotePinned` et `Event\NoteUnpinned`. |
| Journaliser qui a consulté les notes d'une fiche | Écoutez `Event\NotesViewed`. |
| Avertir les collègues qu'une note mentionne | Écoutez `Event\NoteAdded`, lisez la note et passez son corps à un service de mentions. |
| Consigner une passe de conservation | Écoutez `Event\NotesExpired`. |
| Lire une note depuis un formulaire, une requête d'API ou un import | Passez le tableau à `NoteDraft::fromArray()`. |
| Figer le temps | Passez une horloge PSR-20. |

## Implémenter le magasin

- Gardez les notes dans une table indexée par identifiant, avec le type et l'identifiant de la fiche, la portée,
  l'auteur, le corps, et les moments d'écriture, de modification et d'épinglage. Indexez-la par fiche, portée et
  auteur, pour `notesOn()` et `countOn()`, par auteur, pour `notesBy()` et `forgetAuthor()`, et par moment de
  modification, pour `deleteChangedBefore()`.
- `notesOn()` donne toutes les notes du personnel de la fiche quand l'auteur est null, ou les notes personnelles de cet
  auteur ; aucun ordre n'est demandé, la librairie trie. `countOn()` donne le même compte, et combien de ces notes sont
  épinglées.
- `save()` remplace une note de même identifiant. `deleteChangedBefore()` garde les notes épinglées quand on le lui
  demande.
- `forgetAuthor()` supprime les notes personnelles du membre et met à null l'auteur de ses notes du personnel, dans une
  seule transaction.
- La librairie vérifie chaque identifiant, chaque borne et chaque droit avant d'appeler le magasin : le magasin garde ce
  qu'on lui donne.
