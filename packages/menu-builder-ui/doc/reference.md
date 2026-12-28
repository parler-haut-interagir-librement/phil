# Reference

Every public type of the package, with its role. The names are under `Phil\MenuBuilderUi\`.

| Type | Role |
|---|---|
| `Application\StoredMenu` | A menu people edit, shown by `phil/menu-bundle` |
| `Application\MenuEditor` | Opens a menu, checks it, saves it, puts it back to its default |
| `Application\MenuDraft` | A menu opened: its outline and its revision |
| `Application\StartingOutline` | The default menu as an outline |
| `Application\OutlineItems` | The items of `phil/menu-bundle` for an outline, in a language |
| `Application\Destinations` | The destinations of every provider |
| `Application\DestinationChoices` | Those listed in the editor, and whether there are others |
| `Application\FixedDestinations` | Destinations written in the configuration |
| `Application\Contract\DestinationProvider` | The places of the application a menu may lead to |
| `Application\Contract\MenuAccess` | Who may edit a menu |
| `Application\Event\MenuSaved` | A menu was saved |
| `Application\Event\MenuReset` | A menu was put back to its default |
| `Domain\ValueObject\MenuOutline` | The entries of a menu from top to bottom, and their moves |
| `Domain\ValueObject\OutlineEntry` | An entry: its key, its depth, its labels, its destination |
| `Domain\ValueObject\EntryPlace` | Its position, its level, and the entry that holds it |
| `Domain\ValueObject\EntryProblem` | What must be corrected in an entry |
| `Domain\ValueObject\Destination` | A route or an address, with its identifier and its title |
| `Domain\Enum\Move` | Up, down, in, out |
| `Domain\Model\StoredOutline` | The row of a menu |
| `Domain\Repository\OutlineRepository` | Keeps the outlines |
| `Domain\Exception\MenuBuilderException` | What the package refuses, with a message to translate |
| `Domain\Exception\InvalidOutline` | An entry, an outline or a destination that cannot be |
| `Domain\Exception\MenuRefused` | Entries to correct before a save |
| `Domain\Exception\MenuConflict` | Someone else saved the menu in the meantime |
| `Infrastructure\Doctrine\BinaryKeysListener` | The identifiers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Infrastructure\Doctrine\DoctrineOutlineRepository` | The outlines with Doctrine |
| `Infrastructure\Security\SecurityMenuAccess` | Asks Symfony's security |
| `Infrastructure\Http\MenuBuilderController` | The pages |
