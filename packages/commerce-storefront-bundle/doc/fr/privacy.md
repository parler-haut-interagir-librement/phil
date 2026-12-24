<!-- phil-dev source-sha256=69355a2a1cb37fbb8cc23c089bdbe231e676e1b649ee7bf7a2617e9017c60a62 -->
# Vie privée

La vitrine conserve ce qu'exige une vente, là où la vente a lieu, aussi longtemps que l'application le fixe.

## Avant le passage à la caisse

Un panier contient des produits et un jeton. Le navigateur garde le jeton dans le témoin de connexion `phil_cart`,
`HttpOnly`, `Secure`, `SameSite=Lax` ; le stockage en garde le SHA-256, le numéro de la commande, le canal, et le moment
où le panier a été ouvert et touché pour la dernière fois. Rien ne nomme la personne.

Un panier que personne n'a touché pendant `cart_idle_days` (30 par défaut) et jamais amené au passage à la caisse est
laissé partir par `phil:storefront:sweep` : sa ligne est supprimée, de sorte que le témoin ne nomme plus rien, et sa
commande, encore à l'état de panier, est annulée.

## Au passage à la caisse

Le courriel et l'adresse de livraison sont copiés dans `phil_storefront_checkout`, à côté de la commande, et nulle part
ailleurs : aucune fiche de client n'en est faite, sauf si l'acheteur coche la case qui en demande une, et la case n'est
affichée que lorsque le `CustomerAccounts` de l'application crée de telles fiches.

| Conservé | Où | Pour combien de temps |
|---|---|---|
| Courriel, adresse de livraison | `phil_storefront_checkout` | `guest_retention_days` après la passation (365 par défaut), puis oubliés par `phil:storefront:sweep` |
| Si l'acheteur a demandé un compte | `phil_storefront_checkout` | Comme les adresses |
| Méthode de paiement, clé d'idempotence, moments | `phil_storefront_checkout` | Avec la commande |
| Lignes, taxes, totaux, paiements | Les tables du noyau | Comme l'application conserve ses commandes |
| Le client qui a revendiqué une commande | `phil_storefront_checkout` | Avec la commande |
| L'identifiant d'une revendication, jamais son lien, et le moment où son courriel est parti | `phil_storefront_checkout` | Avec la commande |
| L'empreinte du jeton d'un lien de revendication, le numéro de la commande | Les tables de `phil/access-links` | Jusqu'à ce que l'application supprime les invitations closes |
| Le SHA-256 du jeton d'un lien de paiement, le numéro de la commande, ses moments | La table `phil_commerce_payment_link` du noyau | Avec la commande |

L'empreinte de la commande relue n'est que dans le formulaire de la page : elle est comparée à la passation et jamais
stockée.

L'oubli efface les adresses et la demande de compte ; la commande garde ce qu'exige la comptabilité.

## Rien d'autre ne sort

- Aucun message du bus ne porte de donnée personnelle : avec `claims.bus`, la vitrine envoie `SendClaimLink`, qui ne
  porte que le numéro de la commande et la locale, jamais l'adresse, le nom ni le lien.
- Aucune ligne de journal ne porte d'adresse ni de jeton : les refus nomment la règle, jamais la valeur saisie.
- Aucune URL ne porte de donnée personnelle. Le lien de revendication porte son jeton dans sa chaîne de requête, comme
  l'écrit `phil/access-links`, et sa page est envoyée avec `Referrer-Policy: no-referrer` ; de même pour le lien de
  paiement, dont la page montre la commande et jamais le courriel ni l'adresse de l'acheteur.
- Aucun script, pixel ou police tiers : les gabarits ne chargent rien que l'application n'ajoute pas.

Le courriel de revendication est envoyé par les transports de Symfony Mailer, jamais par `MailerInterface` : même quand
l'application achemine le `SendEmailMessage` de Mailer vers un transport de Messenger, l'adresse et le lien n'attendent
dans aucune file. Le *worker* qui traite `SendClaimLink` lit l'adresse dans la commande, émet le lien et envoie
lui-même le courriel ; un transport qui le refuse lève une exception, et Messenger reprend le message. Une application
qui remplace `ClaimLinkSender` garde la même règle : envoyer tout de suite, sans jamais mettre l'adresse ni le lien en
file.
