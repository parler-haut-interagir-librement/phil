<!-- phil-dev source-sha256=fbed025e53558c63a26b6a6904524f605c45b57f6cda09fc7992f8d549f21fc1 -->
# Configuration

Chaque option a une valeur par défaut. Voici le tout, avec un flux :

```yaml
phil_availability:
    manager_role: ROLE_AVAILABILITY_MANAGER
    self_service: true
    retention_days: 90
    layout: '@PhilAvailability/layout.html.twig'
    calendar: false
    table_prefix: phil_availability_
    holidays:
        almanac:
            enabled: false
            tags: ['holiday']
        feeds:
            quebec: { label: 'Québec', address: '%env(HOLIDAYS_QUEBEC)%' }
        refresh:
            time: '04:00'
            timezone: UTC
            retry_minutes: 60
```

| Option | Ce qu'elle fait |
|---|---|
| `manager_role` | Le rôle qui gère toutes les ressources. |
| `self_service` | Si une personne inscrit ses propres absences. À `false`, seuls les responsables le font. |
| `retention_days` | Combien de temps une absence finie est gardée, et une date à part passée : 1 à 3650 jours. |
| `layout` | Le gabarit que les pages étendent. Il définit les blocs `title` et `content`. |
| `calendar` | Montre les absences dans `phil/calendar-bundle`, par le nom de la ressource seulement. |
| `table_prefix` | Le préfixe des quatre tables. À choisir avant la première migration. |
| `holidays.almanac` | Les dates de `phil/almanac-bundle` qui ont une des étiquettes `tags` ; `almanac: true` garde l'étiquette `holiday`. La ressource doit encore suivre ce calendrier, sur sa page. |
| `holidays.feeds` | Les flux iCalendar, par identifiant : une lettre minuscule, puis des minuscules, des chiffres, `_` ou `-`. |
| `holidays.refresh.time` | Quand les flux sont lus chaque jour, de 00:00 à 23:59, dans `timezone`. |
| `holidays.refresh.timezone` | Celui de l'heure ci-dessus, de la page des jours fériés, et des jours d'un flux dont les heures sont en UTC. `UTC` par défaut : écrivez le vôtre, comme `America/Toronto`, sinon un jour férié qu'un tel flux écrit de minuit à minuit peut fermer les mauvais jours. |
| `holidays.refresh.retry_minutes` | Combien de temps après un échec un flux est relu : 5 à 1440 minutes. |

`holidays.feeds` demande `phil/calendar-import`, et `holidays.almanac` demande `phil/almanac-bundle` : sans eux, le conteneur
le dit. L'adresse d'un flux est ici seulement, jamais dans la base de données.

## Les autres bundles

`phil/booking-bundle` lit les absences et les jours fériés dès qu'il est inscrit. Pour garder votre propre service, ou aucun,
réglez l'option vous-même : la vôtre l'emporte.

```yaml
phil_booking:
    away_periods: ~
```
