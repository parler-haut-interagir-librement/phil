# The pages

The pages are off until the application turns them on:

```yaml
# config/packages/phil_user_lists.yaml
phil_user_lists:
    pages:
        enabled: true
        layout: 'base.html.twig'
        directory: App\Lists\Members
```

```yaml
# config/routes/phil_user_lists.yaml
phil_user_lists:
    resource: '@PhilUserListsBundle/config/routes.php'
    prefix: /lists
```

They need `symfony/security-bundle`, `symfony/security-csrf`, `symfony/twig-bundle` and `symfony/translation`; the
layout fills two blocks, `title` and `main`. The texts are in English and in French, in the domain `phil_user_lists`.

| Route | Path | Who | What |
|---|---|---|---|
| `phil_user_lists_index` | `/` | A member | Their lists, and the form of a new one |
| `phil_user_lists_show` | `/{list}` | The owner; anyone when the list is shared | The list and its members; the owner changes it, takes members off and deletes it |
| `phil_user_lists_add` | `/add/{member}` | A member | "Add to lists": a box for each of their lists, and a new list by its title |
| `phil_user_lists_feed` | `/{list}/feed` | As the list | What its members published, when the application gives a feed |
| `phil_user_lists_export` | `/export.json` | A member | Every list they keep, with its members |
| `phil_user_lists_members_csv` | `/{list}/members.csv` | The owner | The members of the list, when `phil/data-table-export` is installed |

Someone else's private list answers 404, as a list that does not exist. Leave the page of a list and its feed open to
visitors in the firewall, for the shared lists; the pages ask for a signed-in member wherever one is needed.

Every form carries the CSRF token `phil_user_lists` and is refused when another site sends it. The pages are kept out of
caches and of search engines: a shared list names people who were never told of it.

## Add to lists

Link the page from a member's profile:

```twig
<a href="{{ path('phil_user_lists_add', {member: profile.id}) }}">Add to lists</a>
```

Only the boxes the owner changed are written: a list changed from another tab meanwhile keeps that change. Additions come
first; when a rule or a bound refuses one, the member leaves no list and the additions already made stay. The page never
says why a member is refused.

The identifier may hold a slash, a space or an accent. One with a segment `.` or `..`, such as `club/../ada`, has no
page: Symfony makes no address from it, and `path()` throws.

The lists a member shared, for their profile:

```twig
{% for list in user_lists_shared(profile.id) %}
    <a href="{{ path('phil_user_lists_show', {list: list.id}) }}">{{ list.definition.title }}</a>
{% endfor %}
```

## The members' names

Without a directory, the pages show identifiers. A service implementing `MemberDirectoryInterface` gives the names and
the profiles. A member it leaves out, gone or hidden from the viewer, is shown by their identifier to the owner of the
list, who can take them off, and to nobody else: the count alone still includes them. What they published leaves the
feed of a shared list the same way. The page "Add to lists" answers 404 for them.

```php
use Phil\UserListsBundle\Application\Contract\MemberDirectoryInterface;
use Phil\UserListsBundle\Application\MemberCard;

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

## The signed-in member

The pages take the user identifier of the security token. When it is an email address, name in `pages.current_member` a
`CurrentMemberInterface` that gives the identifier the application uses for its members.

## The feed of a list

The bundle knows who is on a list; the application knows what they published and who may read it. Name in `pages.feed` a
service implementing `ListFeedInterface`; without one, no list has a feed, and the pages ask neither for its replies nor
whether the list is exclusive.

```php
use Phil\UserListsBundle\Application\Contract\ListFeedInterface;
use Phil\UserListsBundle\Application\ListFeedItem;
use Phil\UserListsBundle\Application\ListFeedPage;
use Phil\UserListsBundle\Application\ListFeedQuery;

final readonly class PostsOfLists implements ListFeedInterface
{
    public function __construct(private PostRepository $posts)
    {
    }

    public function page(ListFeedQuery $query): ListFeedPage
    {
        $posts = $this->posts->visibleTo($query->viewer, $query->members, $query->list->definition->repliesPolicy, $query->after, $query->limit + 1);
        $shown = \array_slice($posts, 0, $query->limit);
        $last = array_last($shown);

        return new ListFeedPage(
            array_map(static fn (Post $post): ListFeedItem => new ListFeedItem($post->authorId, '/posts/'.$post->id, $post->title, $post->publishedAt, $post->excerpt), $shown),
            \count($posts) > $query->limit ? $last?->id : null,
        );
    }
}
```

The service answers for what it shows: leave out what the viewer may not read, and what their blocks and mutes hide. The
cursor is 255 bytes at most, without a control character; it comes back from the reader's browser: check it like any
input.

An exclusive list takes its members out of the owner's home feed. The home feed is the application's: leave out of it the
members `UserLists::exclusiveMembersOf()` gives.
