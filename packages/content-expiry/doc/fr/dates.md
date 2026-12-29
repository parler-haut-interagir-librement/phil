<!-- phil-dev source-sha256=a16e3da15d5c87bc5a27bb4deb1ed733f5b65986db9ee7879a3e749938abdc92 -->
# Embargo et expiration

Chaque date est un instant : donnez-la avec son fuseau horaire. Elle est gardée en UTC, à la seconde.

## Un embargo

```php
$planner->embargo($actor, $page, new DateTimeImmutable('2027-02-01 06:00', new DateTimeZone('America/Toronto')));
$planner->liftEmbargo($actor, $page);
```

Le contenu est publié à la date, par la transition `publish` de `phil/content-bundle`. Un contenu déjà en ligne est
refusé : retirez-le d'abord du site. Un contenu sans brouillon dans cette langue l'est aussi. Lever un embargo annule
sa publication et ne publie pas.

`EmbargoGuard` empêche de publier le contenu avant la date, que ce soit par un horaire, par l'administration ou par
`ContentManager::publish()`. Déplacez la date avec le planificateur, pas avec l'horaire de l'administration : un
`publish` qui y est avancé est refusé, puis [planifié de nouveau](#une-date-manquée) à la fin de l'embargo.

## Une expiration

```php
$planner->expireAt($actor, $page, $at);                    // the action of the kind
$planner->expireAt($actor, $page, $at, 'move', 'archives');
$planner->keep($actor, $page);                             // no expiry any more
```

| Action | Classe | À la date |
|---|---|---|
| `mark` | `MarkExpired` | Rien ne change en ligne ; le contenu est montré comme expiré |
| `unpublish` | `UnpublishContent` | Le contenu est retiré du site dans cette langue ; son brouillon reste |
| `move` | `MoveToSection` | La cible est écrite dans le champ de la rubrique, puis publiée |
| `archive` | `ApplyTransition` | Une transition d'un workflow de l'application est appliquée |
| `trash` | `TrashContent` | Le contenu va à la corbeille, dans toutes ses langues |

`mark` est toujours offerte ; l'application enregistre les autres. Un changement de rubrique est refusé tant que le
brouillon contient un autre changement, car il publierait un travail inachevé.

Une date fixée avec une action que l'application n'offre plus cache le contenu une fois venue, et l'horaire échoue :
fixez de nouveau la date avec une autre action.

Un contenu que son expiration a retiré du site ne peut pas être republié avant que sa date soit déplacée ou retirée.

## Une date manquée

L'horaire essaie une expiration trois fois, puis abandonne. `ExpiryRecord::$blockedReason` dit pourquoi, en anglais, et
le panneau des dates le montre. Une action dit pourquoi elle ne peut pas être appliquée avec `ActionRefused`, dont le
message est montré tel quel. Toute autre erreur peut nommer un fichier, un serveur ou une personne : le motif dit
seulement que le journal a les détails, et c'est le journal qui la reçoit. Une fois par jour, `MissedDates::run()`, que
la commande appelle :

- planifie de nouveau l'expiration, et émet `ExpiryBlocked` : l'écouteur de l'application avertit l'équipe, chaque jour
  jusqu'à ce que l'action soit appliquée, ou la date déplacée ou retirée ;
- planifie de nouveau la publication à la fin d'un embargo, quand elle a été avancée et refusée. Si l'embargo a pris fin
  entre-temps, le contenu est publié au passage suivant de l'horaire, et `PublicationMissed` est émis pour que l'écouteur
  avertisse l'équipe. Pour garder le contenu hors ligne, levez son embargo.

Un embargo est fini une fois le contenu publié : retiré du site plus tard, à la main, le contenu reste hors ligne.

## La corbeille

Aucune action ne supprime pour de bon. `TrashContent` demande `phil/trash-bundle`, et un `TrashHandler` de
l'application pour chaque genre de contenu.

La corbeille emporte toutes les langues d'un contenu, brouillons compris. L'action est refusée, puis [planifiée de
nouveau](#une-date-manquée), tant qu'une autre langue est en ligne, sous embargo ou a un brouillon, sauf si sa propre
date l'a envoyée à la corbeille elle aussi.

`RemoveExpiryOnRestore` retire la date d'expiration d'un contenu restauré de la corbeille, dans chaque langue, et le
panneau des dates le dit jusqu'à ce qu'une autre date soit fixée ou la mention écartée. Un embargo en cours tient
toujours ; celui qui a pris fin dans la corbeille est levé, pour que le contenu ne sorte pas de lui-même.

## Ce que voit le public

```php
use Phil\ContentExpiry\State\Audience;

$visibility->isVisible($page);                   // for the public, now
$visibility->isVisible($page, Audience::Drafts); // for someone who may read drafts: always
$visibility->preview($page);                     // one second before each date, and at the date
```

Les dates tiennent à la seconde, même quand l'horaire est en retard. La bibliothèque ne s'interpose pas entre un
lecteur et une page : un contrôleur de l'application qui tient à cette seconde demande `isVisible()` et répond 404.
`isVisible()` parle seulement des dates ; c'est `phil/content-bundle` qui sait si un contenu est en ligne.

## Un contenu supprimé

Quand une transition planifiée arrive pour un contenu supprimé depuis, `ExpiryTransitionHandler` la classe périmée,
avec le motif « Content deleted », et clôt la fiche avec `ClosureReason::ContentDeleted`. `ExpiryClosed` est émis. Le
passage quotidien fait de même pour chaque fiche, avant que la date n'arrive, et annule ce qui était planifié.

Dans un lot de transitions, un contenu supprimé défait tout le lot, et la clôture de sa fiche avec lui : le motif reste
sur les transitions, et le passage quotidien clôt la fiche.
