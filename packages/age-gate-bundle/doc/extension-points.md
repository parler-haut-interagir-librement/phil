# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Gate a content item | Implement `AgeRestrictedInterface` on it, or pass its minimum age as an integer |
| Keep the signal elsewhere than in the session | Implement `AgeSignalStore` of phil/age-gate and name the service in `phil_age_gate.store` |
| Accept a bracket from a platform or a proof | Call `AgeDeclarations::accept()` with its `AgeSignal` |
| Change the words of the form | Override the keys of the catalog `phil_age_gate` |
| Change the markup | Override `@PhilAgeGate/declaration.html.twig`, keeping every bracket and none checked |

## The store of the signal

```php
use Phil\AgeGate\{AgeSignal, AgeSignalStore};

final readonly class SignedCookieSignals implements AgeSignalStore
{
    public function load(): ?AgeSignal { /* AgeSignal::fromArray() of what save() wrote, or null */ }
    public function save(AgeSignal $signal): void { /* keep $signal->toArray(), for the visit only */ }
}
```

A store keeps the signal for no longer than the visit, and never on the visitor's account.
