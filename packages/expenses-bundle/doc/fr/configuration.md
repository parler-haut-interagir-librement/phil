<!-- phil-dev source-sha256=684f20f2811a9827f6d1be2a0aaa871dffc9c80d9e067ebfe7beacad8958f28b -->
# Configuration

La configuration du bundle se trouve sous `phil_expenses` :

```yaml
# config/packages/phil_expenses.yaml
phil_expenses:
    currency: CAD
    policy: |
        Claim within 60 days of the expense. Keep every receipt above 25 $.
        Travel by car is reimbursed at 0.70 $ a kilometre.
    receipt_required_above: '25.00'
    second_approval_above: '1000.00'
    mileage:
        rate: '0.70'
        unit: km
    taxes:
        GST: '5'
        QST: '9.975'
    categories:
        meals:
            label: Meals
            account: '5100'
            taxes: [GST, QST]
            limit: '80.00'
        travel:
            label: Travel
            account: '5200'
        office:
            label: Office supplies
            account: '5300'
            taxes: [GST, QST]
    repeat_batch: 500
```

Les montants sont des décimaux de la devise, entre guillemets : YAML lit `25.10` comme un nombre à virgule flottante,
que le bundle refuse.

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `currency` | requise | Le code ISO 4217 de chaque note, en majuscules. |
| `policy` | requise | Le texte de la politique, montré à chaque demandeur avant qu'il soumette ; une note en garde le SHA-256. |
| `receipt_required_above` | `'0'` | Une ligne au-dessus de ce montant demande un reçu ; `null` : aucune. Le kilométrage jamais. |
| `second_approval_above` | `null` | Une note au-dessus de ce total demande une seconde approbation, par une autre personne ; `null` : jamais. |
| `mileage.rate` | aucun | Le taux par unité de distance, deux décimales plus fin que la devise au plus ; pas de kilométrage sans lui. |
| `mileage.unit` | `km` | `km` ou `mi`. |
| `taxes` | `{}` | Les taxes récupérables que nomment les catégories, par code comme `GST`, chacune avec son taux en pourcentage comme `9.975`. |
| `categories` | requise | Les sortes de dépenses que la politique accepte, par code : 1 à 64 lettres minuscules, chiffres, `.`, `_` ou `-`. |
| `repeat_batch` | `500` | Combien de notes répétées un passage de la commande quotidienne rédige au plus, de 1 à 10 000. |

Chaque catégorie :

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `label` | requise | Son nom, de 1 à 255 caractères, tel qu'un demandeur le lit. |
| `account` | `null` | Le compte du plan comptable où elle s'inscrit : 1 à 32 lettres, chiffres, `.`, `_` ou `-`. |
| `taxes` | `[]` | Les codes des taxes que ses montants comprennent et que l'organisation récupère. |
| `limit` | `null` | Le plus qu'une de ses lignes peut réclamer ; aucune limite si `null`. |

Une politique erronée — une devise inconnue, un montant plus fin que la devise, une taxe sans taux — échoue à la
construction du conteneur.
