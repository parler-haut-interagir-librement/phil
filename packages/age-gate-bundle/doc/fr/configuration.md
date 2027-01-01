<!-- phil-dev source-sha256=ce2f339b6120ec8cda310cdd063c4c609f6dadb057ca0861919a4f2fef333610 -->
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
| `thresholds` | `[14, 18]` | Les âges où les tranches sont coupées, en années entières croissantes de 1 à 150 : `[14, 18]` offre moins de 14 ans, de 14 à 17 ans, 18 ans et plus. L'âge minimal d'un contenu vaut 0 ou l'un d'eux. Ajouter un seuil peut rendre indéterminée une réponse déjà donnée, jusqu'à la fin de la session, et le formulaire ne revient pas : la page doit le dire. |
| `store` | `null` | Le service de l'application qui implémente `AgeSignalStore` de phil/age-gate, à la place de la session. Un magasin qui dure plus que la visite rend faux l'avis du formulaire : remplacez `form.privacy`. |
| `form` | `true` | Le formulaire neutre et sa réponse ; `false` n'enregistre ni l'un ni l'autre, pour une application qui n'accepte que des signaux venus d'ailleurs. |

Chaque tranche est montrée quoi que demande la page : choisissez les seuils dont le contenu du site a besoin, sans plus,
pour que le formulaire reste court. `[13, 14, 16, 18]` sert des contenus pour 13, 14 (l'âge du consentement au Québec),
16 et 18 ans et plus.
