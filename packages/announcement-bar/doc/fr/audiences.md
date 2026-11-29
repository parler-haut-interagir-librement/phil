<!-- phil-dev source-sha256=c41404088f8a87e18a1b2bda7d1544851a1a2e55faeb37449148af8661e9f6d1 -->
# Publics

Une `Audience` dit qui voit une annonce. Chaque condition doit être remplie ; une liste vide ne pose aucune condition,
si bien que `new Audience()` prend tout le monde.

```php
use Phil\AnnouncementBar\Audience;
use Phil\AnnouncementBar\Visitors;

new Audience(
    visitors: Visitors::SignedIn,
    roles: ['ROLE_VOLUNTEER', 'ROLE_STAFF'],
    paths: ['/festival'],
    excludedPaths: ['/festival/checkout'],
    locales: ['fr'],
);
```

| Condition | Remplie quand |
|---|---|
| `visitors` | `Everyone` ; `SignedIn` pour les visiteurs connectés ; `Guests` pour les autres |
| `roles` | le visiteur est connecté et détient au moins un de ces rôles |
| `paths` | la page est à l'un des chemins ou sous l'un d'eux |
| `excludedPaths` | la page n'est à aucun des chemins ni sous aucun d'eux |
| `locales` | l'étiquette de langue de la page est l'une d'elles ou une variante de l'une d'elles |

## Les chemins

Un chemin commence par `/` ; sa requête et son fragment sont ignorés. `/events` prend `/events` et `/events/2027`, pas
`/eventsx` ; une barre oblique finale ne change rien, et `/` prend toutes les pages. Les chemins sont comparés octet
par octet, tels que l'application les donne : passez le chemin que le routeur a retenu, comme
`Request::getPathInfo()` de Symfony.

## Les langues

Les étiquettes de langue sont comparées en minuscules avec des traits d'union, `fr_CA` devenant `fr-ca`. Une étiquette
prend elle-même et ses variantes : `fr` prend `fr-CA` et `fr-BE`, `en-GB` ne prend que `en-GB`. Un visiteur sans locale
est hors d'un public qui définit des langues.

## Ce qu'un public n'est pas

Un public décide de ce qu'une page montre, pas de ce qu'un visiteur peut lire. Le texte d'une annonce n'a rien de
secret : un message réservé au personnel relève du contrôle d'accès de l'application, pas d'une annonce ciblant un
rôle.

## Le visiteur

`Visitor` porte ce que l'application sait du visiteur d'une page : le chemin, s'il est connecté, ses rôles,
l'étiquette de langue de la page et ses fermetures. Les rôles sont de l'ASCII visible sans espaces, 100 octets chacun
et 100 au plus.
