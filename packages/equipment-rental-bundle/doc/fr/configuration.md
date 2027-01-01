<!-- phil-dev source-sha256=f5563230e2871baddc7b9b88799a2bbf3a68b2aadfd7c41fa765d89e646b7ef6 -->
# Configuration

Chaque option a une valeur par défaut. Cet exemple les règle toutes :

```yaml
# config/packages/phil_equipment_rental.yaml
phil_equipment_rental:
    table_prefix: phil_equipment_rental_
    timezone: America/Toronto
    counter_hours: App\Rental\CounterHours
    hold_minutes: 30
    step: 60
    day_count: calendar
    deposit_holder: App\Rental\StripeDeposits
    renters: App\Rental\Renters
    keep_days: 365
    roles:
        counter: ROLE_RENTAL_COUNTER
        admin: ROLE_RENTAL_ADMIN
    pages:
        layout: base.html.twig
        per_page: 25
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `table_prefix` | `phil_equipment_rental_` | Le préfixe des neuf tables : de 1 à 40 minuscules, chiffres ou `_`. |
| `timezone` | `UTC` | Le fuseau du comptoir : ses heures, son calendrier, les dates de ses pages. |
| `counter_hours` | aucun | Le service des heures d'ouverture, un `Phil\Reservation\Contract\Availability`. Toujours ouvert sans lui. |
| `hold_minutes` | `30` | Le temps qu'une retenue garde ses pièces, de 1 à 10 080 minutes. |
| `step` | `60` | Les minutes entre deux débuts proposés, à partir de 30 ; il divise une journée exactement. |
| `day_count` | `calendar` | Comment les jours facturés se comptent : `calendar`, chaque jour touché, ou `twenty_four_hours`, chaque tranche de 24 heures commencée. |
| `deposit_holder` | aucun | Le service qui retient les dépôts chez un fournisseur de paiement. Sans lui, ils sont notés à la main. |
| `renters` | aucun | Le service qui dit qui sont les personnes. Sans lui, la page « Mes locations » n'existe pas. |
| `keep_days` | `365` | Les jours qu'une location est gardée une fois fermée et réglée, 30 au moins. |
| `roles.counter` | `ROLE_RENTAL_COUNTER` | Le rôle du comptoir. |
| `roles.admin` | `ROLE_RENTAL_ADMIN` | Le rôle de l'équipement et des lots. |
| `pages.layout` | celui du bundle | Le gabarit que les pages étendent : il définit les blocs `title` et `content`. |
| `pages.per_page` | `25` | Les lignes d'une page de liste, 100 au plus. |

Aucun rôle ne comprend l'autre : utilisez `role_hierarchy` quand une personne administre et travaille aussi au comptoir.
