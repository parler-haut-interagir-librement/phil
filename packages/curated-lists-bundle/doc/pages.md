# The pages

The pages are off until the application turns them on. They show the items of a list through the application's
`ItemPresenterInterface`, which they need:

```yaml
# config/packages/phil_curated_lists.yaml
phil_curated_lists:
    item_presenter: App\Lists\ItemPresenter
    pages:
        enabled: true
        layout: 'base.html.twig'
        directory: App\Lists\Members
        member_finder: App\Lists\MemberFinder
```

```yaml
# config/routes/phil_curated_lists.yaml
phil_curated_lists:
    resource: '@PhilCuratedListsBundle/config/routes.php'
    prefix: /lists
```

They need `symfony/security-bundle`, `symfony/security-csrf`, `symfony/twig-bundle` and `symfony/translation`. The
layout declares two blocks the pages fill, `title` and `main`: a layout without a block `main`, as the one a new Symfony
application starts with, shows empty pages. The texts are in English and in French, in the domain `phil_curated_lists`.

| Route | Path | Who | What |
|---|---|---|---|
| `phil_curated_lists_index` | `/` | A member | The lists they own, those they curate with others, the invitations they answer, and the form of a new one |
| `phil_curated_lists_show` | `/{list}` | Whoever may see the list | The list and its entries; the owner changes it, invites its collaborators and deletes it, a collaborator leaves it |
| `phil_curated_lists_entry` | `/{list}/entries/{entry}` | A curator, or who added the entry | The note of the entry and its removal; for a curator, its place |
| `phil_curated_lists_add` | `/add/{type}/{item}` | A member | "Add to a list" |
| `phil_curated_lists_item` | `/with/{type}/{item}` | Anyone | "In these lists": the lists that hold the item, those the viewer may see |
| `phil_curated_lists_export` | `/{list}/export.md`, `/{list}/export.opml` | Whoever may see the list | The list as an attachment |

A private list answers 404 to whoever does not curate it, as a list that does not exist. Leave the page of a list, its
exports and "In these lists" open to visitors in the firewall; the pages ask for a signed-in member wherever one is
needed.

Every form carries the CSRF token `phil_curated_lists` and is refused when another site sends it. No page is kept in a
cache. Search engines are told to leave them all; `pages.indexed: true` lets them index the public lists.

## The items

The presenter answers for what it shows: it reads who is signed in when an item is not for everyone. An item it leaves
out is left out of a list with its note; the curators, and who added it, see an entry without a name, to take it off.
The count and the places include it, while an export numbers only what it shows. The pages "Add to a list" and "In these
lists" answer 404 for it.

The presenter is called once per item: 50 times for a page, up to 1,000 times for an export.

## Add to a list

Link both pages from an item's page:

```twig
<a href="{{ path('phil_curated_lists_add', {type: 'game', item: game.id}) }}">Add to a list</a>
<a href="{{ path('phil_curated_lists_item', {type: 'game', item: game.id}) }}">In these lists</a>
```

The page offers the lists the member curates that lack the item, a new private list by its title, and one note for
every list chosen. When a contribution policy opens the open lists, it also takes the address of someone's open list:
the address is read, never followed. Each list takes the item on its own: when one refuses, the page says why and the
additions already made stay.

The identifier of an item may hold a slash, a space or an accent. One with a segment `.` or `..`, such as `club/../go`,
has no page: Symfony makes no address from it, and `path()` throws.

In the application's own templates, the lists that hold an item and the public lists of a member:

```twig
{% for list in curated_lists_containing('game', game.id) %}
    <a href="{{ path('phil_curated_lists_show', {list: list.id}) }}">{{ list.definition.title }}</a>
{% endfor %}

{% for list in curated_lists_public_of(profile.id) %}
    <a href="{{ path('phil_curated_lists_show', {list: list.id}) }}">{{ list.definition.title }}</a>
{% endfor %}
```

`curated_lists_containing()` gives the public lists. A third argument, the signed-in member, adds the private lists they
curate: keep such a page out of shared caches.

## The members' names

Without a directory, the pages show identifiers. A service implementing `MemberDirectoryInterface` gives the names and
the profiles. A member it leaves out, gone or hidden from the viewer, is shown by their identifier to the curators of
the list and to nobody else, and cannot be invited. Visitors see the owner of a list, never its
collaborators nor who added an entry.

```php
use Phil\CuratedListsBundle\Application\Contract\MemberDirectoryInterface;
use Phil\CuratedListsBundle\Application\MemberCard;

final readonly class Members implements MemberDirectoryInterface
{
    public function __construct(private UserRepository $users)
    {
    }

    public function cards(array $members, ?string $viewer): array
    {
        $cards = [];

        foreach ($this->users->findBy(['publicId' => $members]) as $user) {
            $cards[$user->publicId] = new MemberCard($user->name, '/members/'.$user->slug);
        }

        return $cards;
    }
}
```

The address of a profile is a path of the site or an http(s) address; anything else is refused.

## The collaborators

The owner of a list types the identifier of a member to invite them to curate it. A service implementing
`MemberFinderInterface` lets them type a name instead:

```php
use Phil\CuratedListsBundle\Application\Contract\MemberFinderInterface;

final readonly class MemberFinder implements MemberFinderInterface
{
    public function __construct(private UserRepository $users)
    {
    }

    public function find(string $name, string $viewer): ?string
    {
        return $this->users->findOneBy(['username' => $name])?->publicId;
    }
}
```

The member invited answers from the page of their lists, where the invitation gives the title, the description and the
owner of the list. They have no right on the list before they accept: a private one still answers 404. Once they accept,
they may leave at any time. Until they answer, only the owner sees whom they invited, and may withdraw the invitation.

No page tells a member they are invited but that of their lists: listen to `CollaboratorInvited` to send them its address,
and to `CollaboratorAdded` and `InvitationRemoved` to tell the owner of the answer. The events are those of
`phil/curated-lists`.

Answer null for whom the owner may not reach, such as a member who blocks them: an owner may invite again a member who
declined. The form tells whether a name exists: limit how
often it is sent when names are not public.

## The signed-in member

The pages take the user identifier of the security token. When it is an email address, name in `pages.current_member` a
`CurrentMemberInterface` that gives the identifier the application uses for its members.
