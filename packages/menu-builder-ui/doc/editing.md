# Editing

The route `phil_menu_builder_ui_index` lists the menus the person may edit, and `phil_menu_builder_ui_edit` opens one.
Nothing is public before the button *Save*.

## Moving an entry

An entry always moves with everything under it.

| Move | Button | On the handle |
|---|---|---|
| Before the entry above, at the same level | *Up* | Up arrow |
| After the entry below, at the same level | *Down* | Down arrow |
| Under the entry above, as its last one | *Under the entry above* | Right arrow |
| Out of the entry that holds it, just after it | *Out one level* | Left arrow |

In a page written from right to left, the left and right arrows are swapped. The handle can also be dragged: up and down
for the place, sideways for the level. Escape puts the entry back.

Each move is announced in a live region: the position, the level, and the entry above it. A button that can do nothing
stays reachable by the keyboard, and says why when it is pressed.

Removing an entry keeps what was under it, one level up.

Without JavaScript, there is no handle; every button sends the form, and the page is drawn again with the changes, not
yet saved. *Add*, *Search* and *Preview* always work this way.

## Who may edit

The pages ask Symfony's security for `phil_menu_builder_ui.attribute` on the `StoredMenu`. With a role, every person who
has it edits every menu. For a rule by menu, give the attribute of a voter:

```php
namespace App\Security;

use Phil\MenuBuilderUi\Application\StoredMenu;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, StoredMenu>
 */
final class MenuVoter extends Voter
{
    public function __construct(private readonly AccessDecisionManagerInterface $decisions)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return 'EDIT_MENU' === $attribute && $subject instanceof StoredMenu;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return 'footer' === $subject->name() && $this->decisions->decide($token, ['ROLE_EDITOR']);
    }
}
```

`MenuEditor` does not ask: check the access yourself when you call it from your own code.

## Before a save

- Each entry needs a label in the first language.
- Each destination must still exist. The page links to the entries to correct.
- Someone else must not have saved the menu since the page was opened. Otherwise nothing is saved, and the page keeps the
  changes on the screen for them to be redone on the new version.

## Limits

| What | Limit |
|---|---|
| Entries of a menu | 200 |
| Levels | 5, or the `$maxLevels` of the menu |
| A label | 200 characters |

PHP drops the fields of a form beyond `max_input_vars`, 1000 by default. An entry takes two fields and one for each
language: 200 entries fit with two languages, about 80 with ten. The page warns before the limit, and refuses a menu that
arrives without its end rather than save half of it.
