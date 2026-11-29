# Configuration

The bundle's configuration lives under `phil_rules`:

```yaml
# config/packages/phil_rules.yaml
phil_rules:
    scopes: [course.access, commerce.price]
    built_in: true
    limits:
        max_bytes: 65536
        max_depth: 16
        max_nodes: 256
        max_evaluations: 256
    storage: true
    rules_per_request: 256
```

| Option | Default | What it does |
|---|---|---|
| `scopes` | `[]` | The scopes rules belong to, each with its own condition types: lowercase words of letters and digits joined by `.`, `_` or `-`, 64 bytes at most. A name given twice counts once. |
| `built_in` | `true` | Whether every scope accepts the generic comparisons of phil/rules: `fact.equals`, `fact.in`, `fact.contains`, `fact.compare`, `fact.present` and `date.compare`. |
| `limits.max_bytes` | `65536` | The largest JSON form of a rule, from 1 to 1,048,576 bytes. |
| `limits.max_depth` | `16` | How deeply conditions nest, from 1 to 64. |
| `limits.max_nodes` | `256` | How many conditions a rule holds, from 1 to 10,000. |
| `limits.max_evaluations` | `256` | How many leaves one evaluation evaluates, from 1 to 100,000. |
| `storage` | `true` | Whether the named rules are stored with Doctrine when DoctrineBundle is enabled; `false` leaves the mapping out, for a store of your own. |
| `rules_per_request` | `256` | How many compiled rules one request keeps, from 1 to 100,000; past it, the oldest compiled is forgotten first. |

A value outside its bounds stops the container from compiling, and so does a condition type tagged for a scope the
configuration does not declare. Two types of one name in one scope are refused, with `InvalidConditionType` of
phil/rules, when the scopes are first built.

A package that brings its own scope prepends it in its `prependExtension()`:

```php
$container->extension('phil_rules', ['scopes' => ['commerce.price']]);
```

## Without a store

With `storage: false`, or without DoctrineBundle, the scopes, the facts and `phil:rules:lint` and `phil:rules:types`
remain. Alias `Phil\RulesBundle\Domain\Contract\NamedRuleRepositoryInterface` to a store of your own to keep the rule
book, the voter and `phil:rules:list`; without one, the bundle removes them.

## Lowering a limit

A limit lowered after rules were stored makes the rules past it broken: they are no longer evaluated, the voter refuses
them, and `phil:rules:list --broken` lists them. Run it before the deployment that lowers the limit.
