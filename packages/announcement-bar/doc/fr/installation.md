<!-- phil-dev source-sha256=80a1842c4be4fa3d3846cadd5780e1a5f653e94484947066dc63675de084062f -->
# Installation

```sh
composer require phil/announcement-bar
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-mbstring`, et `phil/url`, qui lit les adresses absolues
des liens comme un navigateur les lit.

## Une première barre

L'application construit un `Board` à partir des annonces qu'elle conserve, dans l'ordre des éditeurs, et un `Visitor` à
partir de la requête. `select()` donne l'annonce à afficher, ou null.

```php
use Phil\AnnouncementBar\Announcement;
use Phil\AnnouncementBar\Audience;
use Phil\AnnouncementBar\Board;
use Phil\AnnouncementBar\Dismissals;
use Phil\AnnouncementBar\Level;
use Phil\AnnouncementBar\Visitor;
use Phil\AnnouncementBar\Visitors;

$board = new Board([
    new Announcement(
        'spring-sale',
        'Spring sale: 20 % off every workshop until Sunday.',
        startsAt: new DateTimeImmutable('2027-04-01 00:00', $zone),
        endsAt: new DateTimeImmutable('2027-04-05 00:00', $zone),
        audience: new Audience(paths: ['/workshops']),
    ),
    new Announcement(
        'volunteer-briefing',
        'Volunteers: the briefing moves to room B.',
        Level::Warning,
        audience: new Audience(Visitors::SignedIn, roles: ['ROLE_VOLUNTEER']),
    ),
]);

$visitor = new Visitor(
    $request->getPathInfo(),
    signedIn: null !== $user,
    roles: $user?->getRoles() ?? [],
    locale: $request->getLocale(),
    dismissals: Dismissals::fromString($request->cookies->getString('announcements')),
);

$announcement = $board->select($visitor, $clock->now());
```

## Le temps

Chaque méthode qui dépend du temps prend l'instant présent de l'horloge de l'application : la bibliothèque ne lit
aucune horloge à elle, ce qui la garde testable et identique sur chaque serveur. Les instants sont comparés comme des
instants, quels que soient leurs fuseaux horaires.

## Les bornes

Chaque valeur est vérifiée quand elle est construite, et `Exception\InvalidAnnouncement` ou `Exception\InvalidPlacement`
nomme ce qui est refusé.

| Valeur | Borne |
|---|---|
| Identifiant | 1 à 64 lettres ASCII minuscules, chiffres et traits d'union intérieurs |
| Message | 1 à 280 caractères, sur une seule ligne |
| Libellé du lien | 1 à 80 caractères, sur une seule ligne |
| Chemin du lien | 1 à 2 048 octets d'ASCII visible |
| Listes d'un public | 50 entrées chacune |
| Rôle | 1 à 100 octets d'ASCII visible |
| Chemin d'un public ou d'un visiteur | 1 à 512 octets d'ASCII visible, à partir de `/` |
| Rôles d'un visiteur | 100 |
| Tableau | 500 annonces |
| Fermetures | 50 clés, un texte conservé de 4 100 octets |
