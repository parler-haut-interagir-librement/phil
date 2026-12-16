<!-- phil-dev source-sha256=ba70f4decc63cff1991d18331406662e790707f68944db6d1f1387a3dc7fd271 -->
# Configuration

La configuration du bundle vit sous `phil_age_gate` :

```yaml
# config/packages/phil_age_gate.yaml
phil_age_gate:
    thresholds: [14, 18]
    store: ~
    form: true
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `thresholds` | `[14, 18]` | Les âges où les tranches sont coupées, en années entières croissantes de 1 à 150 : `[14, 18]` offre moins de 14 ans, de 14 à 17 ans, 18 ans et plus. L'âge minimal d'un contenu vaut 0 ou l'un d'eux. |
| `store` | `null` | Le service de l'application qui implémente `AgeSignalStore` de phil/age-gate, à la place de la session. |
| `form` | `true` | Le formulaire neutre et sa réponse ; `false` n'enregistre ni l'un ni l'autre, pour une application qui n'accepte que des signaux venus d'ailleurs. |

Chaque tranche est montrée quoi que demande la page : choisissez les seuils dont le contenu du site a besoin, sans plus,
pour que le formulaire reste court. `[13, 14, 16, 18]` sert des contenus pour 13, 14 (l'âge du consentement au Québec),
16 et 18 ans et plus.
