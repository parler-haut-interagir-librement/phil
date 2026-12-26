# Installation

```sh
composer require phil/spaces-bundle
```

Register the bundle, unless Symfony Flex did:

```php
// config/bundles.php
return [
    // …
    Phil\SpacesBundle\PhilSpacesBundle::class => ['all' => true],
];
```

The package needs PHP 8.5 or later, Symfony 8.2 or later and Doctrine ORM 3.8 or later. The Doctrine store needs
`doctrine/doctrine-bundle`. The pages need `symfony/twig-bundle`, `symfony/security-bundle`, `symfony/security-csrf`
with the CSRF protection of the framework on, `symfony/translation`, and the bundle of `phil/ux-kit-bundle`, whose
layout they extend unless you name yours; an application that has these bundles and does not want the pages sets `pages:
false`.

An application that already defines the services `Phil\Spaces\Spaces` or `Phil\Spaces\ModuleRegistry` removes them: its
own definitions would pass over those of the bundle.

## The table

What the spaces chose is in one table, `phil_spaces_space`. The mapping is registered for you, so the migration writes
itself:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

## The kinds of space

The bundle does not know your groups. Write one service per kind of space, which says what exists and who holds which
role there. With phil/groups-bundle, for example:

```php
namespace App\Spaces;

use Phil\GroupsBundle\Domain\Contract\GroupRepositoryInterface;
use Phil\SpacesBundle\Application\Contract\SpaceKindInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class GroupSpaces implements SpaceKindInterface
{
    public function __construct(
        private GroupRepositoryInterface $groups,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function name(): string
    {
        return 'group';
    }

    public function label(string $id): ?string
    {
        return $this->groups->find($id)?->name();
    }

    public function url(string $id): ?string
    {
        $group = $this->groups->find($id);

        return null === $group ? null : $this->urls->generate('app_group', ['slug' => $group->slug()]);
    }

    public function roles(): array
    {
        return ['organizer' => 'Organizer', 'co_organizer' => 'Co-organizer', 'member' => 'Member'];
    }

    public function managerRoles(): array
    {
        return ['organizer'];
    }

    public function rolesOf(?UserInterface $user, string $id): array
    {
        $membership = null === $user ? null : $this->groups->membership($id, $user->getUserIdentifier());

        return null !== $membership && $membership->isActive() ? [$membership->role()->value] : [];
    }
}
```

With autoconfiguration, the service is found by its interface. Without it, tag it `phil_spaces.kind`.

A kind no service describes can still turn modules on from your code, but every right on it is refused.

## The routes

```yaml
# config/routes/phil_spaces.yaml
phil_spaces:
    resource: '@PhilSpacesBundle/config/routes.php'
    prefix: /spaces
```

The page of a group is then `/spaces/group/{id}/modules`. Each page checks its right itself. The identifier is one
segment of the address: a space whose identifier holds a `/` has no page.
