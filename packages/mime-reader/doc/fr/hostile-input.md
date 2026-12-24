<!-- phil-dev source-sha256=af1cfd9423f5fe74b8bcc712415a66544ba311f13baa276f9b7fac3586830488 -->
# Entrée hostile

Une boîte de courriel ouverte au monde reçoit des messages écrits pour casser leur lecteur. Le lecteur respecte trois
règles : il ne lance jamais d'exception sur un message, il ne fait jamais plus de travail que ses limites ne le
permettent, et il n'agit jamais sur ce qu'un message contient.

## Les limites

| `Limits` | Valeur par défaut | Ce qu'elle borne |
|---|---|---|
| `maxBytes` | 25 MiB | Les octets du message lus ; le reste n'est pas lu |
| `maxDepth` | 12 | L'imbrication des multiparties et des messages contenus, le message lui-même compris |
| `maxParts` | 256 | Les parties lues en tout, le message lui-même compris |
| `maxHeaders` | 500 | Les champs d'en-tête lus dans chaque partie |
| `maxParameters` | 32 | Les paramètres lus dans un champ d'en-tête |
| `maxHeaderBytes` | 1 MiB | Les octets de lignes d'en-tête lus dans chaque partie |

Chacune vaut au moins 1 ; sinon `InvalidLimits` le dit. Une partie coupée par une limite est marquée `incomplete` : le
message coupé à `maxBytes`, une multipartie dont les parties ont dépassé `maxParts`, un conteneur à `maxDepth` dont les
parties restent non lues et sont gardées comme son corps, une partie dont les lignes d'en-tête ont dépassé
`maxHeaderBytes`, `maxHeaders` ou `maxParameters`. Les parties lues avant la limite sont conservées. Un champ d'en-tête que `maxHeaderBytes` coupe est
écarté en entier, puisqu'une moitié de frontière découperait les parties ailleurs ; le corps commence toujours après la
ligne vide.

## Les pièces jointes cachées

Un expéditeur peut écrire un message que deux logiciels lisent différemment, de sorte que le destinataire voie un fichier
que l'analyse n'a jamais vu. Le lecteur trouve ce que les normes permettent de trouver : les commentaires à côté d'un
type, d'une frontière, d'une disposition ou d'un encodage de transfert sont sautés, comme l'espace avant les deux-points
d'un champ. Ce qui peut encore se lire de plusieurs façons marque la partie `incomplete` :

- `Content-Type`, `Content-Disposition` ou `Content-Transfer-Encoding` donné deux fois avec des valeurs différentes, ou
  un paramètre donné deux fois ; `filename` à côté de `filename*` est une politesse courante et ne compte pas ;
- une section de paramètre manquante, un commentaire jamais fermé, une frontière encodée en pourcentage ou hors ASCII ;
- un retour chariot seul dans les lignes d'en-tête, que certains logiciels prennent pour une fin de ligne ;
- un type `multipart/` ou `message/` illisible, une multipartie sans frontière utilisable, ou dont le texte ne contient
  aucune partie ;
- une partie ouverte après la ligne de fin de sa multipartie ;
- un encodage de transfert autre que `7bit`, `8bit`, `binary`, `base64` et `quoted-printable` ;
- un `message/partial`, dont le fichier arrive en morceaux dans plusieurs messages.

Avant de vous fier à `attachments()`, cherchez `incomplete` sur chaque partie, celles des messages contenus comprises, et
retenez ou refusez le message qui le porte :

```php
$doubtful = array_any(iterator_to_array($message->walk(true), false), static fn (Part $part): bool => $part->incomplete);
```

## Un travail borné

Chaque recherche d'une frontière ou d'une ligne vide reste dans sa partie, par fenêtres qui passent de 4 KiB à 1 MiB,
de sorte qu'une frontière jamais fermée n'envoie pas chaque partie chercher jusqu'à la fin du message. Une frontière
répétée dans une ligne ne fait pas relire cette ligne. Les champs d'en-tête et les groupes de `fieldGroups()` sont lus un
à la fois, jusqu'au nombre demandé. Les parties d'un
message partagent ses octets au lieu de les copier, et les corps ne sont décodés que sur demande, par morceaux de
64 KiB. Des milliers de parties, une imbrication bien plus profonde que la limite et un mégaoctet de texte coûtent
chacun des millisecondes, comme le mesurent les bancs d'essai.

## Ce qui est refusé

- Un type de média qui n'est pas un type et un sous-type de caractères de jeton prend la valeur par défaut de sa place.
- Une frontière de plus de 200 caractères ou contenant un caractère de contrôle laisse la multipartie non découpée.
- Une ligne d'en-tête sans deux-points, ou dont le nom n'est pas imprimable, est ignorée.
- Un numéro de section de paramètre de plus de trois chiffres est ignoré.
- Un jeu de caractères inconnu à la fois de mbstring et d'iconv, un nom contenant un `/` qu'iconv lirait comme ses
  options, ou un nom qui désigne un encodage de transfert ou des entités plutôt qu'un jeu de caractères, est lu
  comme de l'UTF-8 dont les séquences invalides sont remplacées.

## Ce qui n'est jamais fait

- Rien dans un message n'est exécuté, inclus, désérialisé ni récupéré : aucun HTML n'est rendu, aucune URL n'est
  suivie, aucun `Content-Location` n'est résolu.
- Un nom de fichier n'est jamais un chemin : les répertoires, les caractères de contrôle et les points initiaux sont
  retirés.
- Tout texte que donne le lecteur — champs décodés, noms d'affichage, paramètres, `text()` — est de l'UTF-8 valide.
- Les adresses ne sont pas validées, donc pas considérées sûres : une `Mailbox` est ce que l'expéditeur a écrit.
