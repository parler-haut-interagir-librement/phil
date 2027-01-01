<!-- phil-dev source-sha256=7bf2af1ccb6a7bcdcff3e241dab2361b035433ef8846e2137a8f78a84b8187b5 -->
<!-- phil-dev source-sha256=0 -->
# Réponses, signalements et demandes

Ce que se disent les personnes autour d'une fiche : un administrateur à propos d'un brouillon, son auteur à propos du
temps qui passe, un lecteur à propos de ce qui n'est plus à jour, et la personne présentée à propos de qui devrait
l'écrire.

## Refuser un brouillon

À côté du bouton qui publie, l'historique d'une fiche a un formulaire qui refuse le brouillon avec un motif, de 1 à
2000 caractères. Son auteur et ses rédacteurs lisent le motif sur le formulaire et dans l'historique de la fiche, avec la
date et sans le nom de l'administrateur, jusqu'à ce que le brouillon change ou soit publié. Ce qui est en ligne le reste.

```php
$directory->refuse($reference, 'fr', 'The summary names another shop.', new Actor('admin', admin: true));
$directory->refusal($reference, 'fr')?->reason;
```

Le motif est gardé sur le brouillon auquel il répond, et nulle part ailleurs : modifier le brouillon l'efface.

## Dire qu'une fiche est à jour

Le formulaire d'une fiche en ligne a un bouton, « Tout est à jour », pour son auteur, ses rédacteurs et les
administrateurs. La page dit alors depuis quand : « Confirmée le 2026-12-31. » C'est la seule chose que le public lit sur
l'âge d'une fiche.

## Les signalements

Avec `reports: true`, la page d'une fiche offre le formulaire de signalement de `phil/moderation-bundle` à toute personne
connectée. Le signalement attend dans la file de ce bundle, et le public n'en sait rien : un signalement seul ne nuit
jamais à une fiche.

```yaml
# config/packages/phil_moderation.yaml
phil_moderation:
    reasons: [outdated, spam, illegal, other]
```

Un motif propre à l'application tient son libellé de la clé `reason.outdated` du domaine `phil_moderation`. Les routes du
formulaire de signalement sont celles de ce bundle, qui dit aussi qui est le membre : un utilisateur qui implémente son
`ModerationMember`, dont l'identifiant y est celui que le répertoire connaît, `getUserIdentifier()`.

Dans la file, une fiche a le type `directory.listing`. En cacher une la retire de sa page, de la liste de son genre, des
fiches liées, du plan du site et de la recherche ; son auteur, ses rédacteurs et les administrateurs ouvrent encore son
formulaire, qui dit qu'elle est cachée. Qui la trouve, selon le choix de son auteur, n'est pas touché, pour le moment où
elle sera rétablie. Le répertoire ne supprime aucune fiche : en retirer une la cache. Un auteur dont l'identifiant est une
adresse de courriel n'est pas nommé dans la file, qui les refuse.

## Les demandes

Avec `claims: true`, la page d'une fiche a un lien, « C'est ma fiche », pour toute personne connectée qui ne l'écrit pas
déjà. Elle dit ce qui montre que la fiche est la sienne ; un administrateur répond sur la page des demandes du genre,
`podcasts/claims`, qui montre les 50 plus anciennes en attente :

- **acceptée, comme rédactrice** : la personne modifie dès lors la fiche ;
- **acceptée, comme propriétaire** : la personne en devient l'auteur, et l'auteur précédent reste rédacteur ;
- **refusée**, avec un motif que la personne lit sur la page de sa demande. Elle peut demander de nouveau.

Rien ne se décide sans un administrateur. Une personne a au plus une demande par fiche, qu'elle peut retirer pendant
qu'elle attend, et `waiting_claims` demandes en attente à la fois. Une fiche qui n'est pas en ligne, ou que la
modération a cachée, est introuvable.

Le bundle n'envoie aucun message. Trois événements disent ce qui s'est passé une fois que c'est écrit, avec des
identifiants seulement :

| Événement | Quand |
|---|---|
| `Application\Event\DraftRefused` | Un administrateur a refusé un brouillon |
| `Application\Event\ListingClaimed` | Une personne a demandé une fiche |
| `Application\Event\ClaimDecided` | Un administrateur a accepté ou refusé une demande |

### Ce qu'une demande garde

La table `phil_directory_claim` garde qui a demandé, pour quelle fiche, la preuve, les dates et la réponse. La preuve est
effacée dès qu'il y a une réponse, et toute la demande quand elle est retirée. Une demande qui a eu sa réponse reste
jusqu'à l'effacement du compte. L'exportation et l'effacement de `phil/privacy-bundle`, et `Directory::eraseUser()`, les
couvrent.
