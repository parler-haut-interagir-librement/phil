<!-- phil-dev source-sha256=76096039e03701e7c20cf02b07368d5ab33eebe168df804b65e39e93af8f628a -->
# Installation

```sh
composer require phil/rules-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php`, sauf si Symfony Flex l'a fait :

```php
Phil\RulesBundle\PhilRulesBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente avec l'extension `mbstring`, Symfony 8.2.2 ou une version plus
récente avec FrameworkBundle, dont le service `clock` date chaque révision, phil/rules et Doctrine ORM 3. DoctrineBundle
conserve les règles nommées ; SecurityBundle enregistre le voter, et la Console les commandes.

## La table

Avec DoctrineBundle, le bundle ajoute le mapping de son entité, `NamedRule`, au gestionnaire d'entités par défaut.
Créez sa table avec une migration de votre cru :

```sh
php bin/console doctrine:migrations:diff
```

| Colonne | Type | Contenu |
|---|---|---|
| `name` | `VARCHAR(128)`, clé primaire | Le nom de la règle : lettres ASCII minuscules, chiffres, `.`, `_`, `:`, `/` et `-` |
| `scope` | `VARCHAR(64)`, indexée avec `name` | La portée à laquelle la règle appartient |
| `label` | `VARCHAR(255)`, nullable | Une étiquette pour les personnes qui modifient la règle |
| `definition` | `TEXT` | La forme JSON canonique de la règle |
| `fingerprint` | `CHAR(64)` | Le SHA-256 de la définition |
| `revision` | `INT` | La version conservée : un premier nombre au hasard, augmenté à chaque changement |
| `updated_at` | `DATETIME`, UTC | Le moment où la règle a été définie ou révisée pour la dernière fois |

Les noms et les portées sont en ASCII sans espaces : toute collation les compare donc octet par octet.

## Une première règle

Déclarez une portée, et enregistrez-y un type de condition de votre cru :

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

Donnez les faits que lisent les règles de la portée :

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

Conservez la règle, puis demandez-la par son nom :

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
