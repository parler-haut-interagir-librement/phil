<!-- phil-dev source-sha256=59b8597f4454316a4cb882ccb0e8b9dc00dad163461e26e7b77834ca9ef90ae2 -->
# Pages

Les pages sont des formulaires HTML simples qui marchent sans JavaScript, rendus par Twig dans la mise en page que
choisit l'application. Chaque formulaire porte un jeton CSRF d'identifiant `phil_ownership_transfer` ; un formulaire dont
le jeton n'est pas celui du bundle est refusé par un 403 et ne change rien.

## Routes

Sous le préfixe que leur donne l'application, `/transfers` dans la recette Flex :

| Route | Chemin | Méthode | Qui |
|---|---|---|---|
| `phil_ownership_transfer_index` | `/` | `GET` | Tout membre connecté : les offres qui attendent sa réponse, et celles qu'il a faites |
| `phil_ownership_transfer_show` | `/offer/{transfer}` | `GET` | L'auteur, le destinataire, ou l'administrateur qui l'a réglée |
| `phil_ownership_transfer_accept` | `/offer/{transfer}/accept` | `POST` | Le destinataire |
| `phil_ownership_transfer_decline` | `/offer/{transfer}/decline` | `POST` | Le destinataire |
| `phil_ownership_transfer_cancel` | `/offer/{transfer}/cancel` | `POST` | L'auteur seul |
| `phil_ownership_transfer_resource` | `/resource/{type}/{id}` | `GET` | Le propriétaire, en mode sudo : l'offre en attente, le formulaire d'offre, l'historique |
| `phil_ownership_transfer_offer` | `/resource/{type}/{id}` | `POST` | Le propriétaire, en mode sudo |
| `phil_ownership_transfer_force_form` | `/resource/{type}/{id}/force` | `GET` | Un administrateur que nomme la règle, en mode sudo |
| `phil_ownership_transfer_force` | `/resource/{type}/{id}/force` | `POST` | Un administrateur que nomme la règle, en mode sudo |

Une ressource est désignée par son type et son identifiant, tels que les prend phil/ownership-transfer ; un identifiant
qui contient une barre oblique n'a pas de page. Une offre que le membre n'a ni faite ni reçue répond 404, comme une offre
qui n'existe pas, pour que les pages ne disent jamais qui offre quoi à qui ; une ressource que le membre ne possède pas
est refusée comme Symfony Security refuse.

## Le mode sudo

La page d'une ressource, l'offre, le formulaire pour imposer et le transfert imposé demandent à Symfony Security
`IS_AUTHENTICATED_RECENTLY`, ou `IS_AUTHENTICATED_VERY_RECENTLY` quand `reauthentication` le dit. Un membre dont la
connexion est plus ancienne que ce que permet le pare-feu est refusé avec les votes de la décision sur l'exception :
l'écouteur d'exceptions de Symfony les lit et lance une réauthentification par le point d'entrée du pare-feu, puis
ramène le membre à la page, sa requête étant un `GET`. Un formulaire envoyé depuis une session trop ancienne envoie le
membre se prouver de nouveau, puis le ramène à la page de la ressource, d'où il l'envoie une autre fois.

Ce qui est récent dépend du réglage du pare-feu ; ce qui le prouve dépend de l'authentificateur. Accepter, refuser et
annuler demandent seulement un membre connecté : une offre n'est jamais imposée, et chaque réponse peut être redonnée.

## Refus

Un formulaire que la bibliothèque refuse revient avec le formulaire, un message annoncé aux lecteurs d'écran, et son
statut :

| Refus | Statut | Clé du message |
|---|---|---|
| Le jeton n'est pas celui du bundle | 403 | `refused.untrusted` |
| L'annuaire ne connaît aucun membre sous le nom tapé | 422 | `refused.unknown_recipient` |
| Le destinataire possède déjà la ressource | 422 | `refused.to_self` |
| Un membre, un rôle ou une raison mal formés, ou un rôle que la règle refuse | 422 | `refused.invalid` |
| La règle refuse le destinataire | 422 | `refused.recipient` |
| À l'acceptation, le rôle promis au propriétaire n'est plus permis | 422 | `refused.role` |
| La ressource est déjà offerte à quelqu'un | 409 | `refused.pending` |
| Le destinataire a cinquante offres en attente | 409 | `refused.offer_limit` |
| L'offre n'attend plus : répondue, annulée ou expirée | 409 | `refused.not_pending` |

Une deuxième offre sur une ressource déjà offerte est refusée plutôt que de remplacer la première : son propriétaire
annule cette offre avant d'en faire une autre. L'offre d'un ancien propriétaire ne compte pas : la page la laisse de
côté, et l'offre du nouveau l'annule.

## Mise en page et traductions

Les pages étendent `@PhilOwnershipTransfer/layout.html.twig`, une page HTML entière, sauf si `layout` nomme le gabarit
de l'application, qui définit les blocs `title` et `content`. Le balisage prend les classes de la trousse UX de PHIL
(`isStack`, `isBadge`) et son `data-slot="alert"`, et ne charge aucun script.

Les messages sont dans le domaine `phil_ownership_transfer`, en anglais et en français. Un rôle que l'application ajoute
à `kept_roles` s'affiche par la clé `role.<name>` de ce domaine, que l'application traduit.
