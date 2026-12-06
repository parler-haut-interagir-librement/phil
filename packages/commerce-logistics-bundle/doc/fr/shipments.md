<!-- phil-dev source-sha256=4844203aaeb99b6399270592e5fd612af6bf79706d0ad8818f927fd93ad32271 -->
<!-- phil-dev source-sha256=0 -->
# Expéditions

Une commande part en un colis ou en plusieurs. Chaque expédition dit combien d'unités de quelles lignes partent, les
retire de la tablette à partir des réservations de la commande, et garde le transporteur et le numéro de suivi.

```php
$shipments->ship($order, $clock->now(), ['product:DICE' => 4], carrier: 'Canada Post', tracking: 'CP123456789CA');
$shipments->left($order);    // ['product:DICE' => 2, 'product:MAP' => 1]
$shipments->state($order);   // FulfilmentState::Partial
$shipments->ship($order, $clock->now());   // everything left
```

- Les lignes sont nommées comme la commande les nomme, `type:id`. Seule une commande passée est expédiée, et aucune
  ligne n'est expédiée au-delà de ce qu'il en reste.
- Une ligne `product` prend ses unités dans les réservations de la commande, dans l'ordre où elles ont été faites ;
  une ligne d'un autre type, ou un produit non suivi, part sans toucher au stock.
- Expédier plus d'un *SKU* que n'en tiennent encore ses réservations est refusé ; libérer la commande ensuite ne rend
  que ce qui est encore réservé.

## Lignes qui ne s'expédient pas

Un atelier, un téléchargement ou une carte-cadeau envoyée par courriel ne part jamais dans un colis. `Shipments`
interroge les services `LineShipping`, étiquetés `phil_commerce_logistics.line_shipping`, sur chaque ligne, et une
ligne s'expédie sauf si l'un d'eux répond non ; sans aucun, toutes les lignes s'expédient.

- **Ni expédiée ni comptée** : une ligne qui ne s'expédie pas n'est pas dans `left()`, l'expédier est refusé par
  `StockRefused`, et `state()` ne lit que les lignes qui s'expédient. Une commande de deux jeux et d'un atelier est
  partielle une fois un jeu parti, et expédiée une fois les deux partis.
- **`FulfilmentState::NotRequired`** est l'état d'une commande dont aucune ligne ne s'expédie : l'atelier seul ne
  demande aucune expédition.
- **Le catalogue le dit pour ses produits** : avec `phil/commerce-catalog-bundle` enregistré, un produit numérique ou
  un service ne s'expédie pas. Un autre module, ou l'application, ajoute le sien en implémentant le port
  ([extension-points.md](extension-points.md#lineshipping)).

## Annuler le reste d'une ligne

Un club commande dix jeux, en reçoit six et renonce aux quatre qui restent à venir. `cancelLeft()` garde les unités
qui ne partiront plus, rend leurs réservations, et laisse tels quels ce qui a été commandé et ce qui est parti : le
soutien retrouve encore la demande initiale et le premier colis.

```php
$shipments->cancelLeft($order, 'product:GAME', $clock->now());       // the four left; or a quantity: 2
$progress = $shipments->progress($order)['product:GAME'];
// $progress->ordered 10 · $progress->shipped 6 · $progress->cancelled 4 · $progress->left 0
$shipments->state($order);    // FulfilmentState::Shipped
```

- **Dans ce qui reste** : seule une ligne qui s'expédie d'une commande passée s'annule, d'une unité ou plus et jamais
  plus que ce qui reste à livrer ; le reste est refusé par `StockRefused`.
- **Le stock revient** : les réservations d'une ligne `product` rendent leurs unités, les plus récentes d'abord,
  chacune par un mouvement `released` du journal ; les plus anciennes — celles où puise une expédition partielle —
  gardent les leurs. Une réservation qui ne tient plus rien est expédiée si une part en est partie, libérée sinon. La
  liste de prélèvement suivante ne porte plus les unités annulées, et une commande en souffrance annulée n'attend plus
  de marchandise.
- **L'état suit** : `left()` et `state()` comptent les unités annulées comme sorties. Une commande dont chaque unité
  est partie ou annulée est expédiée, ou ne demande aucune expédition (`NotRequired`) quand rien n'en est parti.
- **Un journal à part** : chaque annulation est une `LineCancellation` — commande, ligne, unités, moment — gardée par
  le `LineCancellationRepository` ; sans lui, `cancelLeft()` est refusé et rien n'est compté comme annulé.

## Un numéro de suivi après le dépôt

Un colis déposé au comptoir postal part avant que son numéro n'existe : il s'expédie sans numéro, et celui du reçu du
comptoir est saisi ensuite.

```php
$shipment = $shipments->ship($order, $clock->now(), carrier: 'Canada Post');   // no number yet
$shipment->isTracked();     // false: no tracking link to show
$shipments->track($shipment, '7023210039414604', $clock->now());
$shipment->trackedAt;       // when the number was entered
```

- **Une fois** : un numéro déjà saisi n'est jamais remplacé, et il est vérifié comme à l'expédition, de 1 à 128
  caractères ASCII visibles. Une référence interne n'est pas un numéro de suivi : tant que `isTracked()` est faux, le
  client ne voit aucun lien.
- **Annoncé** : `track()` émet `ShipmentTracked` — l'expédition et la commande — par le répartiteur d'événements, pour
  l'écouteur qui envoie le lien au client.
- Une expédition qui part avec son numéro est suivie dès son départ : son `trackedAt` est son `shippedAt`.

### Un numéro erroné corrigé

Un numéro mal recopié du reçu, ou l'étiquette d'un autre colis, est remplacé par `correctTracking()`, avec qui le
remplace et pourquoi :

```php
$shipments->correctTracking($shipment, '7023210039414604', $clock->now(), $staff->id, 'Deux chiffres inversés');
$shipment->trackingCorrections();   // [TrackingCorrection : previous, corrected, at, actor, reason]
```

- **Gardé** : l'expédition garde chaque correction, de la plus ancienne à la plus récente, dans sa colonne
  `tracking_corrections` : le numéro remplacé, le bon, le moment en UTC à la seconde, l'identifiant stable de l'acteur
  et la raison, de 1 à 255 caractères sur une ligne. `trackedAt` devient le moment de la correction.
- **Refusé** : une expédition encore sans numéro, que `track()` reçoit, et le numéro qu'elle a déjà.
- **Annoncé** : `ShipmentTrackingCorrected` — l'expédition et la commande — pour l'écouteur qui envoie au client le bon
  lien.

## Expédition autorisée

Une commande part une fois autorisée. `Shipments::ship()` interroge les services `ShipmentAuthorization`, étiquetés
`phil_commerce_logistics.shipment_authorization`, et expédie quand l'un d'eux répond oui ; sinon il lève
`StockRefused` et rien ne quitte la tablette.

- **Par défaut, les paiements couvrent ce qui est dû.** `PaidShipmentAuthorization` lit le `Payments::summary()` du
  noyau : ce que les processeurs ont capturé, moins ce qui a été rendu, doit être le total de la commande ou plus. Une
  commande impayée, un acompte seul, un paiement encore en attente ou un remboursement qui laisse moins que le total
  retient la commande ; une commande de rien est couverte.
- **Une autre autorisation peut la laisser partir.** `phil/commerce-wholesale-bundle` en ajoute une pour un acheteur à
  crédit, dans la limite du crédit du compte ; une application ajoute la sienne en implémentant le port
  ([extension-points.md](extension-points.md#shipmentauthorization)). Une autorisation ne fait que répondre.
- **`isAuthorized()`** dit à une page s'il faut offrir le bouton, sans expédier.

```php
if (!$shipments->isAuthorized($order)) {
    // waiting for the payment
}
```

## Forcer une expédition

Une commande qu'aucune autorisation ne laisse partir — payée à la porte, un échange convenu par téléphone — est
expédiée par quelqu'un qui a le droit de la forcer, pour une raison :

```php
$shipments->force($order, 'manager-2', 'Paid in cash at the counter', $clock->now(), carrier: 'Canada Post');
```

- **Personne ne force par défaut** : le port `ShipmentForcing` répond, et `DenyShipmentForcing`, l'alias du bundle,
  refuse tout le monde jusqu'à ce que l'application aliase le sien, d'ordinaire sur ses *voters* de sécurité
  ([extension-points.md](extension-points.md#shipmentforcing)). Un refus lève `StockRefused`.
- **L'expédition est son propre journal** : elle garde qui l'a forcée, `forcedBy`, un identifiant stable de 1 à 255
  caractères ASCII visibles sans `@`, et pourquoi, `forceReason`, de 1 à 255 caractères sur une seule ligne ;
  `wasForced()` distingue une expédition forcée d'une autre. Les colonnes `forced_by` et `force_reason` sont celles de
  la table des expéditions.
- **Elle est annoncée** par `ShipmentForced`, par le répartiteur d'événements de l'application, une fois l'expédition
  gardée : l'identifiant de l'expédition, le numéro de la commande et qui l'a forcée, jamais la raison, pour que
  l'événement puisse traverser un transport de Messenger tel quel.
- Ce qu'une expédition forcée ne peut pas changer : seule une commande passée part, et aucune ligne ne part au-delà de
  ce qu'il en reste.

## Les unités expédiées

Quand des unités quittent la tablette, `Stock` envoie `UnitsShipped` par le répartiteur d'événements de l'application,
selon sa classe : ce qu'écoute un registre de propriétaires, un rapport de ventes ou une notification.

```php
use Phil\CommerceLogisticsBundle\Domain\Event\UnitsShipped;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class RecordTheSale
{
    public function __invoke(UnitsShipped $event): void
    {
        foreach ($event->lines as $line) {
            // $event->orderNumber, $line->sku, $line->location, $line->units, $event->occurredAt()
        }
    }
}
```

- **Un événement par appel qui a déplacé des unités** : `Stock::ship()` annonce chaque unité de la commande qui est
  partie, et `Stock::shipPart()` — que `Shipments::ship()` appelle une fois par ligne de produit — celles d'un seul
  *SKU*. Un appel qui ne déplace rien — une commande déjà expédiée, un *SKU* non suivi — n'envoie rien.
- **Une ligne par *SKU* et par emplacement**, avec les unités qui en sont parties ; `units()` donne le total. Le moment
  est celui qu'on a donné à l'appel, en UTC.
- **Aucune donnée personnelle** : le numéro de la commande, les *SKU*, les emplacements et les unités seulement. Un
  écouteur lit le reste dans son propre stockage, et l'événement peut traverser un transport de Messenger tel quel.
- **Après le journal, avant le commit.** L'événement est envoyé une fois les mouvements écrits dans l'unité de travail,
  et avant que l'application la vide, comme les événements du noyau. Un écouteur qui écrit dans la base écrit dans la
  même transaction : la vente et le mouvement sont validés ensemble, ou aucun des deux. Un vidage repris après un échec
  n'envoie pas l'événement de nouveau, puisque c'est l'appel qui l'envoie, non le vidage ; un appel refait dans une
  nouvelle unité de travail après une annulation annonce ce qu'il déplace alors. Un écouteur qui joint le monde
  extérieur — un courriel, un webhook — le fait après la validation, par Messenger avec le *middleware* de transaction
  de Doctrine par exemple.
- Sans répartiteur d'événements, rien n'est envoyé, et les unités s'expédient comme avant.

## Bordereaux de livraison et listes de prélèvement

`ShippingDocuments` émet le bordereau de livraison d'une expédition et la liste de prélèvement d'une commande.
`LogisticsDocumentTypes` déclare les deux au registre des types de documents du noyau, portant l'étiquette
`phil_commerce.document_types`, chacun numéroté dans sa propre série sans trou : `DN-00000001` et `PS-00000001` par
défaut.

```php
$slip = $entityManager->wrapInTransaction(fn () => $documents->pickingSlip($order, $clock->now()));
$slip->lines;         // [PickingLine('DICE', 'store', 2), PickingLine('DICE', 'warehouse', 1), PickingLine('MAP', null, 2)]
$slip->giftWrapped;   // true: wrap it, in recycled wrap when $slip->recycledWrap

$note = $entityManager->wrapInTransaction(fn () => $documents->deliveryNote($order, $shipment, $clock->now()));
$note->lines;         // [DeliveryNoteLine('product:DICE', 'Dice', 2, Money 10.00 CAD), …]
$note->giftMessage;   // 'Bonne fête!'
```

- **Un numéro est tiré dans la transaction qui stocke le document**, comme le demande le registre du noyau : enveloppez
  l'appel dans `wrapInTransaction()`. Un document est numéroté une seule fois — un bordereau de livraison par expédition,
  une liste de prélèvement par commande — ; l'émettre de nouveau rend son numéro et son moment, avec ce que la commande
  contient maintenant.
- **La liste de prélèvement** énumère les unités encore réservées pour la commande, par emplacement puis par *SKU*, et
  enfin les lignes de produits dont le stock n'est pas suivi, sans emplacement. Elle dit s'il faut emballer la commande
  dans un emballage-cadeau, et dans lequel.
- **Le bordereau de livraison** énumère ce que le colis contient de chaque ligne, avec le transporteur et le numéro de
  suivi, et les options-cadeaux de la commande : l'emballage, le message pour la personne qui le reçoit, et aucun prix
  unitaire quand la commande cache ses prix. Le noyau facture lui-même l'emballage, par son processeur `GiftWrapping`.
- `DeliveryNote` et `PickingSlip` sont ce que l'application imprime, dans le gabarit qu'elle choisit.

## Vagues d'expédition

`ShippingWaves` planifie les commandes qui partent ensemble un jour estimé — les marchandises d'une précommande qui
arrivent, un tirage d'impression —, montre ce jour à l'acheteur, et libère la vague quand il arrive.

```php
$waves->plan('january', 'January run', new DateTimeImmutable('2027-01-15'));
$waves->assign('2026-0412', 'january');
$waves->estimatedOn('2026-0412');            // 2027-01-15
$waves->reschedule('january', new DateTimeImmutable('2027-01-29'));
$orders = $waves->release('january', $clock->now());   // the numbers of its orders, ready to ship
```

- Une commande est dans une seule vague au plus : l'assigner de nouveau la déplace, `withdraw()` la retire.
- Une vague libérée garde ses commandes et son jour : on ne peut plus lui assigner de commande, en retirer, la
  reporter ni la libérer.
- `planned()` énumère les vagues pas encore libérées, la plus proche d'abord.

## Stockage

| Table | Contient |
|---|---|
| `phil_commerce_logistics_shipment` | `id` (UUID v7), `order_number`, `line_items` (JSON, unités par ligne), `shipped_at`, `carrier`, `tracking`, `tracked_at`, `tracking_corrections` (JSON, nulle jusqu'à la première) ; indexée par commande |
| `phil_commerce_logistics_line_cancellation` | `id` (UUID v7), `order_number`, `line`, `quantity`, `cancelled_at` ; indexée par commande |
| `phil_commerce_logistics_document` | `number` (clé primaire), `kind` (`delivery_note`, `picking_slip`), `order_number` (indexé), `shipment` (vide pour une liste de prélèvement), `issued_at` ; unique par type, commande et expédition |
| `phil_commerce_logistics_wave` | `code` (clé primaire), `name`, `estimated_on` (date), `released_at` ; indexée par libération et jour |
| `phil_commerce_logistics_wave_order` | `order_number` (clé primaire), `wave` (indexé) |

Une réservation garde aussi combien de ses unités sont déjà parties, dans sa colonne `shipped`, et combien elle en a
rendu avant leur départ, dans sa colonne `released`.
