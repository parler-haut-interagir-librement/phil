# Context

A layout declares the context variables its conditions may read beside its handles: a permission of the person, a
setting of the organisation, the state of the record. `LayoutContext` gives their values for one form, read in order:

1. the form's `context` option;
2. the variables of the configuration's `permissions`, and those of the application's providers;
3. `null`.

Only the variables the layout declares are read; any other key is ignored. Each value is a scalar, `null` or a list of
them, the values the conditions read alike on the server and in the browser; any other value is refused with an
`InvalidContext`.

## Permissions

```yaml
phil_field_layout:
    permissions:
        is_staff: ROLE_ADMIN
        can_price: COURSE_PRICE
```

Each variable is true when Symfony Security grants its attribute to the person, false otherwise, and false for every
variable in an application without Security.

## Providers

A service implementing `ContextProviderInterface`, autoconfigured with the tag `phil_field_layout.context_provider`,
gives the values it knows among the variables asked for:

```php
use Phil\FieldLayoutBundle\Application\Contract\ContextProviderInterface;

final readonly class PlanContext implements ContextProviderInterface
{
    public function __construct(private CurrentOrganisation $organisation)
    {
    }

    public function values(array $names): array
    {
        return \in_array('plan', $names, true) ? ['plan' => $this->organisation->plan()] : [];
    }
}
```

A provider is asked only for the variables the form's option leaves out, and only when there are some. A variable
belongs to one provider: two giving the same one are refused with an `InvalidContext`. A provider keeps no state
between requests.

## In the browser

The browser reads only the controls of the form, and a context variable is none. The conditions the form writes on its
element for the controllers have the context written in: each `{"var": name}` that reads a context variable becomes its
value, and each name of `missing` or `missing_some` that is a context variable with a value is taken out, `missing_some`
then needing as many fewer. The values are thus visible in the page's source: a context variable carries what the
conditions need, never a secret.
