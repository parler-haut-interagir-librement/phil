<!-- phil-dev source-sha256=8b12b22c46708ea19e632fc12fe1c0beebfcf2ba3467216c44b3d65341791cc8 -->
# Progression

Une `Progress` est la progression d'un lecteur dans un document :

| Propriété ou méthode | Donne |
|---|---|
| `position` | La dernière position enregistrée, ou nul avant la première |
| `furthestPercent` | Le pourcentage le plus loin atteint, de 0 à 100 ; il ne baisse jamais |
| `updatedAt` | L'instant de la dernière position, ou nul |
| `completedAt` | L'instant où la lecture a été achevée, ou nul |
| `isStarted()` | Si une position a été enregistrée |
| `isCompleted()` | Si la lecture est achevée |

Elle ne garde aucun historique de lecture, minute par minute ou bloc par bloc : une page qui doit mesurer le temps passé
par section mesure une audience, avec son propre consentement.

## Enregistrer une position

```php
$update = $progress->record($document, $readerId, $position, $clock->now(), completionPercent: 95);
```

`record()` ne change rien sur place et renvoie une `ProgressUpdate` : la `progress` à stocker et les `events` à
répartir.

- La position devient la dernière position, et le pourcentage le plus loin devient le plus élevé du pourcentage stocké
  et de celui de la position.
- La première position donne un événement `ReadingStarted`.
- La première fois que le pourcentage le plus loin atteint le pourcentage d'achèvement, la lecture est achevée et donne
  un événement `ReadingCompleted`. Le pourcentage d'achèvement va de 1 à 100 et vaut 100 par défaut ; un pourcentage
  plus bas convient à une page dont un lecteur atteint rarement les derniers blocs, comme des références ou des
  remerciements.
- Une position qui commence et achève la lecture d'un coup donne les deux événements, le début d'abord.

Les événements portent l'identifiant du document, l'identifiant du lecteur et l'instant, rien de plus : un écouteur lit
le reste dans le stockage de l'application. Une étape de cours, une quête de lecture, un badge ou un certificat les
écoute.

`record()` lance `InvalidProgress` pour un identifiant de lecteur ou un pourcentage d'achèvement hors de ses bornes, et
`InvalidPosition` pour un bloc que le document ne contient pas.

## Deux appareils

Un lecteur peut lire sur un téléphone et sur un ordinateur, et un appareil peut envoyer sa position en retard, une fois
reconnecté. Une position enregistrée à un instant plus ancien que le dernier, en secondes entières, compte quand même
pour le pourcentage le plus loin et pour l'achèvement, mais ne remplace ni la dernière position ni son instant. Une
position de la même seconde les remplace.

## Reprendre

`Progress::resume($document)` retrouve la dernière position dans le document tel qu'il est maintenant, comme le fait
`Document::locate()`, et donne une localisation perdue avant la première position. Un lien « Reprendre là où vous étiez
rendu » n'est montré que lorsque la localisation n'est pas perdue, et seulement à un lecteur connecté : la progression
appartient au lecteur, jamais à un appareil partagé.

## Stocker

`toString()` donne le texte à stocker, d'au plus 1 024 octets (`Progress::MAX_STORED_LENGTH`) :

```json
{"block":"steps","offset":12,"quote":"then add two percent of salt.","percent":64,"updated":1800000000,"completed":null}
```

Les instants sont des temps Unix en secondes entières. `Progress::fromString()` le relit et lance `InvalidProgress`
quand le texte est trop long, n'est pas cet objet avec ses clés dans cet ordre, ou contient une valeur hors de ses
bornes ou des valeurs qui ne tiennent pas ensemble ; quand le texte n'était pas du JSON, la `JsonException` est
l'exception précédente. Un texte abîmé n'est jamais lu comme une lecture non commencée, ce qui donnerait de nouveau
l'événement de début.

Un lecteur qui demande d'oublier sa progression, ou dont le compte est effacé, voit son texte stocké supprimé avec ses
autres données : le texte ne nomme aucune personne, mais il se trouve à côté de l'identifiant du lecteur.
