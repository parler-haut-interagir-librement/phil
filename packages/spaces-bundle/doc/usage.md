# Usage

## Declaring a module

In the configuration, as in [Configuration](configuration.md), or as a service of the class
`Phil\Spaces\ModuleDefinition`:

```yaml
# config/services.yaml
services:
    app.module.meetings:
        class: Phil\Spaces\ModuleDefinition
        factory: ['Phil\GroupsBundle\Application\GroupModules', 'meetings']
        tags: ['phil_spaces.module']
```

The tag may be left out when the service is autoconfigured.

## Turning a module on

The service `Phil\Spaces\Spaces` is the library's, on the store of the bundle:

```php
use Phil\Spaces\SpaceRef;

$space = new SpaceRef('group', $groupId);
$spaces->enable($space, 'forum', ['posts_per_page' => 50]);
$spaces->view($space)->isActive('forum'); // true
```

A space is read once per request, however many tabs, settings and permissions the page asks for.

## Asking a permission

```php
$this->denyAccessUnlessGranted('forum.post', new SpaceRef('group', $groupId));
```

```twig
{% if is_granted('forum.post', space_ref('group', group.id)) %}…{% endif %}
```

The answer is yes when the module is active in the space and the person holds, there, one of the roles the space gives
the permission to. A module turned off refuses its permissions to everyone, those who manage the space included.

For someone other than the person signed in, a recipient of a message for instance, call
`SpaceAccess::allows($user, 'forum.post', $space)`.

## The pages

| Page | Address under your prefix |
|---|---|
| The modules, and the order of the tabs | `/{kind}/{id}/modules` |
| The settings of a module | `/{kind}/{id}/modules/{module}/settings` |
| The roles that hold its permissions | `/{kind}/{id}/modules/{module}/permissions` |

They are for the roles `managerRoles()` names. Anyone else is refused, and does not learn whether the space exists. To
let your staff in everywhere, add a voter that grants `PHIL_SPACES_MANAGE`; one voter that grants
is enough with the `affirmative` strategy, the default of Symfony, not with `unanimous`.

When two people change the same space, the second is told, and nothing is saved. The permissions of a module are saved
one by one: a change made in the very middle keeps those already saved, and the page shows it. On the settings and
permissions pages, what the second person entered stays on the page. Saving it again replaces what the first person
changed there, which the page does not show: open the page again to see it first.

A form that PHP cut short, beyond `max_input_vars` fields, is refused as a whole: raise that setting when a module has
many permissions and a space many roles.

A setting saved at its default value is not kept: the space follows the default if the module changes it later. The same
goes for the roles of a permission.

## Your words

The labels of the modules, tabs and roles may be translation keys. The names inside a module have their own keys, in the
same domain:

| Text | Key |
|---|---|
| A setting | `spaces.forum.setting.posts_per_page` |
| A choice of a setting | `spaces.forum.choice.sort.newest` |
| A permission | `spaces.forum.permission.post` |

Without a translation, the page shows the name itself: "Posts per page".

## The tabs

```twig
{{ include('@PhilSpaces/tabs.html.twig', {view: space_view('group', group.id), parameters: {slug: group.slug}, current: 'forum'}) }}
```

`parameters` go to the route of every tab. The template shows the tabs of the active modules to whoever sees the page:
your page decides who that is. Its labels are translated in the domain `messages`; pass `domain` for another one.

## A space deleted

Forget its choices when you delete the space, here on an event of your application. phil/groups-bundle already does it
for its groups.

```php
use App\Event\CourseDeleted;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\Spaces;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class ForgetCourseSpace
{
    public function __construct(private Spaces $spaces)
    {
    }

    public function __invoke(CourseDeleted $event): void
    {
        $this->spaces->forget(new SpaceRef('course', $event->courseId));
    }
}
```

## Personal data

The table holds identifiers of spaces and their choices, never who made them, so the bundle has nothing to export or
erase for a person. If one of your kinds of space is a person's own page, forget the space when you erase the account. A
text setting holds what a manager writes in it.
