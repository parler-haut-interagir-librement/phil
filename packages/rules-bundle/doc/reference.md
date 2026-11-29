# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\RulesBundle\PhilRulesBundle` | The bundle: its configuration `phil_rules`, its services and the Doctrine mapping. |
| `Attribute\AsConditionType` | Registers a condition type in the scopes it names, or in every scope. |
| `Application\RuleBook` | The named rules: defined, revised and removed at the revision read, compiled once per request, evaluated by name. |
| `Application\RuleScopes` | The declared scopes and their registries of condition types, the limits, the canonical form of a rule. |
| `Application\ScopeFacts` | The facts of the tagged providers, joined with the caller's, a fact given twice refused. |
| `Application\Contract\FactProviderInterface` | The facts the application gives the rules of a scope about a subject and a person. |
| `Application\Exception\UnknownRule` | No rule is stored under the name. |
| `Application\Exception\UnknownScope` | A scope the configuration does not declare. |
| `Application\Exception\BrokenRule` | A stored rule its scope no longer accepts. |
| `Application\Exception\RuleScopeMismatch` | A name defined again in another scope. |
| `Application\Exception\ConflictingFact` | Two sources give the same fact. |
| `Domain\Model\NamedRule` | A rule kept under its name, in its scope, with its definition, fingerprint and revision. |
| `Domain\Contract\NamedRuleRepositoryInterface` | Where the named rules are kept, every change checked against its revision. |
| `Domain\Event\RuleDefined` | A rule stored for the first time or with a new definition or label. |
| `Domain\Event\RuleRemoved` | A rule removed. |
| `Domain\Exception\RulesBundleExceptionInterface` | Every exception of the bundle. |
| `Domain\Exception\InvalidNamedRule` | A name, a scope or a label that breaks its form. |
| `Domain\Exception\StaleRule` | A change made on a revision that is no longer the stored one. |
| `Infrastructure\Doctrine\DoctrineNamedRuleRepository` | The named rules with Doctrine, changes written at the revision read. |
| `Infrastructure\Security\RuleVoter` | The attribute `rule:<name>` of Symfony Security. |
| `Infrastructure\Console\LintRuleCommand` | `phil:rules:lint`: rule files checked against a scope. |
| `Infrastructure\Console\ListRulesCommand` | `phil:rules:list`: the stored rules, each checked against its scope. |
| `Infrastructure\Console\DescribeTypesCommand` | `phil:rules:types`: the condition types of each scope. |
| `Infrastructure\DependencyInjection\RulesServices` | The services, the tags and the parameters of the bundle. |
| `Infrastructure\DependencyInjection\ConditionTypesPass` | Fills each scope with the types tagged for it. |

## Services

| Service | Public | Role |
|---|---|---|
| `Phil\RulesBundle\Application\RuleBook` | yes | The named rules; reset between requests |
| `Phil\RulesBundle\Application\RuleScopes` | yes | The scopes and their condition types |
| `Phil\RulesBundle\Application\ScopeFacts` | yes | The facts of the providers |
| `Phil\RulesBundle\Domain\Contract\NamedRuleRepositoryInterface` | yes, an alias | The store, `DoctrineNamedRuleRepository` by default |
| `phil_rules.limits` | no | The `Phil\Rules\Limits` of every rule |

## Tags

| Tag | Added by | Attributes |
|---|---|---|
| `phil_rules.condition_type` | `#[AsConditionType]`, or by hand | `scope`: one scope; repeat the tag for several, leave it out for every scope |
| `phil_rules.fact_provider` | autoconfiguration of `FactProviderInterface` | none |
