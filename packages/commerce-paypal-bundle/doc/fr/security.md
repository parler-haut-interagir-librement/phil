<!-- phil-dev source-sha256=e7b7047a55ea614b69b94b6d75192e55476ea0dcb7e825a1a1f737e095751734 -->
# Sécurité

## Identifiants

L'identifiant client et le secret viennent des secrets de Symfony, et seul `PayPalApi` les tient, avec le jeton
d'accès qu'ils donnent. Aucune exception, aucun journal ni aucune réponse ne les nomme ; les paramètres du
constructeur sont `#[SensitiveParameter]`. L'app REST du service de production n'est pas celle du bac à sable :
`environment` dit vers quel hôte vont les requêtes.

## La vérification

Un webhook n'est admis que quand PayPal dit l'avoir envoyé au webhook de `webhook_id`. Les en-têtes sont vérifiés avant
de demander à PayPal — l'adresse du certificat doit être sur `api.paypal.com`, `api-m.paypal.com` ou leurs hôtes de bac
à sable —, si bien qu'une requête forgée coûte un appel tout au plus. L'événement est envoyé à PayPal octet pour octet,
à l'intérieur de la requête, pour que ce que PayPal vérifie soit ce que la passerelle lit.

Le bundle ne lit jamais de requête : la route de phil/commerce-bundle lui donne un corps déjà borné.

## Rejeux

L'identifiant de l'événement est celui de la notification : phil/commerce-bundle applique une notification une fois
par paiement, si bien qu'un rejeu ne change rien. La vérification de PayPal n'a pas de fenêtre de temps à elle, et
l'adaptateur n'en ajoute pas, puisque PayPal renvoie un événement pendant des jours.

## Montants et requêtes

Une commande est créée pour le montant du paiement, que phil/commerce-bundle a calculé d'après la commande, jamais
pour un montant de la requête. Une capture et un remboursement sont dans la devise de leur paiement. Chaque requête qui
déplace de l'argent porte un `PayPal-Request-Id`, pour qu'un nouvel essai ne s'applique qu'une fois. Seul un
identifiant PayPal — lettres, chiffres et `-` — est mis dans un chemin.

## Journaux

Les appels auxquels PayPal n'a pas pu répondre ou qu'il a refusés sont journalisés sur le canal `payment`, par méthode,
chemin, statut, nom d'erreur et problème de PayPal et son identifiant de débogage : jamais le corps d'une requête, qui
nomme des montants et des pages, ni les identifiants.

## Le réseau

Chaque requête passe par phil/safe-http : HTTPS vers l'hôte de PayPal seulement, aucune redirection, réponses lues
jusqu'à 1 Mio en moins d'une minute.
