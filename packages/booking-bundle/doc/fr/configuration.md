<!-- phil-dev source-sha256=d44a400fdc686567db390e28b4abcccb96583e4c66a2ffa05df2c5b6b0b1b6cd -->
# Configuration

La configuration du bundle se trouve sous `phil_booking` :

```yaml
# config/packages/phil_booking.yaml
phil_booking:
    enabled: true
    charges: App\Booking\StripeAppointmentCharges
    appointment_types:
        consultation:
            resource: 0193a0c4-7f1e-7b55-9a8e-3c1d2e4f5a6b
            durations: [30, 60]
            step: 15
            cancellation:
                notice: 1440
                late_fee: '25.00'
                no_show_fee: '40.00'
                currency: CAD
                reschedulable: true
        visite:
            resource: 0193a0c4-8a2b-7c66-8b9f-4d2e3f5a6b7c
            durations: [60]
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `charges` | `null` | Le service qui prélève les frais, une implémentation de `AppointmentCharges`. Sans lui, `cancel()` et `noShow()` rendent les frais et rien n'est prélevé. |
| `appointment_types` | `{}` | Les types offerts, par identifiant. |
| `appointment_types.*.resource` | obligatoire | L'identifiant de la ressource de `phil/reservation-bundle` que prennent les rendez-vous. |
| `appointment_types.*.durations` | obligatoire | Les durées offertes, en minutes, de 1 à 1440, chacune une fois ; la première est prise quand aucune n'est demandée. |
| `appointment_types.*.step` | `null` | Les minutes entre deux départs que liste `slots()`, de 1 à 1440, comptées depuis minuit à l'heure de la ressource ; la durée demandée quand il est omis. Une journée liste au plus ses 1000 premiers départs. |
| `appointment_types.*.cancellation.notice` | `0` | Combien de minutes avant le début une annulation ou un déplacement est encore à temps ; à la dernière seconde, il l'est encore. |
| `appointment_types.*.cancellation.late_fee` | `null` | Les frais d'un rendez-vous réservé que son titulaire annule passé le préavis, en décimal de la devise. |
| `appointment_types.*.cancellation.no_show_fee` | `null` | Les frais d'un rendez-vous réservé que son titulaire a manqué, en décimal de la devise. |
| `appointment_types.*.cancellation.currency` | `CAD` | Le code ISO 4217 des deux frais. |
| `appointment_types.*.cancellation.reschedulable` | `true` | Si un rendez-vous réservé peut être déplacé avant le préavis. |
| `away_periods` | `null` | Le service qui donne les absences, une implémentation de `AwayPeriods`. |
| `packages` | `false` | Les forfaits de séances, sur `phil/commerce-stored-value-bundle` ; demande ce bundle. |
| `analytics_site` | `null` | Le site de `phil/analytics-bundle` qui compte les annulations de la page ; demande ce bundle. |
| `page.enabled` | `false` | Active la [page](page.md) ; toute option sous `page` l'active aussi. |
| `page.secret` | `%kernel.secret%` | Le secret des adresses signées et de la limite, d'au moins 16 octets. |
| `page.layout` | `@PhilBooking/layout.html.twig` | Le gabarit que les pages étendent. |
| `page.embed_origins` | `[]` | Les sites qui peuvent encadrer la page, chacun un schéma et un hôte, avec son port s'il y en a un ; `https://*.example.org` nomme tous les sites d'un domaine. |
| `page.retention_days` | `90` | Les jours après lesquels `phil:booking:purge` efface les données personnelles d'un rendez-vous fini, de 1 à 3650. |
| `page.deposits` | `null` | Le service qui prend les dépôts, une implémentation de `AppointmentDeposits` ; obligatoire dès qu'un type en a un. |
| `page.holder` | `null` | Le service qui sait qui est connecté, une implémentation de `CurrentHolder`. |
| `page.rate_limit.enabled` | `true` | Limite les réservations d'un réseau ; `rate_limit: false` l'éteint. |
| `page.rate_limit.limit` | `10` | Les réservations permises dans l'intervalle. |
| `page.rate_limit.interval` | `10 minutes` | L'intervalle. |
| `page.rate_limit.cache_pool` | `cache.app` | Le bassin de cache qui garde le compte, sur un stockage que les serveurs partagent. |
| `page.rate_limit.single_server` | `false` | Accepte en production un bassin local au serveur. |
| `page.types` | `{}` | Les types qui ont une page, par l'identifiant de `appointment_types`. |
| `page.types.*.label` | `null` | Le nom, ou sa clé de traduction ; l'identifiant quand il est omis. |
| `page.types.*.description` | `null` | Le texte sous le nom, ou sa clé de traduction. |
| `page.types.*.deposit` | `null` | Le dépôt, en décimal de la devise. |
| `page.types.*.currency` | `CAD` | Le code ISO 4217 du dépôt. |
| `page.types.*.form` | `null` | La clé du formulaire de `phil/forms-bundle` dont les questions sont posées. |
| `page.types.*.private` | `false` | N'ouvre le type que par un lien privé ou une proposition. |
| `page.types.*.cancellable` | `true` | Si le visiteur peut annuler sur la page. |
| `page.types.*.continue_url` | `null` | Où mène ensuite la confirmation : une adresse `http` ou `https`, ou un chemin. |

Des frais ou un dépôt s'écrivent entre guillemets, `'25.00'` : un nombre nu est refusé. Des frais qui ne sont pas
au-dessus de zéro, une devise qui n'en est pas une, ou deux types de même identifiant arrêtent la première utilisation
du service `AppointmentTypes`. La ressource garde tout le reste : ses heures, ses tampons, son préavis minimal pour une
nouvelle réservation, sa propre grille de départs, qui refuse encore un départ du pas du type qui n'y tombe pas, et ses
rappels, réglés sur la `BookableResource` de `phil/reservation-bundle`.
