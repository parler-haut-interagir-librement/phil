<!-- phil-dev source-sha256=672663431903d8661cf6422d5d7360b87b0bf0781ef27824d2a6c164a0e86d3c -->
# Écrire et supprimer

## Écrire une fiche

`CardDavClient::save()` écrit la vCard d'une fiche à son chemin :

```php
$outcome = $client->save($book, $href, $vcard, $etag);
```

Avec l'étiquette d'entité que l'application a rangée, la fiche n'est écrite que si le serveur garde encore cette
version (`If-Match`). Sans étiquette, la fiche n'est écrite que si le chemin est nouveau (`If-None-Match: *`) ;
`AddressBook::cardHref()` nomme une nouvelle fiche d'après son `UID`.

Le résultat est un `Saved` ou un `Conflict` :

| Résultat | Signifie | L'application |
|---|---|---|
| `Saved` | Le serveur garde la fiche. `etag` est sa nouvelle étiquette d'entité, ou null quand le serveur a répondu sans étiquette, ou avec une étiquette faible. | Range la nouvelle étiquette ; si elle est null, le prochain tirage la donne. |
| `Conflict` | La fiche a changé sur le serveur depuis la version que l'application connaissait ; rien n'a été écrit. | Montre `ours`, la vCard qu'elle a envoyée, à côté de `theirs`, la version du serveur, ou null quand le serveur n'a plus la fiche. |

Le client ne tranche jamais un conflit : les deux versions sont gardées, et la personne, ou une règle de
l'application, choisit. Réécrire la version choisie avec `theirs->etag` réussit alors, sauf si la fiche a changé une
fois de plus. Quand le serveur échoue à donner sa version, `save()` lance `CardDavError` : rien n'a été écrit, et
`theirs` n'est null que si le serveur n'a plus la fiche.

Certains serveurs donnent des étiquettes faibles, `W/"…"`, auxquelles aucune écriture ne peut être conditionnée. Leurs
fiches se lisent, mais ne s'écrivent pas : montrez-les en lecture seule quand `RemoteCard::hasStrongEtag()` est faux.
`save()` et `delete()` lancent `WeakEntityTag` pour une telle étiquette, avant toute requête.

## Réécrire ce qui a été lu

Pour écrire une fiche lue sur le serveur, l'application écrit `VCardReading::toVCard()`, qui y remet les lignes que
la fiche ne reprend pas : voir [vCards](vcard.md#réécrire-une-fiche).

## Supprimer une fiche

`CardDavClient::delete()` ne supprime une fiche que si le serveur garde encore la version de cette étiquette
d'entité, et dit ce qu'il en est advenu :

| `DeleteOutcome` | Signifie |
|---|---|
| `Deleted` | Le serveur a supprimé la fiche. |
| `AlreadyGone` | Le serveur n'avait plus la fiche : l'application l'oublie tout de même. |
| `Conflict` | La fiche a changé sur le serveur depuis ; rien n'a été supprimé, et le prochain tirage donne la nouvelle version. |
