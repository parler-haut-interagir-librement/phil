<!-- phil-dev source-sha256=13e1b6095dcc09557a9e4abcc3c01044d592e5521d88cddd89fdfd3bb8dcdf6a -->
# Avec le module de retours

`phil/commerce-returns-bundle` reprend les marchandises d'un client : il demande, autorise et reçoit un retour, puis le
règle. À la réception d'un retour, chaque service étiqueté `phil_commerce_returns.restocking` remet sur la tablette les
unités revendables. Avec les deux modules inscrits, le bundle inscrit `ReturnsRestocking` sous cette étiquette : les
unités reviennent à leurs propriétaires dans le grand livre, puis sur la tablette.

## Ce que fait un retour reçu

Pour chaque ligne reçue revendable, `ReturnsRestocking` appelle `ConsignmentStock::takeBack()` avec la commande du
retour, le SKU de la ligne et sa quantité :

1. Les unités que le grand livre a vendues sous la commande reviennent aux couches qu'elles ont quittées, les unités
   vendues en dernier d'abord, au prix où elles ont été vendues : un exemplaire consigné est de nouveau au
   consignataire, et la commission de sa vente est retirée. Voir [Le grand livre de propriété](ledger.md#retours).
2. Chaque unité revient ensuite sur la tablette, par `Stock::returnFromCustomer()` sous le numéro de la commande : le
   journal du module de logistique l'écrit comme `returned`.

Les unités que le grand livre n'a jamais vendues sous la commande — expédiées avant l'installation du grand livre —
reviennent seulement sur la tablette : elles sont à la boutique, et le grand livre ne les tient qu'après une adoption
(voir [Recevoir des marchandises](receiving.md#stock-deja-en-main)).

Une ligne qui n'est pas un produit ne remet rien, pas plus qu'un SKU que la commande n'a jamais réservé : le stock ne
le suit pas.

## Où vont les unités

Sans emplacement, chaque SKU revient là d'où les unités de la commande sont parties : la première de ses réservations
dont des unités sont encore dehors. Une aire des retours reçoit plutôt tous les retours :

```yaml
phil_commerce_consignment:
    returns_restocking:
        location: returns
```

## Une seule remise en stock

Le module de retours a sa propre remise en stock, `logistics_restocking`, qui déplace le stock et laisse le grand livre
de côté. Les deux actives remettraient chaque unité deux fois : le conteneur s'arrête avec un message qui dit laquelle
désactiver. Gardez celle du bundle, avec l'emplacement qu'avait le module de retours :

```yaml
phil_commerce_returns:
    logistics_restocking: false

phil_commerce_consignment:
    returns_restocking:
        location: returns
```

`returns_restocking: false` tient le grand livre à l'écart des retours : l'application appelle alors elle-même
`ConsignmentStock::takeBack()` ou `returnSold()`.

## Dans la transaction du retour

Le module de retours appelle la remise en stock dans l'unité de travail qui enregistre le retour ; rien n'est validé
avant que l'application appelle `flush`. Un refus du grand livre ou du stock laisse le retour non reçu : n'appelez pas
`flush`.
