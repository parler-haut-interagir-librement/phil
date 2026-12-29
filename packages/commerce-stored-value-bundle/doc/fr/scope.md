<!-- phil-dev source-sha256=1cb25410048892cc897b2be0c80cfdf26dfded21bc6b0339f8fad748e07489a3 -->
# Portée

La valeur stockée pour le noyau du commerce : les cartes-cadeaux et le crédit en magasin.

| Partie | Contenu | État |
|---|---|---|
| Cartes-cadeaux | Vendues comme vendable, émises par unité d'une commande passée, données, rechargées, annulées ; données ou payées, une expiration pour une carte donnée ou payée pour un service précis | Implémenté et testé ([stored-value.md](stored-value.md)) |
| Codes | Seize caractères, lecture indulgente, enregistrés sous forme d'empreinte | Implémenté et testé |
| Crédit en magasin | Un solde par client et par devise, accordé | Implémenté et testé |
| Paiement | L'un ou l'autre instrument comme paiement du noyau, les paiements partagés, les remboursements vers l'instrument | Implémenté et testé |
| Mouvements | L'historique de chaque solde | Implémenté et testé |
| Envoi du code | L'envoi du code à l'acheteur ou au destinataire par courriel, par un port, avec un adaptateur Symfony Mailer | Implémenté et testé ([stored-value.md](stored-value.md#envoyer-le-code-par-courriel)) |
| Passif | La valeur portée à un moment, par devise, sorte et origine, la valeur échue à part | Implémenté et testé ([stored-value.md](stored-value.md#la-valeur-portée-à-un-moment)) |
| Données personnelles | L'export et l'effacement du crédit en magasin d'un client, avec `phil/privacy-bundle` | Implémenté et testé ([stored-value.md](stored-value.md#données-personnelles)) |
| Limite de débit | La fréquence à laquelle un code peut être essayé | Relève de l'application, par exemple avec `symfony/rate-limiter` |
| Cartes physiques | Des cartes imprimées d'avance, activées à la caisse | Pas commencé |
| Soldes non réclamés | Des rapports sur la valeur jamais dépensée | Pas commencé |

## Les ports du noyau qu'il implémente

- `SellableResolver` : `GiftCardSellables`, pour le type `gift_card`.
- `PaymentGateway` : `StoredValueGateway`, pour les méthodes `gift_card` et `store_credit`.
