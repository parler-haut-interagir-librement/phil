<!-- phil-dev source-sha256=2e1cf1ff61e6a41cca7dada5d836e71e000e0fda8a9a33fcb6eab56e98817203 -->
# Référence

Chaque type public du paquet, avec son rôle.

## Services

| Type | Rôle |
|---|---|
| `ExpiryPlanner` | Suit un contenu, fixe et retire son embargo et sa date d'expiration |
| `Reviews` | Nomme un responsable, atteste un contenu langue par langue |
| `VerificationReport` | Ce qu'a fait une vérification de plusieurs langues |
| `Freshness` | Donne l'état d'un contenu |
| `Visibility` | Dit si les dates laissent lire un contenu, et en donne l'aperçu |
| `Expiration` | Applique une expiration, clôt ce qui était planifié pour un contenu supprimé |
| `MissedDates` | Planifie de nouveau, une fois par jour, ce que l'horaire a abandonné |
| `MissedDatesReport` | Ce qu'il a planifié de nouveau, et combien d'avertissements ont échoué |
| `Reminders` | Envoie les rappels de vérification |
| `ReminderReport` | Combien sont partis, ont échoué et ont été abandonnés |
| `PersonalData` | Exporte et efface ce qui est gardé d'une personne |

## Règles, fiches et états

| Type | Rôle |
|---|---|
| `Rule\ExpiryRule` | Les réglages d'un genre de contenu |
| `Rule\ExpiryRules` | La règle de chaque genre |
| `Record\ExpiryRecord` | Ce qui est gardé d'un contenu dans une langue |
| `Record\ReminderStage` | Le dernier rappel envoyé |
| `Record\ClosureReason` | Pourquoi plus rien n'est planifié |
| `State\ExpiryState` | Où en est un contenu à un instant |
| `State\ExpiryStatus` | Son état le plus pressant |
| `State\Age` | Un âge dans sa plus grande unité entière |
| `State\Audience` | Le public, ou les personnes qui peuvent lire les brouillons |
| `State\VisibilityMoment` | Ce que voit le public à un instant |

## Actions

| Type | Rôle |
|---|---|
| `Action\ExpiryActions` | Les actions que l'application offre |
| `Action\MarkExpired` | Laisse le contenu en ligne, montré comme expiré |
| `Action\UnpublishContent` | Retire le contenu du site |
| `Action\MoveToSection` | Change le contenu de rubrique |
| `Action\ApplyTransition` | Applique une transition d'un workflow de l'application |
| `Action\TrashContent` | Met le contenu à la corbeille de `phil/trash-bundle` |
| `Trash\RemoveExpiryOnRestore` | Retire la date d'expiration d'un contenu restauré de la corbeille |

## Ports

| Type | Rôle |
|---|---|
| `Contract\ExpiryAccess` | Qui peut vérifier et qui peut planifier |
| `Contract\PlanOperation` | Ce qu'une personne demande de planifier |
| `Contract\ExpiryAction` | Ce qui se passe à une date d'expiration |
| `Contract\ExpirySchedule` | Planifie une transition à une date |
| `Contract\ExpiryStore` | Garde les fiches |
| `Contract\ContentInspector` | Lit où en est un contenu |
| `Contract\ContentFacts` | Ce qu'il a lu |

## Adaptateurs

| Type | Rôle |
|---|---|
| `Dbal\DbalExpiryStore` | Les fiches dans une table |
| `Store\InMemoryExpiryStore` | Les fiches en mémoire |
| `Content\ContentManagerInspector` | Lit les contenus de `phil/content-bundle` |
| `Scheduling\SchedulerExpirySchedule` | Planifie sur `phil/scheduled-transitions-bundle` |
| `Scheduling\ExpiryTransitionHandler` | Applique `expire`, clôt les transitions d'un contenu supprimé |
| `Workflow\EmbargoGuard` | Empêche de publier ce que les dates cachent |
| `Publishing\TrackPublishedContent` | Suit un contenu à partir de sa publication |
| `Audit\AuditExpiry` | Écrit les événements dans `phil/audit-bundle` |
| `Command\RunExpiryCommand` | `phil:content-expiry:run`, le passage quotidien |

## Événements

| Type | Émis quand |
|---|---|
| `Event\ContentVerified` | Une personne a attesté un contenu |
| `Event\ContentExpired` | L'action d'un contenu a été appliquée |
| `Event\ExpiryBlocked` | Une expiration n'a pas pu être appliquée à sa date ; de nouveau chaque jour |
| `Event\PublicationMissed` | Un embargo a pris fin sans que le contenu soit publié ; de nouveau chaque jour |
| `Event\ExpiryPlanned` | Une personne a fixé, déplacé ou retiré une date |
| `Event\ExpiryClosed` | Ce qui était planifié pour un contenu supprimé a été clos |
| `Event\ReviewReminder` | Une vérification arrive bientôt à échéance, ou est échue |

## Exceptions

| Type | Lancée quand |
|---|---|
| `Exception\ContentExpiryException` | L'interface de toutes, avec la clé d'une phrase à montrer |
| `Exception\InvalidExpiry` | Une règle, une date ou un identifiant n'est pas accepté |
| `Exception\AccessDenied` | La personne ne peut pas faire cela |
| `Exception\ContentGone` | Le contenu n'existe plus |
| `Exception\ContentChanged` | La version ou la fiche a changé entre-temps |
| `Exception\NothingToExpire` | Le contenu n'a rien à faire expirer maintenant |
| `Exception\ActionRefused` | Le contenu ou l'horaire ne le permet pas maintenant |
