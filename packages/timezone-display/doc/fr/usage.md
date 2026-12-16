<!-- phil-dev source-sha256=25a79cf4881e677b8801b6ba2ef39050c5f842e5c1528bc45cb873975ee3f55b -->
# Utilisation

## Le fuseau dans lequel le serveur écrit

Le serveur ne connaît pas le fuseau du navigateur, et ne le devine jamais d'après l'adresse IP. `DisplayTimeZone`
choisit le fuseau dans lequel il écrit une heure : celui du compte, quand le visiteur en a enregistré un, sinon celui
de l'événement, sinon celui du site.

```php
$zones = new DisplayTimeZone(new DateTimeZone('America/Toronto'));   // the site's zone
$zone = $zones->resolve($account?->timeZone(), $event?->zone());
```

La page réécrit ensuite l'heure dans le fuseau du navigateur, là où il est connu.

## L'élément `<time>`

`LocalTimeFormatter` écrit une heure par ICU pour une locale, dans les styles de date et d'heure reçus à sa
construction — `Medium` et `Short` par défaut, nommés comme `Intl.DateTimeFormat` les nomme pour que le navigateur
garde la même longueur. `format()` prend une heure qui n'appartient à aucun lieu, comme le moment d'un message ;
`formatEvent()` prend un `EventTime`. Les deux rendent un `DisplayedTime` :

| Propriété | Contient |
|---|---|
| `datetime` | L'instant en UTC, en ISO 8601, comme `2026-12-12T00:00:00Z`. |
| `shown` | Un `FormattedTime` : la date et l'heure, le nom IANA du fuseau, son abréviation à cet instant (`HNE`, `UTC+1`) et sa ville (`Toronto`, aucune pour `UTC`). |
| `visitor` | Pour un événement en personne, les mêmes parties dans le fuseau du visiteur quand son décalage diffère ; sinon null. |
| `attributes` | Les attributs de l'élément `<time>` : `datetime` et ceux du contrôleur `local-time`. |

Échappez les attributs comme les autres, et formulez les parties dans vos propres gabarits et traductions :

```html
<time datetime="2026-12-12T00:00:00Z" data-controller="phil--timezone-display--local-time" …>
    <span data-phil--timezone-display--local-time-target="text">Dec 11, 2026, 7:00 p.m.</span>
    <abbr data-phil--timezone-display--local-time-target="abbreviation">EST</abbr>
</time>
```

Le contrôleur lit l'instant dans `datetime`, l'écrit dans le fuseau du navigateur avec `Intl.DateTimeFormat` et met
la date et l'heure dans ses cibles `text`, le nom court du fuseau dans ses cibles `abbreviation`. Sans JavaScript, ou
quand le navigateur ne signale aucun fuseau, l'heure du serveur reste.

## Les événements en personne

Un `EventTime` contient un instant, le fuseau de son lieu ou de son organisateur, et son `Attendance`. Pour un
événement tenu `InPerson`, l'heure du lieu est celle qui compte : `shown` est écrit dans le fuseau du lieu, et
`visitor` contient l'heure dans le fuseau du visiteur seulement quand son décalage diffère à cet instant. Deux fuseaux
qui partagent un décalage ce jour-là — Toronto et New York — montrent une seule heure.

Dans la page, la partie du visiteur va dans une cible `visitor`, `hidden` quand le serveur n'avait pas d'heure du
visiteur à montrer :

```html
<time …>
    <span data-phil--timezone-display--local-time-target="text">7:00 p.m.</span> in Toronto
    <span data-phil--timezone-display--local-time-target="visitor" hidden>,
        <span data-phil--timezone-display--local-time-target="visitorText"></span>
        <abbr data-phil--timezone-display--local-time-target="visitorAbbreviation"></abbr> for you</span>
</time>
```

Le contrôleur laisse l'heure du lieu telle quelle, remplit les cibles `visitorText` et `visitorAbbreviation` avec
l'heure du navigateur, et montre la partie `visitor` seulement quand le décalage du navigateur diffère de celui du
lieu. Un événement `Online` est montré dans le seul fuseau du visiteur, comme le fait `format()`.

## Proposer le fuseau du navigateur

`TimeZoneOffer::shouldOffer()` dit s'il faut montrer la proposition : seulement à un compte sans fuseau, qui n'a pas
refusé. Rendez le formulaire `hidden`, avec le contrôleur `browser-time-zone` :

```html
<form method="post" hidden data-controller="phil--timezone-display--browser-time-zone">
    Use <strong data-phil--timezone-display--browser-time-zone-target="name"></strong> as your time zone?
    <input type="hidden" name="time_zone" data-phil--timezone-display--browser-time-zone-target="field">
    <button name="answer" value="accept">Yes</button>
    <button name="answer" value="decline">No</button>
</form>
```

Le contrôleur remplit le fuseau du navigateur et montre le formulaire ; il reste caché quand le navigateur n'en
signale aucun. Rien n'est envoyé avant que le visiteur réponde. Sur « accept », `TimeZoneOffer::accept()` lit le
fuseau envoyé et rend le `DateTimeZone` à enregistrer sur le compte, ou lève `InvalidTimeZone` ; sur « decline »,
notez que le visiteur a refusé, et n'enregistrez aucun fuseau.

`ReportedTimeZone::parse()` lit un fuseau que signale un navigateur : un nom IANA écrit exactement comme l'écrit la
base tz, noms de compatibilité comme `Asia/Calcutta` compris. Un décalage, une abréviation comme `PST` ou une autre
casse sont refusés.
