<!-- phil-dev source-sha256=c7383353b70049376eba508985cb4b20e960ea3aa749155717f80dbb60dc2d95 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/content-expiry` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Les dépendances de développement acceptent `phil/audit-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4.

### Sécurité

- Exige `phil/content-bundle` 0.7.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.0-alpha - 2026-12-29

### Ajouté

- `ExpiryRule` et `ExpiryRules` : par genre de contenu, l'âge annoncé aux lecteurs, le délai entre deux vérifications,
  la durée de vie d'un contenu et l'action à sa date.
- `Freshness` : l'état d'un contenu — sous embargo, expiré, non vérifié, à vérifier bientôt, ancien ou à jour — et son
  âge.
- `Reviews` : un responsable par contenu et par langue, et des vérifications qui attestent la version lue, une langue à
  la fois.
- `Reminders` : `ReviewReminder` avant la fin d'une vérification, puis quand elle est échue, chacun envoyé une fois ;
  celui qui échoue cinq fois, ou le nombre que vous donnez, est abandonné, et le panneau du responsable le dit.
- `ExpiryPlanner` : un embargo, et une date d'expiration avec sa propre action. `ExpiryAccess` est interrogé sur
  l'opération, l'action et la cible mêmes : une date ne publie et ne supprime rien pour qui n'en a pas le droit.
- `Visibility` : si les dates d'un contenu laissent le public le lire, et un aperçu juste avant chaque date et à cette
  date.
- `Expiration`, `MarkExpired`, `UnpublishContent`, `MoveToSection`, `ApplyTransition`, `TrashContent` et le port
  `ExpiryAction`.
- `MissedDates` : une expiration abandonnée par l'horaire est planifiée de nouveau chaque jour, avec son motif et un
  événement `ExpiryBlocked` pour avertir l'équipe ; de même pour la publication d'un embargo qui a été avancée,
  faite en retard avec un événement `PublicationMissed` quand l'embargo est fini. Le motif ne porte jamais le message
  d'une erreur imprévue, qui va au journal.
- `RemoveExpiryOnRestore` : un contenu restauré de la corbeille perd sa date d'expiration, et le panneau des dates le
  dit.
- `ExpiryTransitionHandler` et `SchedulerExpirySchedule`, sur `phil/scheduled-transitions-bundle` : une transition
  planifiée pour un contenu supprimé est close avec son motif.
- `EmbargoGuard` : un contenu que ses dates cachent ne peut pas être publié, ni par un horaire ni à la main.
- `TrackPublishedContent`, `AuditExpiry` et la commande `phil:content-expiry:run`.
- `PersonalData` : l'export et l'effacement de ce qui est gardé d'une personne.
- `DbalExpiryStore` et `InMemoryExpiryStore`.
- Des gabarits Twig dessinés avec les recettes de `phil/ux-kit-bundle`, qui marchent sans JavaScript, et des textes en
  anglais et en français.
- La documentation dans `doc/`, avec son miroir français.
