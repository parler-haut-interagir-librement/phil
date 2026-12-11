# Configuration

The module's configuration lives under `phil_commerce_promotions`. Without one, every promotion is shown in its own
label.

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

| Option | Default | What it does |
|---|---|---|
| `translations.locales` | `{}` | The locales labels are shown in, each with the locales tried after it. A locale `phil/locale-dimensions` cannot read fails the container build. |
| `margin_floor.enabled` | `false` | Holds the stacked discounts to a margin floor; on as soon as the block is written. |
| `margin_floor.margin` | required | The least margin on the discounted price, in parts per million: `200000` for 20 %; 0 to 999999. |
| `margin_floor.action` | `warn` | `warn` keeps the discounts and lets `MarginFloor::breaches()` name the lines below the floor; `refuse` cuts them back to it. |

With locales declared, `PromotionTexts` reads each label in the request's locale — the translator's, read at each
call, so a worker serves each request in its own —, and the discounts of an order carry the label in that locale. A
locale not declared, or a translation whose label is not written yet, falls back to the promotion's own label.

With a margin floor, the costs come from the catalogue's `ProductCosts`: the logistics module's costing when the
application registers it, or the application's own `UnitCosts`. See [How promotions add up](promotions.md#the-margin-floor).
