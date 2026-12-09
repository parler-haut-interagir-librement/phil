<!-- phil-dev source-sha256=34a1af395e5bb6bdc5174c80acfdb7543895381c366958879bbeebe5aabfcb3c -->
# Notes

## Ce qu'une note contient

| Champ | Ce que c'est |
|---|---|
| `id` | Un ULID que donne la librairie, dont le temps est le moment où la note a été écrite. |
| `record` | La `RecordRef` de la fiche où est la note : un type comme `member`, `order` ou `ticket`, et un identifiant. |
| `scope` | `Scope::Staff` ou `Scope::Personal`. |
| `author` | Le membre qui l'a écrite ; null une fois ce membre oublié. |
| `body` | Du texte brut de 1 à 5 000 caractères, sauts de ligne gardés. |
| `createdAt`, `updatedAt` | Quand elle a été écrite et modifiée pour la dernière fois ; `isEdited()` les distingue. |
| `pinnedAt` | Quand elle a été épinglée en tête de sa fiche, ou null ; `isPinned()`. |

La fiche est pointée, jamais copiée : l'application donne la même `RecordRef` pour la même fiche à chaque fois. Son
type compte 1 à 32 lettres minuscules, chiffres, `_` ou `-`, et commence par une lettre ; son identifiant, 1 à 191
octets d'UTF-8 imprimable. Un membre est un identifiant stable de l'application, de 1 à 191 octets, jamais une adresse
courriel.

## Le corps

Le corps est du texte brut. Il est rogné et ses fins de ligne deviennent `\n` ; un caractère de contrôle autre qu'un
saut de ligne — une tabulation, une sonnerie, un forçage bidirectionnel, un caractère de largeur nulle — est refusé,
pour qu'une note ne puisse ni cacher du texte ni inverser ce qu'un collègue lit. Ce n'est jamais du Markdown ni du
HTML : un gabarit le montre échappé, ses sauts de ligne en sauts (`{{ note.body|nl2br }}` après l'échappement de Twig).

Un site qui garde des catégories de notes sensibles, comme la santé ou une plainte, chiffre le corps dans son magasin
avec le KeyManagement de Symfony ; la librairie ne voit jamais la clé.

## Qui lit et modifie une note

| Action | Note du personnel | Note personnelle |
|---|---|---|
| Lire | qui la politique laisse lire les notes de la fiche | son auteur |
| Écrire | qui la politique laisse y écrire | tout membre |
| Modifier le corps | son auteur, tant que la politique le laisse écrire | son auteur |
| Épingler, désépingler | qui la politique laisse y écrire | son auteur |
| Supprimer | son auteur tant qu'il peut écrire, ou qui la politique laisse gérer | son auteur |

Une note que le membre ne peut pas lire lève `Exception\NoteNotFound`, comme une note qui n'existe pas. Une action que
le membre ne peut pas faire sur une note qu'il lit lève `Exception\NoteAccessDenied`, qui ne donne aucune raison. La
politique est consultée à chaque appel : un membre qui quitte le personnel cesse aussitôt de lire les notes du
personnel, et ne peut plus modifier celles qu'il a écrites.

## Ordre et pages

`notesOn()` donne les notes d'une fiche que le membre lit, celles du personnel et ses notes personnelles ensemble. La
première page commence par les notes épinglées, la dernière épinglée d'abord, puis donne les autres des plus récentes
aux plus anciennes. Une page tient de 1 à 100 notes, 50 par défaut ; la suivante commence après la dernière note non
épinglée de la page d'avant :

```php
$page = $notes->notesOn($member, $record, 20);
$next = $notes->notesOn($member, $record, 20, end($page)->id);
```

Les notes épinglées viennent sur la première page seulement, quelle que soit sa taille.

## Bornes

| Borne | Valeur | Au-delà |
|---|---|---|
| Corps | 1 à 5 000 caractères | `Exception\InvalidNote` |
| Notes du personnel sur une fiche | 500 (`AdminNotes::MAX_NOTES`) | `Exception\NoteLimitReached` |
| Notes personnelles d'un membre sur une fiche | 500 | `Exception\NoteLimitReached` |
| Notes épinglées sur une fiche, par portée et par membre | 3 (`AdminNotes::MAX_PINNED`) | `Exception\NoteLimitReached` |
| Notes dans une page | 1 à 100 (`AdminNotes::MAX_PAGE`) | `Exception\InvalidNote` |

## Depuis un formulaire ou une API

`NoteDraft::fromArray()` lit strictement ce que donne un formulaire, une requête d'API ou un import :

```json
{"body": "Called on the 3rd, refund promised.", "scope": "staff"}
```

`body` est une chaîne ; `scope` vaut `staff`, par défaut, ou `personal` ; toute autre clé est refusée par
`Exception\InvalidNote`. `toArray()` redonne le même tableau.
