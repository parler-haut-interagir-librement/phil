# Routing, expressions and workflows

Three places outside forms and templates where an enum's declarations count: a controller argument read from the
route, the expressions of security, routing and validation, and Symfony Workflow.

## Controller arguments: #[ParseEnum]

Symfony reads a backed enum from a route attribute by its exact value. `#[ParseEnum]` reads it the way
`parse()` does — by value, then name, then `#[Alias]` —, so a URL keeps working after a value is renamed:

```php
use Phil\EnumsBundle\Infrastructure\Http\ParseEnum;

#[Route('/orders/{status}')]
public function list(#[ParseEnum(ignoreCase: true)] OrderStatus $status): Response
```

| Option | Default | Meaning |
|---|---|---|
| `attribute` | the argument's name | The route attribute to read. |
| `ignoreCase` | `false` | Compare without regard to ASCII letter case. |

- **A value that is no case gives a 404**, as a missing resource would; so does a missing value, unless the
  argument is nullable, which then receives `null`.
- **Any enum**, pure or backed, with or without `AsParsableEnumTrait`.
- **An argument that is not typed by an enum is a mistake** of the controller, and throws a `LogicException`.

It is registered with `symfony/http-kernel`, as a resolver the attribute targets by name: it never runs for an
argument without the attribute.

## Expression functions

Registered with `symfony/expression-language` for the expressions of security (`is_granted` with an expression),
routing (`condition`), validation (`Expression`), controller attributes (`#[Cache]`, `#[RateLimit]`, `#[Lock]`) and
workflow guards:

| Function | Returns |
|---|---|
| `enum_meta(case, 'App\\Enum\\Color')` | The value of a meta property on the case. |
| `enum_in_group(case, 'staff', …)` | Whether the case is in one of the groups; `false` for `null`. |
| `enum_from(value, 'App\\Enum\\OrderStatus')` | The case of a value — a name for a pure enum —, or `null`. |

```php
$routes->add('open_orders', '/orders/{status}')
    ->condition("enum_in_group(enum_from(params['status'], 'App\\\\Enum\\\\OrderStatus'), 'open')");
```

**`enum_from()` and `enum_meta()` take only the classes of a list.** Their class is a string, which an expression
may read from a variable or a request: a class outside the list throws a `RuntimeException` of the component before
it is loaded. The list holds `App\Enum\*` by default, and `*` matches any characters but `::`, so the enums of every
namespace below `App\Enum` are allowed. The meta properties of `phil/enums` and of the bundle — `Label`, `Group`,
`Color`, `Icon`… — are always allowed to `enum_meta()`.

```yaml
phil_enums:
    expression_language:
        allowed_classes: ['App\Enum\*', 'App\Billing\InvoiceStatus']
```

**One case by its constant** is read by the `enum()` function of Symfony's `ConstantFunctionProvider`, which the
expression languages of the framework register: `enum('App\\Enum\\OrderStatus::Paid')`. The built-in `enum()` of the
language is deprecated since Symfony 8.2. In an `ExpressionLanguage` of your own, register the provider beside the
bundle's, with the same list: an entry written for constants, `App\Enum\*::*`, is read by `EnumsExpressionProvider`
as its class part.

```php
use Phil\EnumsBundle\Infrastructure\ExpressionLanguage\EnumsExpressionProvider;
use Symfony\Component\ExpressionLanguage\ConstantFunctionProvider;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;

$allowed = ['App\Enum\*::*'];
$language = new ExpressionLanguage(null, [new ConstantFunctionProvider($allowed), new EnumsExpressionProvider($allowed)]);
$language->evaluate("enum_from(status, 'App\\\\Enum\\\\OrderStatus') === enum('App\\\\Enum\\\\OrderStatus::Paid')", ['status' => 'paid']);
```

Symfony's `bin/console lint:expressions` knows these functions wherever it checks an expression — the attributes of
controllers, the `allow_if` of `access_control`, the guards of workflows —: an expression that calls them passes, and
one that misspells them fails with the place it is written.

## Workflows from transitions

An enum whose cases declare `#[TransitionsTo]` already describes a state machine. The bundle gives it to
FrameworkBundle, so that guards, events, the history and the audit trail of Symfony Workflow apply to it:

```yaml
phil_enums:
    workflows:
        order:
            enum: App\Order\OrderStatus
            supports: [App\Order\Order]
            property: status          # the default
```

```php
$workflow = $registry->get($order, 'order');
$workflow->can($order, 'pending_to_paid');
$workflow->apply($order, 'pending_to_paid');   // $order->status is now OrderStatus::Paid
```

| Part of the workflow | From the enum |
|---|---|
| `type` | `state_machine`: one case at a time. |
| `places` | The values of the cases, as strings. |
| `transitions` | One per declared move, named `<from>_to_<to>` by the values. |
| `initial_marking` | The cases no case moves to. |
| `marking_store` | `method` on `property`; Symfony writes the case itself into a property typed by the enum. |

The enum must be backed — a place is a string — and declare at least one transition; the configuration refuses
otherwise. It is registered with `symfony/workflow`. A workflow needs more than the enum says — guards, metadata,
other transition names —? Declare it in FrameworkBundle's configuration instead; the enum's
`AsStatefulEnumTrait` still answers the same questions in templates.
