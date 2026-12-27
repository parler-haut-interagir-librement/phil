# Installation

```sh
composer require phil/reputation-bundle
```

The bundle needs PHP 8.5 with sodium, Symfony 8.2 and Doctrine DBAL 4.6. The recipe registers it; without the recipe, add
`Phil\ReputationBundle\PhilReputationBundle::class => ['all' => true]` to `config/bundles.php`.

## The table

With Doctrine ORM, the table `phil_reputation_entry` joins the schema Doctrine compares:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Without the ORM, call `ReputationTables::configure($schema, platform: $platform)` in a migration of yours.

MySQL must be 8.0.17 or later: the table uses a collation that ignores neither the case nor a space at the end of an
identifier.

## The lock

Two recognitions of one member at once could both pass the check of serial voting. The bundle runs them one at a time
with `symfony/lock`, when `framework.lock` is set. With several servers, choose a store they share, such as Redis or the
database. Without a lock, no recognition is lost or counted twice, but serial votes sent at the same instant may all
count.

## The contributions

A history names contributions, such as `answer:42`. The bundle hides them all until a service of yours says which ones a
reader may see, with their title and page:

```php
use Phil\ReputationBundle\Application\Contract\SubjectDirectoryInterface;
use Phil\ReputationBundle\Application\SubjectView;

final readonly class ReputationSubjects implements SubjectDirectoryInterface
{
    public function __construct(private AnswerRepository $answers, private UrlGeneratorInterface $urls)
    {
    }

    public function visibleTo(string $reader, array $subjects): array
    {
        $views = [];

        foreach ($this->answers->readableBy($reader, $subjects) as $answer) {
            $views['answer:'.$answer->id()] = new SubjectView($answer->title(), $this->urls->generate('app_answer', ['id' => $answer->id()]));
        }

        return $views;
    }
}
```

```yaml
# config/packages/phil_reputation.yaml
phil_reputation:
    subjects: App\Reputation\ReputationSubjects
```

Leave out a contribution that was deleted or made private: its line stays, without its title.

## The pages

The pages need `symfony/security-bundle`, `symfony/twig-bundle`, `symfony/translation` and `symfony/security-csrf`, with
the CSRF protection on.

```yaml
# config/packages/phil_reputation.yaml
phil_reputation:
    pages:
        enabled: true
        layout: 'base.html.twig'
        moderator_role: ROLE_MODERATOR
```

```yaml
# config/routes/phil_reputation.yaml
phil_reputation:
    resource: '@PhilReputationBundle/config/routes.php'
    prefix: /reputation
```

The pages draw with the recipes of
[phil/ux-kit-bundle](https://github.com/parler-haut-interagir-librement/ux-kit-bundle), which must be registered with
`symfony/ux-twig-component`; install them once:

```sh
bin/console ux:install skip-link --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
bin/console ux:install table --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
bin/console ux:install timeline --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

They extend the layout of the kit. A layout of yours, named in `pages.layout`, defines two blocks, `title` and
`content`.

A member is named by the user identifier of the security token. If yours is an email address, which the library refuses,
name a `CurrentMemberInterface` service in `pages.current_member`.
