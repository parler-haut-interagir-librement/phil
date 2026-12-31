<!-- phil-dev source-sha256=570ff9c611d53cf6195e97be88710d831f7dea3519021147a0b5a9b44344ec4d -->
# Référence

## Les services

| Service | Ce qu'il fait |
|---|---|
| `Application\Absences` | `record()`, `change()`, `remove()` et `overlapping()`. |
| `Application\SpecialDates` | `set()` et `remove()`. |
| `Application\AwayNotices` | `for()` : pourquoi une demande est refusée, et à qui s'adresser. |
| `Application\HolidayFeeds` | `refreshDue()`, `refresh()` et `overview()`. |
| `Application\HolidayCalendars` | `of()` : les jours fériés qu'une ressource prend. |
| `Application\AvailabilityPurge` | `run()` : efface ce qui n'est plus gardé. |
| `Application\StoredResourceHours` | Les heures données à `phil/reservation-bundle`. |

`change()` lance `AbsenceConflict` quand l'absence a changé depuis la version lue, et `AbsenceNotFound` quand elle a été
supprimée.

## Les routes

| Route | Chemin | Page |
|---|---|---|
| `phil_availability_absences` | `/` | La liste ; `?show=past` pour celles qui sont finies |
| `phil_availability_absence_new` | `/new` | Le formulaire ; `?resource=` en choisit une |
| `phil_availability_absence` | `/{id}` | Une absence |
| `phil_availability_absence_edit` | `/{id}/edit` | Son formulaire |
| `phil_availability_absence_delete` | `/{id}/delete` | Sa suppression, confirmée |
| `phil_availability_resource` | `/resources/{resource}` | Les réglages d'une ressource, pour un responsable |
| `phil_availability_dates` | `/resources/{resource}/dates` | Ses dates à part |
| `phil_availability_date_delete` | `/resources/{resource}/dates/{day}/delete` | Un jour qui reprend ses heures habituelles, en POST |
| `phil_availability_holidays` | `/holidays` | Les calendriers, pour un responsable |
| `phil_availability_holidays_refresh` | `/holidays/{feed}/refresh` | Un flux relu maintenant, en POST |

## Les commandes

| Commande | Ce qu'elle fait |
|---|---|
| `phil:availability:purge` | Efface les absences et les dates à part qui ne sont plus gardées. |
| `phil:availability:refresh-holidays` | Lit les flux qui sont dus. |

L'horaire `phil_availability` fait les deux : la purge à 3 h 30 UTC, les flux dus toutes les 15 minutes.

## Twig

| | |
|---|---|
| `availability_notice(resource, from, until, quantity = 1)` | Un `AwayNotice`, ou null quand le moment est ouvert. |

Les filtres `availability_span`, `availability_moment` et `availability_hours` servent aux gabarits du bundle.

## Les tables

| Table | Une ligne pour |
|---|---|
| `phil_availability_absence` | Une absence |
| `phil_availability_date` | Une ressource et un jour |
| `phil_availability_resource` | Les réglages d'une ressource |
| `phil_availability_feed` | L'état d'un flux, sans son adresse |
