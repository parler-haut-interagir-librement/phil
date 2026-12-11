<!-- phil-dev source-sha256=c2a7de92abba399b96ad45d1fb75c12cb38e4ad44f98aaaefc870f09471c7ae2 -->
# Configuration

La configuration du module se trouve sous `phil_commerce_promotions`. Sans configuration, chaque promotion est
affichée sous son propre libellé.

```yaml
# config/packages/phil_commerce_promotions.yaml
phil_commerce_promotions:
    translations:
        locales:
            fr_CA: [fr]
            fr: [en]
            en: []
    margin_floor:
        margin: 200000
        action: refuse
```

| Option | Valeur par défaut | Ce qu'elle fait |
|---|---|---|
| `translations.locales` | `{}` | Les locales dans lesquelles les libellés sont affichés, chacune avec les locales essayées après elle. Une locale que `phil/locale-dimensions` ne sait pas lire fait échouer la construction du conteneur. |
| `margin_floor.enabled` | `false` | Tient les rabais cumulés à un plancher de marge ; activé dès que le bloc est écrit. |
| `margin_floor.margin` | obligatoire | La marge la plus basse sur le prix remisé, en parties par million : `200000` pour 20 % ; de 0 à 999999. |
| `margin_floor.action` | `warn` | `warn` garde les rabais et laisse `MarginFloor::breaches()` nommer les lignes sous le plancher ; `refuse` les y ramène. |

Quand des locales sont déclarées, `PromotionTexts` lit chaque libellé dans la locale de la requête — celle du
traducteur, lue à chaque appel, si bien qu'un *worker* sert chaque requête dans la sienne —, et les rabais d'une
commande portent le libellé dans cette locale. Une locale non déclarée, ou une traduction dont le libellé n'est pas
encore écrit, retombe sur le libellé propre de la promotion.

Avec un plancher de marge, les coûts viennent des `ProductCosts` du catalogue : le calcul des coûts du module de
logistique quand l'application l'enregistre, ou les `UnitCosts` propres à l'application. Voir
[Comment les promotions s'additionnent](promotions.md#le-plancher-de-marge).
