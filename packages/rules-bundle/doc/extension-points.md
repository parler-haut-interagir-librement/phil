# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Add a condition type to scopes | Implement `Phil\Rules\Type\ConditionType` with `#[AsConditionType(scopes: […])]`, or tag the service `phil_rules.condition_type` with a `scope` |
| Add a scope from a package | Prepend `phil_rules: { scopes: […] }` in the package's `prependExtension()` |
| Give the facts of a scope | Implement `Application\Contract\FactProviderInterface`; autoconfiguration tags it `phil_rules.fact_provider` |
| Store the rules elsewhere | Set `storage: false` and alias `Domain\Contract\NamedRuleRepositoryInterface` to your own store |
| React to a change of a rule | Listen to `Domain\Event\RuleDefined` and `Domain\Event\RuleRemoved` |
| Ask for a rule in Symfony Security | Use the attribute `rule:<name>`, or `RuleVoter::attribute($name)` |
| Offer the types in a builder or an API | Read `RuleScopes::describe($scope)`, or `phil:rules:types --json` |

## Writing a store

A store implements `NamedRuleRepositoryInterface`. It keeps an added rule at the revision the rule holds, which is not 1:
with Doctrine, write it after the insertion, where a version column takes its default.

It refuses with `StaleRule` a rule added under a name another request took first, and a save or a removal whose stored
revision is no longer the one the rule was read at; it raises the revision on each save. It returns its pages in order of name, after the name given, within `MAX_PAGE` rules.

## Worker mode

Every service keeps nothing from one request to the next, except `RuleBook`, whose compiled rules are bounded and
forgotten by `kernel.reset`. A condition type and a fact provider keep nothing between two calls either.
