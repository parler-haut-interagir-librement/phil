<!-- phil-dev source-sha256=d48cc5de74a35cf3f2518f1e13239ef4836c586f7d182ce5c2d63d719e8a1bb6 -->
# Configuration

La configuration du bundle se trouve sous `phil_invoicing` :

```yaml
# config/packages/phil_invoicing.yaml
phil_invoicing:
    store: doctrine
    connection: default
    number_prefix: 'INV-'
    number_digits: 8
    terms:
        net_days: 30
        discount_percent: '2'
        discount_days: 10
    reminder_days: [1, 7, 30]
    sender: App\Invoicing\MailedInvoices
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Inscrit les services du bundle ; `false` n'en inscrit aucun. |
| `store` | `doctrine` | Où les factures sont gardées et numérotées : `doctrine`, ou `memory` pour les tests, numérotées à partir de 1 en mémoire. |
| `connection` | `default` | La connexion Doctrine DBAL de la table : celle du gestionnaire d'entités de phil/commerce-bundle, pour qu'une facture et son numéro soient enregistrés dans une même transaction. |
| `number_prefix` | `INV-` | Imprimé devant chaque numéro ; jusqu'à 16 caractères ASCII visibles, distinct des préfixes des autres types de documents. |
| `number_digits` | `8` | La séquence est complétée de zéros jusqu'à ce nombre de chiffres, de 1 à 18 : `INV-00000001`. |
| `terms.net_days` | `30` | Les jours de l'émission à l'échéance, de 0 à 365. |
| `terms.discount_percent` | `null` | L'escompte de règlement en pourcentage décimal, `'2'` pour 2 % ; aucun quand il vaut null. |
| `terms.discount_days` | `0` | Les jours après l'émission pendant lesquels l'escompte est acquis, moins que `net_days`. |
| `reminder_days` | `[1, 7, 30]` | Les jours après l'échéance de chaque relance, chacun au-dessus du précédent, de 1 à 365 ; `[]` n'en envoie aucune. |
| `sender` | `null` | Le service, un `InvoiceSender`, qui envoie factures et relances ; `send()` et les relances lèvent `InvoiceNotSent` tant qu'il n'est pas nommé. |

Des conditions, des jours de relance ou un préfixe que le bundle refuse arrêtent la construction du conteneur, jamais la
première facture.
