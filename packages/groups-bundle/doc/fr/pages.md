<!-- phil-dev source-sha256=d5d0242394a94edc1f8a5af25d01593656ff50bdd23075e2f6a6985f75c83d17 -->
# Pages

Avec TwigBundle et SecurityBundle, le bundle sert les pages des groupes : l'annuaire, la page d'un groupe, le
formulaire qui crée ou modifie un groupe, et les formulaires pour se joindre, partir et approuver une demande.
L'application importe les routes où elle les veut :

```yaml
# config/routes/phil_groups.yaml
phil_groups:
    resource: '@PhilGroupsBundle/config/routes.php'
    prefix: /groups
```

`phil_groups.pages.enabled: false` désactive les pages ; l'application rend alors les [gabarits](templates.md) depuis
ses propres contrôleurs.

## Routes

| Route | Chemin | Méthode | Ce qu'elle fait |
|---|---|---|---|
| `phil_groups_directory` | `/` | GET | Les groupes publics et privés, par nom, 50 par page (`?page=`). |
| `phil_groups_create` | `/new` | GET, POST | Le formulaire qui crée un groupe. |
| `phil_groups_group` | `/{slug}` | GET | La page d'un groupe, telle que la voit le lecteur. |
| `phil_groups_edit` | `/{slug}/edit` | GET, POST | Le formulaire qui modifie un groupe, pour ses organisateurs. |
| `phil_groups_join` | `/{slug}/join` | POST | Se joint, demande à se joindre ou accepte une invitation. |
| `phil_groups_leave` | `/{slug}/leave` | POST | Part, retire une demande ou décline une invitation. |
| `phil_groups_approve` | `/{slug}/approve` | POST | Approuve la demande du membre que le formulaire nomme. |

`/new` répond avant la page d'un groupe : `new` est donc refusé comme slug d'un groupe.

## Qui voit et fait quoi

Tout le monde lit l'annuaire et la page d'un groupe, comme `GroupPages` le permet : une personne extérieure à un groupe
privé en voit la fiche, et un groupe secret est introuvable (`404`) pour qui n'est ni membre ni invité. Un lecteur
déconnecté est invité à se connecter pour se joindre.

Chaque formulaire demande un membre connecté et son jeton CSRF. Sans membre, `AccessDeniedException` envoie le lecteur
à la connexion du pare-feu. Le membre est l'identifiant de l'utilisateur connecté (`getUserIdentifier()`), qui doit
être l'identifiant stable que gardent les groupes, jamais une adresse courriel : une adresse courriel arrête la page
par une `LogicException`.

## Réponses

| Cas | Réponse |
|---|---|
| Un formulaire enregistré, une adhésion changée | `303` vers la page du groupe. |
| Un formulaire refusé : un champ enfreint sa règle, le slug est pris ou réservé, le formulaire a expiré | `422` : le formulaire de nouveau, avec la saisie et, sous chaque champ refusé, la règle qu'il enfreint. |
| Une permission refusée : créer sans le niveau, modifier un groupe sans en être l'organisateur, approuver sans gérer les membres | `403` : une page à part qui dit qui peut agir et quoi faire ; pour la création, la raison donnée par la politique de création. |
| Un changement que l'adhésion ne permet pas : se joindre deux fois, se joindre à un groupe sur invitation seulement, le dernier organisateur qui part, approuver une demande absente | `409` : la page du groupe avec la raison. |
| Un jeton CSRF qui ne correspond pas pour se joindre, partir ou approuver | `403` (`AccessDeniedHttpException`). |

Chaque réponse porte `Cache-Control: no-store` : la page contient le rôle et les jetons du lecteur. Les messages sont
ceux du domaine `phil_groups`, en anglais et en français.

## Le formulaire

| Champ | Règle |
|---|---|
| `name` | De 1 à 120 caractères sur une ligne. |
| `slug` | De 1 à 64 lettres minuscules, chiffres ou traits d'union, sans trait d'union au début ni à la fin ; pas `new` ; aucun slug d'un autre groupe. |
| `description` | Au plus 10 000 octets, sans caractère de contrôle sauf les sauts de ligne et les tabulations. |
| `visibility` | `public`, `unlisted`, `private` ou `secret`. |
| `join_policy` | `open`, `request` ou `invitation`. |

Un texte au-delà de sa limite est refusé entier, jamais raccourci en un texte qui passe ; la page en remontre au plus
10 001 octets.

## Mise en page

Les pages étendent `phil_groups.pages.layout`, `@PhilGroups/layout.html.twig` par défaut : une mise en page de
l'application définit les blocs `title` et `content`. Les gabarits `page.html.twig`, `form.html.twig` et
`refused.html.twig` se remplacent comme les autres, dans `templates/bundles/PhilGroupsBundle/`.
