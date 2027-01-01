# Usage

## The gated content

A content item names its minimum age by implementing `AgeRestrictedInterface`:

```php
use Phil\AgeGateBundle\Application\Contract\AgeRestrictedInterface;

final class Table implements AgeRestrictedInterface
{
    public function minimumAge(): int
    {
        return $this->minimumAge; // 0, or one of phil_age_gate.thresholds
    }
}
```

A minimum age may also be given as an integer. One that is neither 0 nor a threshold throws `InvalidAgeBracket` of
phil/age-gate: no answer could decide it, and the mistake is the application's.

## What the gate decides

`AgeCheck::decide()`, the voter and `phil_age_gate()` give the same decision, from the visitor's signal for the visit:

| Decision | When | What the page shows |
|---|---|---|
| `allowed` | The minimum age is 0, or the bracket reaches it. | The content. |
| `refused` | The bracket lies below the minimum age. | A refusal; the form is gone for the visit. |
| `signal-needed` | The visitor has not answered. | `phil_age_gate_form()`. |
| `undetermined` | The bracket straddles the minimum age: it came from elsewhere, or a threshold was added since the answer. | A refusal, or a stronger signal. |

## The voter

```php
$this->denyAccessUnlessGranted(AgeGateVoter::ATTRIBUTE, $table);
```

```twig
{% if is_granted('PHIL_AGE_GATE', table) %}…{% endif %}
```

The voter abstains on any other attribute, and on a subject that is neither an integer nor an `AgeRestrictedInterface`.
It grants only `allowed`; its vote's reason names the decision, as `The age gate decided "signal-needed".`. The
account signed in plays no part.

## The Twig functions

`phil_age_gate(content)` writes the decision's value, for a page that shows the content, a refusal or the form:

```twig
{% set decision = phil_age_gate(table) %}
{% if decision == 'allowed' %}…{% elseif decision == 'signal-needed' %}{{ phil_age_gate_form() }}{% else %}…{% endif %}
```

`phil_age_gate_form()` writes the neutral form while the visitor has given no signal, and nothing once they have. It
takes no content: every bracket of the site is offered, in order, none checked, with one question and one button, so
that the form never tells which answer opens the page. The words come from the catalog `phil_age_gate`, in English and
French: "Under 14", "14 to 17", "18 and over"; a bracket of a single year is written as that year.

## The answer

The form posts to the route `phil_age_gate_declaration` with a CSRF token:

| Sent | What happens |
|---|---|
| A bracket the site offers | It becomes the visitor's signal for the visit, unless one already stands: going back to answer again changes nothing. |
| Anything else | 422; nothing is kept. |
| No valid token | 403; nothing is kept. |

The visitor is then sent back, by a 303, to the page they answered from, when it is a path of the site; to `/`
otherwise, so that the form cannot send anyone elsewhere.

## A signal from elsewhere

A bracket obtained from a platform or a proof of age replaces a declaration when its method is stronger. Give it to
`AgeDeclarations::accept()`, a public service:

```php
$declarations->accept(new AgeSignal(AgeBracket::between(18, null), AssuranceMethod::Verification, $clock->now()));
```

The voter and the functions then decide from it, unchanged.
