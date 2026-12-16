<!-- phil-dev source-sha256=25918624cabaadca18094eba1c7af8d6b5b523d735cfa591960c9a37be1fd482 -->
# Utilisation

## Le fuseau où écrit le serveur

`VisitorTimeZone` choisit le fuseau du visiteur servi : celui de son compte s'il en a choisi un, sinon celui de
l'événement quand l'heure est celle d'un événement, sinon celui du site. Il lit le compte une fois par requête, quel que
soit le nombre d'heures d'une page, et l'oublie entre les requêtes d'un worker.

```twig
{{ phil_time_zone() }}                      {# America/Toronto: the account's, else the site's #}
{{ phil_time_zone('Europe/Paris') }}        {# the account's, else the event's #}
```

Un fuseau est un `DateTimeZone` ou un nom IANA ; un nom qui n'en est pas un lance `InvalidTimeArgument`, une erreur du
gabarit.

## Une heure

`phil_local_time(instant)` écrit une heure qui n'appartient à aucun lieu, comme le moment d'un message, dans le fuseau
du visiteur et la langue de la requête :

```twig
{{ phil_local_time(message.postedAt) }}
```

```html
<time datetime="2026-12-11T22:30:00Z" data-controller="phil--timezone-display--local-time" …>
    <span data-phil--timezone-display--local-time-target="text">Dec 11, 2026, 5:30 PM</span>
    <abbr data-phil--timezone-display--local-time-target="abbreviation">EST</abbr></time>
```

Le contrôleur `local-time` réécrit la date, l'heure et le nom court du fuseau dans le fuseau du navigateur.

## Un événement

`phil_event_time(instant, zone, attendance)` écrit l'heure d'un événement, tenu `in-person` (en personne) par défaut :

```twig
{{ phil_event_time(game.startsAt, game.venueZone) }}
{{ phil_event_time(stream.startsAt, stream.zone, 'online') }}
```

En personne, l'heure du lieu fait foi : elle est écrite dans le fuseau du lieu, avec sa ville, puis vient l'heure du
visiteur, « 19 h HNE à Toronto, 1 h UTC+1 chez vous ». La partie du visiteur est cachée quand le serveur ne connaît
aucun autre fuseau ou que les décalages concordent à cet instant ; le contrôleur la remplit et la montre quand le
décalage du navigateur diffère. En ligne, l'heure est écrite dans le seul fuseau du visiteur, comme l'écrit
`phil_local_time()`.

Les mots « à Toronto » et « chez vous » viennent du catalogue `phil_timezone_display`, en anglais et en français ;
redéfinissez `time.at_venue` et `time.for_visitor` dans les traductions de l'application pour les changer.

## Un gabarit propre à l'application

`phil_displayed_time(instant, zone = null, attendance = 'online')` donne le `DisplayedTime` de la bibliothèque —
l'instant en UTC, l'heure montrée, celle du visiteur, et les attributs de l'élément `<time>` — pour un gabarit qui
formule lui-même les parties. Échappez les attributs comme les autres :

```twig
{% set time = phil_displayed_time(game.startsAt, game.venueZone, 'in-person') %}
<time{% for name, value in time.attributes %} {{ name }}="{{ value }}"{% endfor %}>…</time>
```

## La proposition du fuseau du navigateur

`phil_time_zone_offer()` écrit la proposition pour un compte connecté qui n'a pas de fuseau et ne l'a pas refusée, et
rien sinon :

```twig
{{ phil_time_zone_offer() }}
```

Le formulaire est `hidden` : le contrôleur `browser-time-zone` y inscrit le fuseau du navigateur et le montre, et il
reste caché quand le navigateur n'en donne aucun ou n'exécute pas JavaScript. Rien n'est envoyé avant la réponse du
visiteur.

Sa réponse va à la route `phil_timezone_display_offer` avec un jeton CSRF :

| Réponse | Ce qui arrive |
|---|---|
| `accept` | Le fuseau qu'a inscrit le navigateur est enregistré sur le compte, à moins que le compte en ait choisi un depuis l'affichage de la page. Un nom qui n'est pas un fuseau IANA donne 422 et n'enregistre rien. |
| `decline` | Le refus est retenu, pour ne plus le demander au compte ; un fuseau déjà enregistré reste. |
| toute autre | 422. |

Un formulaire sans son jeton donne 403. Le visiteur est ensuite renvoyé, par un 303, à la page d'où il a répondu, si
c'est un chemin du site ; à `/` sinon, pour que le formulaire ne puisse envoyer personne ailleurs. Un visiteur non
connecté est renvoyé sans que rien soit enregistré.
