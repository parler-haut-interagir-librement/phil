<!-- phil-dev source-sha256=87e4565c4efd13b0b08b8535f43cf9c8bfb46e02c713d30adef94114e6a63da8 -->
# Installation

```sh
composer require phil/spaces-bundle
```

Inscrivez le bundle, sauf si Symfony Flex l'a fait :

```php
// config/bundles.php
return [
    // …
    Phil\SpacesBundle\PhilSpacesBundle::class => ['all' => true],
];
```

Le paquet demande PHP 8.5 ou plus récent, Symfony 8.2 ou plus récent et Doctrine ORM 3.8 ou plus récent. Le magasin
Doctrine demande `doctrine/doctrine-bundle`. Les pages demandent `symfony/twig-bundle`, `symfony/security-bundle`,
`symfony/security-csrf` avec la protection CSRF du framework activée, et `symfony/translation` ; une application qui a les
deux premiers et ne veut pas des pages met `pages: false`.

Une application qui définit déjà les services `Phil\Spaces\Spaces` ou `Phil\Spaces\ModuleRegistry` les retire : ses
propres définitions passeraient par-dessus celles du bundle.

## La table

Ce que les espaces ont choisi tient dans une table, `phil_spaces_space`. Le mappage est inscrit pour vous, donc la
migration s'écrit seule :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

## Les sortes d'espace

Le bundle ne connaît pas vos groupes. Écrivez un service par sorte d'espace, qui dit ce qui existe et qui y a quel rôle.
Avec phil/groups-bundle, par exemple :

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

Avec l'autoconfiguration, le service est trouvé par son interface. Sans elle, donnez-lui l'étiquette
`phil_spaces.kind`.

Une sorte qu'aucun service ne décrit peut quand même activer des modules depuis votre code, mais tout droit y est refusé.

## Les routes

```yaml
# config/routes/phil_spaces.yaml
phil_spaces:
    resource: '@PhilSpacesBundle/config/routes.php'
    prefix: /spaces
```

La page d'un groupe est alors `/spaces/group/{id}/modules`. Chaque page vérifie elle-même son droit. L'identifiant est
un seul segment de l'adresse : un espace dont l'identifiant contient un `/` n'a pas de page.
