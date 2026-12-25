<!-- phil-dev source-sha256=bd2b5d367567062aca575e2b382d37638fcd2428cfddce9879289ad48eb2f39e -->
# Annonces

Les exemples utilisent les services publics du bundle : `Ads`, `AdPhotos`, `AdBoard`, `AdResponses` et `AdSchema`.
Chacun prend le membre connecté sous la forme d'un `MemberId`, et refuse ce qui n'est pas à lui par `UnknownAd` ou
`UnknownResponse`, comme si cela n'existait pas. Les méthodes de la modération ne vérifient aucun droit : l'application
le fait avant de les appeler.

## Écrire une annonce

`AdContent` contient ce que l'auteur écrit, comme dans le [README](../../README.fr.md#démarrage-rapide). `Ads::draft()`
le garde pour son auteur, et `Ads::submit()` le publie, ou l'envoie à la modération quand le site lit les annonces
avant leur publication.

- Le prix est `Price::amount()`, `Price::free()`, `Price::swap()` ou `Price::unstated()`.
- Le lieu est un secteur, que tout le monde lit, avec un lieu exact, que seuls les membres acceptés lisent :
  `Location::area('Rosemont', '12 Example Street')`. `Location::online()` sert à ce qui est seulement envoyé par la
  poste.
- Les champs sont ceux de la catégorie : une liste de clés pour un choix, un nombre entier ou un booléen.

Une valeur refusée lance `InvalidAd` : son `problem` donne un message du catalogue `phil_classifieds`, sous `problem.`,
et son `field` le champ en cause, s'il y en a un. Un titre, un lieu ou un âge minimum hors de ses bornes lance
l'`InvalidListing` de `phil/listings`, pour lequel le catalogue n'a pas de message.

## Remise pendant un événement

Avec `phil/calendar-bundle`, ou le [`HandoverEvents`](extension-points.md) de l'application, une annonce peut nommer un
événement qui n'est pas terminé, et dire quand son auteur y est :

```php
use Phil\ClassifiedsBundle\Application\Contract\HandoverEvents;
use Phil\ClassifiedsBundle\Domain\Hours;

$events = $handoverEvents->upcoming(new DateTimeImmutable(), 20); // for the list of the form
$content = new AdContent(
    $title,
    'games',
    $description,
    $price,
    $location,
    ['condition' => ['used']],
    eventId: $events[0]->id,
    eventHours: [new Hours(new DateTimeImmutable('2027-05-08 13:00', $zone), new DateTimeImmutable('2027-05-08 15:00', $zone))],
);
```

Une annonce prend de 1 à 12 plages d'heures, pendant l'événement et distinctes les unes des autres. **Elles sont
publiques, comme le nom de l'événement** : le formulaire le dit à l'auteur. L'annonce garde l'événement tel qu'il était
au moment du choix ; un événement déplacé ou annulé plus tard ne la change pas.

Un événement du calendrier qui se répète est offert à sa prochaine date, d'ici un an.

## Lieux publics

Un site peut proposer des lieux publics pour la remise, sous
[`meeting_places`](configuration.md#les-lieux-de-rencontre) : deux personnes qui ne se connaissent pas se rencontrent
alors ailleurs que chez elles. L'auteur en choisit jusqu'à 5 :

```php
use Phil\ClassifiedsBundle\Domain\Place\MeetingPlaces;

$places = $meetingPlaces->all(); // for the list of the form
$content = new AdContent($title, 'games', $description, $price, $location, ['condition' => ['used']], places: [$places[0]->key]);
```

**Les lieux choisis sont publics**, contrairement au lieu exact de l'annonce : le formulaire le dit à l'auteur. Un lieu
retiré de la configuration ne se montre plus. Quand l'auteur modifie l'annonce, une clé que le site ne propose plus est
refusée avec le problème `invalid_meeting_place` : remplissez le formulaire avec `classified_places(ad)`, qui la laisse
de côté.

Que l'annonce en nomme un ou non, montrez toute la liste aux deux membres une fois une réponse acceptée, à côté du
rappel des fraudes courantes :

```twig
{{ include('@PhilClassifieds/_fraud.html.twig', with_context: false) }}
{{ include('@PhilClassifieds/_places.html.twig', {places: classified_places()}, with_context: false) }}
```

## Photos

```php
$adPhotos->add($id, $author, $file->getPathname(), 'The box, open, with all its pieces');
```

Une photo est une image JPEG, PNG, WebP ou AVIF d'au plus 25 millions de pixels, 16 383 par côté, et a toujours un
texte qui dit ce qu'elle montre. `describe()`, `order()` et `remove()` les changent ; la première est celle que
montrent les listes. Les photos suivent le même délai que le texte. Gardez `max_pixels` de `phil/media-bundle` à 25
millions ou plus : il ne montre aucune image au-dessus.

## La vie d'une annonce

| Méthode de `Ads` | Ce qu'elle fait |
|---|---|
| `edit()` | L'auteur corrige l'annonce : un brouillon en tout temps, une annonce publiée pendant `edit_hours`. `isEditable()` dit s'il faut montrer le bouton. |
| `extend()` | Ajoute `extension_days` à l'expiration d'une annonce publiée ou expirée. |
| `relaunch()` | La publie de nouveau, en haut des listes et ouverte aux modifications. Elle compte comme une prolongation. |
| `waiting()` | Combien de membres attendent une réponse : à dire avant de fermer. |
| `close()` | Termine l'annonce : vendue, donnée, échangée ou retirée. Les réponses en attente sont refusées. |
| `report()` | Un membre signale l'annonce ; assez de signalements la cachent. |

La page d'une annonce vendue, donnée ou échangée reste pendant `closed_days`, marquée ainsi ; celle d'une annonce
retirée part tout de suite.

Là où les annonces sont modérées avant leur publication, une annonce modifiée après sa publication, ou une fois expirée,
retourne au modérateur : aucun texte ne se montre sans être lu.

## Modération

`AdBoard::awaitingReview()` donne ce qui attend, l'attente la plus longue en premier. `Ads::approve()` prend la révision
que la personne a lue, `$ad->revision()` : une annonce modifiée entre-temps lance `ConcurrentChange` plutôt que d'être
approuvée sans lecture. `reject()` et `remove()` prennent un `ModerationReason` que l'auteur reçoit, et `editByTeam()`
corrige une annonce sans son délai.

## Réponses

```php
use Phil\Listings\ResponseId;

$refusal = $adResponses->refusal($ad, $member); // null when the member may respond
$adResponses->respond($id, ResponseId::of('0197f3a5-93d2-7a40-8b0e-6d2c1f7e9a02'), $member);
```

L'identifiant d'une réponse est neuf chaque fois : un identifiant déjà pris est refusé avec `identifier_taken`, et ne
change rien.

Une réponse ne contient aucun message : elle dit que le membre est intéressé. L'auteur lit celles d'une annonce par
`ofAd()`, puis appelle `accept()` ou `decline()`. Une fois la réponse acceptée, l'événement `ResponseAccepted` permet à
l'application de mettre les deux en contact ; le bundle n'ouvre aucune conversation et ne partage aucune adresse. Le
membre peut appeler `withdraw()` en tout temps, et ne lit alors plus le lieu exact.

## Recherche

```php
$query = $adBoard->read($request->query->all());
$page = $adBoard->search($query, $member, limit: 20, offset: 0);
```

`read()` prend ces noms dans la chaîne de requête, tous facultatifs :

| Nom | Valeur |
|---|---|
| `category` | La clé d'une catégorie |
| `field[<key>]` | Un champ de cette catégorie : un choix ou une liste, `4` ou `2-6` pour un nombre, `0` ou `1` pour oui ou non |
| `price` | `amount`, `free`, `swap` ou `unstated`, ou une liste |
| `min`, `max`, `currency` | Des montants décimaux, comme `12.50` ; les autres prix sont alors laissés de côté |
| `area` | Un secteur, peu importe la casse |
| `mail` | `0` pour laisser de côté ce qui est seulement envoyé par la poste |
| `event` | L'identifiant d'un événement |
| `q` | Des mots qui sont tous dans le titre ou la description |

Une valeur refusée lance `InvalidQuery`. Les annonces des membres suspendus, et des membres bloqués dans un sens ou dans
l'autre, sont laissées de côté.

Une recherche lit les 1 000 annonces les plus récentes que la base de données retient pour elle. Quand il y en a
davantage, `$page->partial` est vrai : montrez le message `search.partial`, qui demande de préciser la recherche.

## Pages

```twig
{{ include('@PhilClassifieds/_ad.html.twig', {ad: ad, location: location}) }}
```

Dans une liste, lisez la première photo de toutes ses annonces d'un coup, plutôt qu'une requête pour chaque carte :

```twig
{% set covers = classified_covers(page.ads) %}
{% for ad in page.ads %}
    <li>{{ include('@PhilClassifieds/_card.html.twig', {ad: ad, url: path('ad', {id: ad.id}), cover: covers[ad.id] ?? null}) }}</li>
{% endfor %}
```

`location` est `$adBoard->location($ad, $member)`, qui contient le lieu exact seulement pour l'auteur et les membres
acceptés. Les autres gabarits, et les variables qu'ils prennent, sont dans les
[points d'extension](extension-points.md#gabarits).

Montrez `_notice.html.twig` sur le formulaire d'une annonce dont la catégorie a un avertissement, et au-dessus de la
liste de cette catégorie : `_ad.html.twig` le contient déjà. Le bundle ne compare aucune annonce avec la liste des
rappels : ce sont les membres qui le font.

Les données structurées d'une page, `null` quand la page n'est pas publique :

```php
use Phil\Url\Url;

$node = $adSchema->node($ad, Url::fromString('https://example.org/ads/0197f3a0'));
```

Imprimez-les avec `phil/structured-data`. Elles ne nomment ni l'auteur ni le lieu exact.
