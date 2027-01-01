# Named rules

## Scopes and condition types

A scope groups the rules that are evaluated against the same facts — the access to a course, the price of a cart —
and fixes the condition types they may name. The configuration declares the scopes; each accepts:

- the generic comparisons of phil/rules, unless `built_in` is `false`;
- every service tagged `phil_rules.condition_type` with its `scope`, or without a `scope` for every scope;
- every class with `#[AsConditionType]`, which adds that tag by autoconfiguration — for the scopes it names, or for
  every scope when it names none.

```php
#[AsConditionType(scopes: ['course.access'])]
final readonly class LessonCompleted implements ConditionType { … }
```

```yaml
services:
    App\Rules\CartTotal:
        tags:
            - { name: phil_rules.condition_type, scope: commerce.price }
```

A class that implements `ConditionType` without the attribute or the tag stays out of every scope: a condition type
written for one kind of rule never appears in another by accident.

`RuleScopes` holds the registries. `read($scope, $definition)` reads a rule against a scope, from its JSON form or
already decoded; `describe($scope)` lists the types of a scope with their operands, for a rule builder or an API
description.

## Storing and revising

`RuleBook` keeps the named rules:

```php
use Phil\RulesBundle\Application\RuleBook;

$rule = $rules->define('free-shipping', 'commerce.price', $json, label: 'Free shipping over 50 CAD');
$rule->revision();    // 482913077, for example
$rule->fingerprint(); // the SHA-256 of the canonical JSON form
```

`define()` reads the definition against the scope and stores its canonical form: two definitions that say the same
thing store the same text and the same fingerprint. It refuses:

| Case | Exception |
|---|---|
| A name that is not lowercase ASCII letters, digits, `.`, `_`, `:`, `/` and `-`, at most 128 bytes, or a label that is not UTF-8 text without control characters, at most 255 bytes | `InvalidNamedRule` |
| A scope the configuration does not declare | `UnknownScope` |
| A rule the scope refuses, or past a limit | the exceptions of phil/rules, `Phil\Rules\Exception\RulesException` |
| A name already defined in another scope | `RuleScopeMismatch` |
| A revision other than the one stored | `StaleRule` |

The last argument, `$expectedRevision`, is the revision the editor read: `0` for a name not defined yet. A form that
edits a rule carries it from the page it showed, so that two people editing the same rule do not overwrite each other:
the second gets `StaleRule`, reads the rule again and decides. The store checks the revision once more when it writes,
which also refuses a change another request made in between. Storing the definition and label already stored changes
nothing and raises no revision.

The first revision is any positive number, and each change adds one: compare revisions, never count on 1. A rule removed
then defined again starts from another number, so that a form opened on the removed one is refused.

`remove($name, $expectedRevision)` removes a rule at the revision read. Whatever still names it then reads
`UnknownRule`, and the voter refuses.

Each change dispatches an event with identifiers only, through the application's event dispatcher: `RuleDefined`
(name, scope, revision, fingerprint) and `RuleRemoved` (name, scope, revision). A listener that needs the definition
reads the rule by its name.

## Evaluating

```php
$rules->passes('free-shipping', Facts::of(['total' => $cart->totalCents()]));

$result = $rules->evaluate('free-shipping', $facts);
$result->explanation(); // the leaves that decided, with their path and reason code
```

`rule($name)` returns the compiled `Rule` and `scopeOf($name)` its scope; `find($name)` returns the stored
`NamedRule`, or null. A rule is read from the store and compiled once per request, then kept; past `rules_per_request`
the oldest compiled is forgotten first, and all of them between two requests of a worker.

A stored rule its scope no longer accepts — a condition type unregistered, an operand schema changed, a limit lowered,
the scope gone — is never evaluated: it throws `BrokenRule`. Defining it again, valid, mends it.

## Facts

`ScopeFacts::of($scope, $subject, $userIdentifier, $given)` joins the caller's facts with those of every service that
implements `FactProviderInterface`, tagged `phil_rules.fact_provider` by autoconfiguration. A provider returns an
empty array for a scope or a subject it does not serve; each fact is a value, or a closure computed the first time a
condition reads it, so that a costly fact no condition reads is never computed. A fact two sources give is refused
with `ConflictingFact`, rather than settled by the order of the tags.

## The voter

With Symfony Security, the attribute `rule:<name>` asks for a named rule, on any subject:

```php
#[IsGranted('rule:course:intro/prerequisites', subject: 'course')]
```

```twig
{% if is_granted('rule:free-shipping', cart) %}
```

The voter reads the rule's scope, gathers the facts the providers give about the subject and the person signed in —
their user identifier, or null for nobody — and grants when the rule holds. It refuses, without throwing, when the
rule is unknown or broken, when it passes a limit, or when two providers give one fact: a missing rule closes the door
rather than opening it. A refusal carries the rule name and the reason codes of the leaves that decided, never their
details, for the profiler and the access decision log.

## The commands

| Command | What it does |
|---|---|
| `phil:rules:lint <scope> <files>…` | Checks rule files against a scope and prints the fingerprint of each valid one; fails when one is refused. No file is read past `max_bytes`. |
| `phil:rules:list [--scope=…] [--broken]` | Lists the stored rules, two hundred at a time, each checked again against its scope; `--broken` shows only the broken ones and fails when there is one. |
| `phil:rules:types [--scope=…] [--json]` | Shows the condition types of each scope and their operands, an optional operand marked `?`; `--json` prints them for a rule builder. |

Run `phil:rules:list --broken` after removing a package that brought condition types, or before lowering a limit.
