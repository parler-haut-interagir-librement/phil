<!-- phil-dev source-sha256=f12b747bb525754980d8c018f4b60622c1a714dbb6d328dcb7301c668ec088ae -->
# Déblocages

## Faire avancer le compteur

`Goal::advance($value, $unlocks, $at)` débloque, à `$at`, chaque jalon automatique que le compteur atteint et qui est
encore verrouillé, du seuil le plus bas vers le haut. Il retourne un `Advance` :

- `unlocks` : les déblocages à conserver ;
- `events` : un `MilestoneUnlocked` par jalon débloqué, dans l'ordre du but ;
- `changed()` : s'il a débloqué quelque chose, et donc si les déblocages sont à conserver.

L'application l'appelle après chaque changement du compteur, ou selon un horaire pour un compteur de jours. Le rappeler
avec la même valeur ne débloque rien de plus.

## Jamais deux fois, jamais défaits par le compteur

Un jalon déjà débloqué garde son premier instant et ne donne pas de second événement. Un compteur qui baisse, après un
remboursement ou une inscription annulée, ne reverrouille rien : un déblocage est une promesse faite au public. Pour
retirer un déblocage fait par erreur, l'application appelle `Unlocks::without($id)` et conserve le résultat.

## Le déblocage d'un administrateur

`Goal::unlock($milestoneId, $unlocks, $at)` débloque un jalon sur décision d'un administrateur, que le compteur l'ait
atteint ou non et quelle que soit sa façon de se débloquer. Son événement a `byAdministration` à vrai. Un jalon déjà
débloqué ne donne aucun événement ; un jalon que le but ne porte pas est refusé avec `InvalidUnlock`.

L'application vérifie que la personne peut débloquer des jalons avant de l'appeler.

## Les événements

`MilestoneUnlocked` porte l'identifiant du but, l'identifiant du jalon, l'instant et si un administrateur l'a débloqué :
des identifiants seulement. La bibliothèque n'envoie rien ; l'application passe les événements à son répartiteur
d'événements ou à son bus de messages, et ses écouteurs lisent le jalon et sa récompense dans son propre stockage. Un
autre paquet peut écouter l'événement sans dépendre de rien d'autre que de cette classe.

## La fermeture

`Unlocks::closed($at)` ferme le but : `advance()` ne débloque alors plus rien, `unlock()` et `Unlocks::with()` refusent
avec `InvalidUnlock`, et les récompenses jusqu'à la fermeture prennent fin. Un but fermé deux fois garde son premier
instant. Retirer un déblocage reste possible.

## La conservation

`toString()` donne un court texte JSON, pour une colonne de texte à côté du but :

```json
{"unlocked":{"new-chapter":1800000000,"day-3":1800172800},"closed":null}
```

Chaque jalon débloqué avec l'heure Unix de son déblocage, dans l'ordre où ils se sont débloqués, puis l'heure Unix de la
fermeture du but ou null. Les instants sont gardés à la seconde, et relus en UTC.

`Unlocks::fromString()` le relit dans une limite de 32 Kio et refuse, avec `InvalidUnlock`, un texte qui n'a pas cette
forme : pas du JSON, des clés manquantes, dans le désordre ou en trop, un identifiant qui n'est pas un identifiant de
jalon, un instant qui n'est pas une heure Unix entière de 1970 à 9999, ou plus de 200 déblocages. Un texte endommagé
n'est jamais lu comme moins de déblocages, ce qui annoncerait de nouveau des jalons.
