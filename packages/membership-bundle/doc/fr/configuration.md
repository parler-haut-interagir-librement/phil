<!-- phil-dev source-sha256=b55078a7bf4e6df2b940989d0e5f9426824666bc880047b9ae9ee9145398fedc -->
# Configuration

La configuration du bundle se trouve sous `phil_membership` :

```yaml
# config/packages/phil_membership.yaml
phil_membership:
    timezone: America/Toronto
    levels:
        individual:
            term: anniversary
            months: 12
            grace_days: 30
            quotas: { guest-tickets: 1 }
            offers: [individual-yearly]
            products: [members-tee]
        family:
            term: fixed
            months: 12
            anchor: '09-01'
            grace_days: 30
            attached_members: 4
            quotas: { guest-tickets: 2 }
            offers: [family-yearly, family-monthly]
        pass:
            term: anniversary
            months: 6
            uses: 10
            parallel_use: false
            transferable: true
        honorary:
            term: lifetime
    default_quotas:
        guest-tickets: 0
    reminders:
        days_before: 30
        batch: 500
    organizations: false
```

| Option | Par défaut | Ce qu'elle fait |
|---|---|---|
| `timezone` | le fuseau horaire par défaut de PHP | Le fuseau horaire de l'organisme, où les périodes fixes finissent à minuit. |
| `levels` | aucun | Les niveaux d'adhésion, par code : 1 à 64 lettres minuscules, chiffres, points, tirets ou soulignés. |
| `levels.*.term` | `anniversary` | `anniversary` : à partir du jour de l'adhésion ou du renouvellement ; `fixed` : selon le calendrier de l'organisme, à partir de l'ancrage ; `lifetime` : ne finit jamais. |
| `levels.*.months` | `12` | Combien de mois dure une période : 1 à 120 ; une période fixe dure 1, 2, 3, 4, 6 ou 12 mois, pour que chaque année ait les mêmes bornes. |
| `levels.*.anchor` | `01-01` | Où commencent les périodes fixes, en `MM-JJ` avec un jour jusqu'à 28 : `01-01` pour l'année civile, `09-01` pour une année à partir de septembre. |
| `levels.*.grace_days` | `0` | Combien de jours, de 0 à 366, une adhésion reste en règle après sa fin et se renouvelle sans interruption. |
| `levels.*.uses` | `null` | Combien d'usages sert une adhésion ; `null` pour aucune limite. |
| `levels.*.parallel_use` | `true` | Si une adhésion sert deux usages sur le même temps. |
| `levels.*.transferable` | `false` | Si une adhésion sert quelqu'un d'autre que son détenteur et ses membres rattachés. |
| `levels.*.attached_members` | `0` | Combien de membres rattache un détenteur : une famille, le personnel d'un organisme. |
| `levels.*.quotas` | aucun | La quantité de chaque quota que le niveau accorde, par clé. |
| `levels.*.offers` | aucune | Les codes des offres d'abonnement de phil/commerce-subscription-bundle qui paient le niveau ; une offre paie un niveau au plus. |
| `levels.*.products` | aucun | Les produits que le niveau ouvre à ses membres, comme l'application les nomme. |
| `default_quotas` | aucun | La quantité de chaque quota pour quelqu'un à qui aucun niveau ne l'accorde ; zéro pour une clé absente. |
| `reminders.days_before` | `30` | Combien de jours, de 1 à 366, avant sa fin une adhésion fait l'objet d'un rappel. |
| `reminders.batch` | `500` | Combien de rappels une exécution envoie au plus, de 1 à 10 000. |
| `organizations` | `false` | Si phil/commerce-subscription-bundle lit ses organisations dans les adhésions : un membre rattaché à une adhésion se sert des abonnements du détenteur. |

Un niveau erroné — une durée fixe de cinq mois, un ancrage le 30, une offre nommée par deux niveaux — échoue à la
construction du conteneur, pas à l'adhésion d'un membre.
