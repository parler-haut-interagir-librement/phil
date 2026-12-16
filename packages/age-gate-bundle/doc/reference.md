# Reference

## The bundle

| Class | Role |
|---|---|
| `PhilAgeGateBundle` | The bundle, its configuration `phil_age_gate` and its compiler pass. |

## Application

| Class | Role |
|---|---|
| `Application\AgeCheck` | The site's brackets and the visitor's signal: the decision for a content item, the answer, whether one stands. |
| `Application\Contract\AgeRestrictedInterface` | A content item with a minimum age. |

## Infrastructure

| Class | Role |
|---|---|
| `Infrastructure\Session\SessionAgeSignalStore` | The visitor's signal in the Symfony session, under `phil_age_gate.signal`. |
| `Infrastructure\Security\AgeGateVoter` | The voter of `PHIL_AGE_GATE`. |
| `Infrastructure\Twig\AgeGateExtension` | `phil_age_gate()`. |
| `Infrastructure\Twig\AgeGateFormExtension` | `phil_age_gate_form()`, and the wording of each bracket. |
| `Infrastructure\Http\DeclarationController` | The answer to the form, at the route `phil_age_gate_declaration`. |
| `Infrastructure\Http\DeclarationGuard` | The CSRF token of the form, and the page of the site a visitor goes back to. |
| `Infrastructure\DependencyInjection\AgeGateServices` | The services, each integration wired only when what it needs is there. |
| `Infrastructure\DependencyInjection\RequirementsPass` | Refuses the form without the CSRF protection. |

## Services of phil/age-gate

| Service | Role |
|---|---|
| `Phil\AgeGate\AgeBrackets` | The brackets cut at `phil_age_gate.thresholds`. |
| `Phil\AgeGate\AgeSignalStore` | An alias of the session store, or of `phil_age_gate.store`. |
| `Phil\AgeGate\AgeDeclarations` | Public: the visitor's declaration, and `accept()` for a signal from elsewhere. |

## Templates and catalogs

| File | Role |
|---|---|
| `templates/declaration.html.twig` | The neutral form. |
| `translations/phil_age_gate.{en,fr}.php` | The question, the note on privacy, the button and the wording of the brackets. |
