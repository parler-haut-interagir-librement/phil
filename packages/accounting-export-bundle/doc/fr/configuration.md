<!-- phil-dev source-sha256=a3b8797682808b4e9cc964f444b308419b1c939efdeae6b1761f859e239bc457 -->
# Configuration

La configuration du bundle se trouve sous `phil_accounting_export` :

```yaml
# config/packages/phil_accounting_export.yaml
phil_accounting_export:
    source: App\Accounting\ProcessorPayouts
    accounts:
        bank: 'Assets:Bank:Processor'
        sales: 'Income:Sales'
        refunds: ~
        fees: 'Expenses:PaymentFees'
        gift_cards: 'Liabilities:GiftCards'
        difference: 'Assets:Suspense'
        taxes:
            GST: 'Liabilities:Taxes:GST'
            QST: 'Liabilities:Taxes:QST'
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Inscrit les services du bundle ; `false` n'en inscrit aucun. |
| `source` | `null` | Le service, un `PayoutSource`, qui lit les versements ; `AccountingExporter` et la commande sont inscrits une fois qu'il est nommé. |
| `accounts.bank` | `Assets:Bank:Processor` | Où le processeur dépose. |
| `accounts.sales` | `Income:Sales` | Les ventes, avant taxes. |
| `accounts.refunds` | `null` | Les remboursements, avant taxes ; le compte des ventes, compensé avec elles, quand il vaut null. |
| `accounts.fees` | `Expenses:PaymentFees` | Les frais retenus par le processeur. |
| `accounts.gift_cards` | `Liabilities:GiftCards` | Les cartes-cadeaux vendues, dues jusqu'à ce qu'elles soient dépensées. |
| `accounts.difference` | `Assets:Suspense` | Ce sur quoi le dépôt et son activité ne s'accordent pas, à examiner. |
| `accounts.taxes` | `{}` | Le compte de chaque taxe perçue, par code de taux ; une taxe sans compte arrête l'export. |

Un compte est fait de segments séparés par `:`, chacun une majuscule ou un chiffre suivi de lettres, de chiffres ou de
`-` : `4000` et `Income:Sales` sont des comptes. Beancount ne prend que les noms sous `Assets`, `Liabilities`, `Equity`,
`Income` et `Expenses`. Un compte que le bundle refuse arrête la construction du conteneur.
