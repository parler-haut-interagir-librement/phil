<!-- phil-dev source-sha256=ad814a3dbe9c4b81e5e806d5d84aada0bac4867f1153ff5ff7825a69526002c4 -->
# La caisse

## Caisses

Une caisse est un tiroir-caisse : son code, son nom, la devise que contient son tiroir, l'incrément auquel l'argent
comptant est arrondi, son rôle — la caisse principale de son lieu, ou la caisse mobile d'un vendeur
([devices.md](devices.md)) — et, si l'application s'en sert, l'emplacement de stock d'où elle vend et le canal auquel
appartiennent ses ventes.

```php
$registers->create('front', 'Front counter', Currency::of('CAD'), cashIncrement: 5, location: 'store-1', channel: 'shop', role: RegisterRole::Main);
```

## Sessions

Une session est un quart de travail. Elle s'ouvre sur le fonds de caisse compté dans le tiroir, et l'argent comptant
attendu dans le tiroir suit chaque mouvement jusqu'à la fermeture.

```php
$session = $cashSessions->open('front', 'cashier-7', Money::of(20_000, $cad), $clock->now());
$cashSessions->paidIn($session->id, Money::of(5_000, $cad), 'cashier-7', $clock->now(), 'Change from the safe');
$cashSessions->paidOut($session->id, Money::of(1_250, $cad), 'cashier-7', $clock->now(), 'Milk');
$cashSessions->drop($session->id, Money::of(30_000, $cad), 'cashier-7', $clock->now());
$report = $cashSessions->close($session->id, Money::of(41_870, $cad), 'manager-2', $clock->now());
```

Une seule session est ouverte par caisse à la fois. Les personnes sont nommées par ce que l'application utilise pour
les identifier.

### Fermer le tiroir

Une session se ferme par son identifiant, depuis sa propre caisse ou depuis n'importe quelle autre : en salon, une
seule personne compte tous les tiroirs à la fin de la journée, debout à une seule caisse. Le compte est un seul
montant, ou le tiroir billet par billet et pièce par pièce — les coupures sont celles de l'application, son écran
liste celles en usage :

```php
$count = DrawerCount::of($cad, [5_000 => 4, 2_000 => 3, 200 => 12, 25 => 7]);  // denomination in cents => how many
$report = $cashSessions->close($cashSessions->current('booth')->id, $count, 'manager-2', $clock->now());
$report->session->countDetail();  // the count, note by note, kept in the count_detail column
```

Deux options de `closing`, toutes deux désactivées par défaut, décident de la rigueur de la fermeture :

| Option | Effet |
|---|---|
| `closing.blind` | Le tiroir se compte à l'aveugle : `report()` d'une session ouverte lève `PosRefused`, pour que le caissier saisisse son compte sans voir ce que le tiroir devrait contenir. `report($id, reveal: true)` le donne quand même — à qui l'application choisit, l'écran d'un superviseur —, et le rapport que rend `close()` montre tout. L'écran n'affiche pas non plus l'`expected` de la session |
| `closing.approval_threshold` | Un compte en excédent ou en manque de plus que ce nombre d'unités mineures attend une approbation : `CashSession::awaitsApproval()`, `CashSessions::awaitingApproval($from, $to, $register)` pour la liste, et `CashSessions::approve($id, $by, $at)` pour une autre personne que celle qui l'a fermée. Le seuil est lu à la fermeture : le changer plus tard laisse les sessions fermées comme elles étaient |

Qui peut révéler un rapport à l'aveugle ou approuver un écart revient à l'application, par la sécurité de Symfony.

### Une journée à prix taxes comprises

Dans une foire, le prix sur l'étiquette est le prix payé. Une session ouverte avec `taxIncluded: true` vend chaque
panier de cette façon : un livre à 10,00 est enregistré à 10,00, la TPS de 0,44 et la TVQ de 0,87 en étant retirées, et
le reçu l'indique après le total.

```php
$session = $cashSessions->open('fair', 'cashier-7', Money::of(20_000, $cad), $clock->now(), taxIncluded: true);
$checkout->start($order, $session);  // before the first line: the cart is priced as the session sells
```

`start()` règle le panier sur la façon de vendre de la session et le recalcule. Enregistrer un panier tarifé autrement
que sa session lève `PosRefused`, puisque le client aurait vu un total et en aurait payé un autre. Une vente importée
d'hors ligne prend la façon de vendre de sa session.

### La zone de taxe

Chaque vente d'une caisse, en ligne ou hors ligne, est taxée dans la première zone trouvée :

1. celle de la session : `$cashSessions->open(…, taxZone: 'ON')`, pour une caisse en déplacement ;
2. celle de la caisse : `$registers->create(…, taxZone: 'QC')`, ou `$register->sellIn('QC')` plus tard ;
3. celle de son canal.

Toutes sont facultatives, et une zone porte le nom que lui donnent les taux de taxe de l'application. Une caisse qui voyage
change ainsi de province, sans un canal par province.

Une session garde la zone où elle s'ouvre, la sienne ou celle de sa caisse : déplacer la caisse change les sessions
ouvertes ensuite. Pour changer de province en cours de journée, fermez la session et ouvrez-en une autre. `start()`
met le panier dans la zone ; une zone que l'application a donnée elle-même au panier passe avant celle du canal, pas
avant celle de la session ou de la caisse. **La commande garde la zone où elle a été passée** : aucun changement
ultérieur ne touche une vente passée.

## Le panier

Le panier est la commande du noyau, construite avec son `OrderModifier`. La caisse ajoute ce que seul un tiroir-caisse
fait :

```php
$checkout->start($order, $session);                                            // price it as the session sells
$checkout->hold($order, 'front', 'Mme Tremblay', 'cashier-7', $clock->now()); // park it
$order = $checkout->resume('A-0042', 'front');                                 // pick it up again
$checkout->tip($order, Money::of(300, $cad));                                  // or tipShare($order, 150_000) for 15 %
$checkout->ring($order, $session, 'cashier-7', $clock->now());                 // place it as a sale of the session
```

Un pourboire est un ajustement du noyau de type `Tip` : sur aucune ligne, donc sans taxe ; une part est calculée sur
les articles avant taxes, les taxes que comprennent les prix en étant retirées. L'enregistrement de la vente recalcule
la commande une dernière fois, le pourboire gardé.

### « Vous économisez »

Un jeu vendu 45,00 $ au lieu de 50,00 $ le dit sur le reçu. L'enregistrement de la vente demande au `ReferencePrices`
de l'application ([extension-points.md](extension-points.md#referenceprices)) le prix barré à côté de chaque ligne, et
garde avec la vente ce que les lignes économisent — la référence moins le prix unitaire, fois la quantité :

```php
$sale = $checkout->ring($order, $session, 'cashier-7', $clock->now());
$sale->savings();  // 5.00: "You save 5.00", printed again as it was
```

L'économie ne change rien à la commande : le prix comprend déjà la réduction, donc les lignes, leurs taxes et le total
restent tels quels. Elle est gardée dans la colonne `savings` de `phil_commerce_pos_sale` plutôt que comme un
ajustement de la commande, puisque le noyau taxe une ligne après toutes ses promotions, neutres comprises. Une
référence qui ne dépasse pas le prix unitaire de la ligne, ou dans une autre devise, n'économise rien ; sans
`ReferencePrices`, aucune vente n'économise quoi que ce soit.

## Paiements

Chaque paiement est un paiement du noyau, et plusieurs forment un paiement partagé. Chacun est sa propre transaction :
le noyau lit ce qui reste à payer à partir des paiements déjà enregistrés.

```php
$tender = $registerPayments->cash($order, $session, tendered: Money::of(5_000, $cad), by: 'cashier-7', at: $clock->now());
$tender->due;     // 22.00 for 21.98 owed, rounded
$tender->change;  // 28.00

$registerPayments->recorded($order, $session, 'debit', Money::of(1_000, $cad), approval: 'A1B2C3', at: $clock->now());
$registerPayments->count($giftCardPayment, $session, $clock->now());   // a payment another module took
$terminalPayments->charge($order, $session, 't1', $clock->now());       // a connected terminal: terminals.md
```

**L'arrondi appartient au tiroir** : le paiement enregistre le montant exact dû, 21,98, et le tiroir l'argent comptant
reçu, 22,00 ; la différence est gardée sur le mouvement et totalisée dans le rapport. La commande et ses taxes ne sont
jamais modifiées.

Les remboursements : `refundCash()` rend de l'argent comptant puisé dans le tiroir de la session, arrondi de la même
façon ; `refundRecorded()` enregistre un remboursement fait sur le terminal. Les deux prennent une clé d'idempotence, la
même à chaque essai d'un remboursement : redemandé sous sa clé — un deuxième toucher, une nouvelle tentative —, un
remboursement est enregistré une fois, et un remboursement en argent comptant ne rend rien de plus et ne déplace aucun
argent.

Plusieurs remboursements en argent comptant d'un même paiement s'arrondissent chacun de leur côté, et les cents
s'additionnent : 4,99 rendus trois fois donnent 15,00, alors qu'un seul remboursement de 14,97 donne 14,95.
`cashRefunds()` le dit, quelles que soient les sessions qui les ont rendus :

```php
$refunds = $registerPayments->cashRefunds($payment, $session);

if (!$refunds->difference()->isZero()) {
    // 0.05 more than one refund of the whole would have given; negative when the customer got less.
}
```

Le bundle signale l'écart et ne compense rien : quoi en faire est le choix de la boutique.

## Le rapport de fin de journée

`SessionReport`, tiré de `close()`, ou de `report()` tant que la session est ouverte :

| Partie | Contenu |
|---|---|
| Le tiroir | Le fonds de caisse, les ventes en argent comptant, les remboursements en argent comptant, les entrées de fonds, les sorties de fonds, les dépôts, l'arrondi |
| Le comptage | L'attendu, le compté, l'excédent ou le manque |
| `byMethod` | Les paiements reçus, par méthode |
| `tips`, `sales` | Les pourboires des ventes enregistrées, et leur nombre |
| `toReview` | Les paiements par terminal mis de côté sur un statut que leur adaptateur ne connaît pas, à vérifier auprès du processeur ([terminals.md](terminals.md#un-statut-que-ladaptateur-ne-connaît-pas)) |

Le rapport ne lit aucune commande : chaque vente garde le pourboire qu'a pris sa commande au moment de son
enregistrement, dans les colonnes `tip` et `currency` de `phil_commerce_pos_sale` ; une journée chargée coûte donc une
seule requête sur les ventes, pas une par vente.

Sur plusieurs sessions, le rapport des écarts de caisse liste l'excédent ou le manque que chaque comptage a trouvé, et
signale les gros écarts ([counter.md](counter.md#le-rapport-des-écarts-de-caisse)).
