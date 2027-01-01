# Installation

```sh
composer require phil/rules-bundle
```

Then register the bundle in `config/bundles.php`, unless Symfony Flex did:

```php
Phil\RulesBundle\PhilRulesBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with the extension `mbstring`, Symfony 8.2.2 or later with FrameworkBundle, whose
`clock` service dates each revision, phil/rules and Doctrine ORM 3. DoctrineBundle stores the named rules;
SecurityBundle registers the voter, and the Console the commands.

## The table

With DoctrineBundle, the bundle adds the mapping of its entity, `NamedRule`, to the default entity manager. Create its
table with a migration of your own:

```sh
php bin/console doctrine:migrations:diff
```

| Column | Type | Holds |
|---|---|---|
| `name` | `VARCHAR(128)`, primary key | The rule's name: lowercase ASCII letters, digits, `.`, `_`, `:`, `/` and `-` |
| `scope` | `VARCHAR(64)`, indexed with `name` | The scope the rule belongs to |
| `label` | `VARCHAR(255)`, nullable | A label for the people who edit the rule |
| `definition` | `TEXT` | The canonical JSON form of the rule |
| `fingerprint` | `CHAR(64)` | The SHA-256 of the definition |
| `revision` | `INT` | The stored version: a random first number, raised on each change |
| `updated_at` | `DATETIME`, UTC | When the rule was last defined or revised |

The names and scopes are ASCII without spaces, so every collation compares them byte for byte.

## A first rule

Declare a scope, and register a condition type of your own in it:

```yaml
# config/packages/phil_rules.yaml
phil_rules:
    scopes: [course.access]
```

```php
use Phil\Rules\Evaluation\Verdict;
use Phil\Rules\Fact\FactSource;
use Phil\Rules\Operand\Operand;
use Phil\Rules\Operand\Operands;
use Phil\Rules\Operand\OperandSchema;
use Phil\Rules\Type\ConditionType;
use Phil\RulesBundle\Attribute\AsConditionType;

#[AsConditionType(scopes: ['course.access'])]
final readonly class LessonCompleted implements ConditionType
{
    public function name(): string
    {
        return 'lesson.completed';
    }

    public function operands(): OperandSchema
    {
        return new OperandSchema(Operand::identifier('lesson'));
    }

    public function evaluate(Operands $operands, FactSource $facts): Verdict
    {
        $done = $facts->has('completed_lessons') ? $facts->get('completed_lessons') : [];

        return \is_array($done) && \in_array($operands->string('lesson'), $done, true)
            ? Verdict::pass('lesson.completed')
            : Verdict::fail('lesson.not-completed');
    }
}
```

Give the facts the rules of the scope read:

```php
use Phil\RulesBundle\Application\Contract\FactProviderInterface;

final readonly class CourseFacts implements FactProviderInterface
{
    public function __construct(private Progress $progress)
    {
    }

    public function facts(string $scope, mixed $subject, ?string $userIdentifier): array
    {
        if ('course.access' !== $scope || null === $userIdentifier) {
            return [];
        }

        return ['completed_lessons' => fn (): array => $this->progress->completedBy($userIdentifier)];
    }
}
```

Store the rule, then ask for it by name:

```php
use Phil\RulesBundle\Application\RuleBook;

$rules->define('course:intro/prerequisites', 'course.access', [
    'version' => 1,
    'condition' => ['type' => 'lesson.completed', 'operands' => ['lesson' => 'welcome']],
], label: 'Welcome lesson first');
```

```php
#[IsGranted('rule:course:intro/prerequisites', subject: 'course')]
public function show(Course $course): Response
```
