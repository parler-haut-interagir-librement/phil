<!-- phil-dev source-sha256=38a460a474d462e610f03f201e054a84eadeab58f67811bc2c1981e246703999 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Restreindre un contenu | Implémentez `AgeRestrictedInterface` sur lui, ou passez son âge minimal en entier |
| Garder le signal ailleurs que dans la session | Implémentez `AgeSignalStore` de phil/age-gate et nommez le service dans `phil_age_gate.store` |
| Accepter une tranche d'une plateforme ou d'une preuve | Appelez `AgeDeclarations::accept()` avec son `AgeSignal` |
| Changer les mots du formulaire | Surchargez les clés du catalogue `phil_age_gate` |
| Changer le balisage | Surchargez `@PhilAgeGate/declaration.html.twig`, en gardant chaque tranche et aucune cochée |

## Le magasin du signal

```php
use Phil\AgeGate\{AgeSignal, AgeSignalStore};

final readonly class SignedCookieSignals implements AgeSignalStore
{
    public function load(): ?AgeSignal { /* AgeSignal::fromArray() of what save() wrote, or null */ }
    public function save(AgeSignal $signal): void { /* keep $signal->toArray(), for the visit only */ }
}
```

Un magasin ne garde le signal pas plus longtemps que la visite, et jamais sur le compte du visiteur.
