<!-- phil-dev source-sha256=d3f5d3606b00054cac0e902d2133feacd2711e15a553dce7ad705b01a2b84cdd -->
# Configuration

La configuration du bundle se trouve sous `phil_rules` :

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

| Option | Valeur par défaut | Effet |
|---|---|---|
| `scopes` | `[]` | Les portées auxquelles appartiennent les règles, chacune avec ses propres types de conditions : des mots en minuscules de lettres et de chiffres joints par `.`, `_` ou `-`, 64 octets au plus. Un nom donné deux fois compte une fois. |
| `built_in` | `true` | Si chaque portée accepte les comparaisons génériques de phil/rules : `fact.equals`, `fact.in`, `fact.contains`, `fact.compare`, `fact.present` et `date.compare`. |
| `limits.max_bytes` | `65536` | La plus grande forme JSON d'une règle, de 1 à 1 048 576 octets. |
| `limits.max_depth` | `16` | La profondeur d'imbrication des conditions, de 1 à 64. |
| `limits.max_nodes` | `256` | Le nombre de conditions d'une règle, de 1 à 10 000. |
| `limits.max_evaluations` | `256` | Le nombre de feuilles qu'une évaluation évalue, de 1 à 100 000. |
| `storage` | `true` | Si les règles nommées sont conservées avec Doctrine quand DoctrineBundle est activé ; `false` laisse le mapping de côté, pour un stockage de votre cru. |
| `rules_per_request` | `256` | Le nombre de règles compilées qu'une requête garde, de 1 à 100 000 ; au-delà, la plus ancienne compilée est oubliée en premier. |

Une valeur hors de ses bornes empêche le conteneur de se compiler, tout comme un type de condition étiqueté pour une
portée que la configuration ne déclare pas. Deux types de même nom dans une même portée sont refusés, avec
`InvalidConditionType` de phil/rules, quand les portées sont construites pour la première fois.

Un paquet qui apporte sa propre portée la prépend dans son `prependExtension()` :

```php
$container->extension('phil_rules', ['scopes' => ['commerce.price']]);
```

## Sans stockage

Avec `storage: false`, ou sans DoctrineBundle, il reste les portées, les faits, `phil:rules:lint` et
`phil:rules:types`. Créez un alias de `Phil\RulesBundle\Domain\Contract\NamedRuleRepositoryInterface` vers un
stockage de votre cru pour garder le registre des règles, le voter et `phil:rules:list` ; sans stockage, le bundle les
retire.

## Abaisser une limite

Une limite abaissée après la conservation de règles rend brisées les règles qui la dépassent : elles ne sont plus
évaluées, le voter les refuse, et `phil:rules:list --broken` les énumère. Lancez-la avant le déploiement qui abaisse la
limite.
