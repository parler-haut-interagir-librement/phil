<!-- phil-dev source-sha256=60c623c78317096f3c79e961e5102c16848bca6a147a959d47ae1efffbcbc134 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/content-expiry` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Unreleased

La prochaine version est 0.1.0-alpha.

### Ajouté

- `ExpiryRule` et `ExpiryRules` : par genre de contenu, l'âge annoncé aux lecteurs, le délai entre deux vérifications, la
  durée de vie d'un contenu et l'action à sa date.
- `Freshness` : l'état d'un contenu — sous embargo, expiré, non vérifié, à vérifier bientôt, ancien ou à jour — et son âge.
- `Reviews` : un responsable par contenu et par langue, et des vérifications qui attestent la version lue, une langue à la
  fois.
- `Reminders` : `ReviewReminder` avant la fin d'une vérification, puis quand elle est échue, chacun envoyé une fois.
- `ExpiryPlanner` : un embargo, et une date d'expiration avec sa propre action.
- `Visibility` : si les dates d'un contenu laissent le public le lire, et un aperçu juste avant chaque date et à cette date.
- `Expiration`, `MarkExpired`, `UnpublishContent`, `MoveToSection`, `ApplyTransition` et le port `ExpiryAction`.
- `ExpiryTransitionHandler` et `SchedulerExpirySchedule`, sur `phil/scheduled-transitions-bundle` : une transition planifiée
  pour un contenu supprimé est close avec son motif.
- `EmbargoGuard` : un contenu que ses dates cachent ne peut pas être publié, ni par un horaire ni à la main.
- `TrackPublishedContent`, `AuditExpiry` et la commande `phil:content-expiry:run`.
- `PersonalData` : l'export et l'effacement de ce qui est gardé d'une personne.
- `DbalExpiryStore` et `InMemoryExpiryStore`.
- Des gabarits Twig qui marchent sans JavaScript, et des textes en anglais et en français.
- La documentation dans `doc/`, avec son miroir français.
