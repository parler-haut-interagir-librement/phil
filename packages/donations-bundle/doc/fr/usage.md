<!-- phil-dev source-sha256=f538e12bb7d9927679a4d991b19fee48c8eda1ad0d9368b0e37edfb012a28486 -->
# Utilisation

## Fonds

Les fonds viennent de la configuration ([configuration.md](configuration.md)) par `FundRepository`. Un `Fund` tient
ses bornes dans sa seule devise, les montants qu'il suggère, s'il accepte les dons mensuels, sa `TipPolicy` et son
`FundingGoal`, s'il en a un.

```php
$fund = $funds->find('general');

$fund->suggested;                        // list<Money>, rising
$fund->accepts(Money::ofDecimal('25', $fund->currency));
$fund->tips->suggestionsFor($amount);    // [0, 5 %, 10 %...]: zero first, never preselected
```

## Les dons dans le panier

Un don est une ligne de `phil/commerce-bundle`. Son type vendable est `donation`, et son identifiant nomme le fonds et
la fréquence, tel que `DonationLine` l'écrit :

| Identifiant | Ligne |
|---|---|
| `<fund>:one_time` | Un don ponctuel |
| `<fund>:monthly` | Le premier don d'un engagement mensuel |
| `<fund>:monthly:<pledge>` | Un prélèvement suivant de l'engagement, `DonationLine::renewal()` |

La ligne se vend à zéro. Les choix du donateur sont ses options, vérifiées par le commerce avant que la ligne soit
ajoutée :

| Option | Genre | Valeur |
|---|---|---|
| `amount` | Montant, requis | Des unités mineures dans les bornes du fonds ; un prélèvement suivant ne prend que le montant de l'engagement |
| `tribute` | Choix | `honour` ou `memory` |
| `tribute_name` | Texte | Le nom au nom duquel le don est fait, jusqu'à 120 caractères, sans `/` ni `@` |
| `tribute_notify` | Texte | L'adresse pour l'en aviser, jusqu'à 254 caractères |
| `message` | Texte | Un message, jusqu'à 280 caractères |
| `message_visibility` | Choix | `private`, par défaut, ou `public` |
| `anonymous` | Choix | `yes` pour garder le nom du donateur hors de toute liste publique |

Aucun texte n'accepte de caractère de contrôle. Un pourboire à la plateforme est une ligne à part, de type
`donation_tip`, son identifiant celui du fonds, son `amount` d'une unité mineure au maximum du fonds ; ajoutez-la
seulement quand le donateur a choisi un pourboire au-dessus de zéro.

```php
use Phil\CommerceBundle\Domain\ValueObject\{LineConfiguration, OptionValue, SellableReference};
use Phil\DonationsBundle\Domain\Donation\DonationLine;
use Phil\DonationsBundle\Domain\Frequency;

$line = DonationLine::of('general', Frequency::OneTime);

$modifier->add($cart, SellableReference::of(DonationLine::TYPE, $line->id()), 1, $context, LineConfiguration::of([
    'amount' => OptionValue::chosen('5000'),
    'tribute' => OptionValue::chosen('memory'),
    'tribute_name' => OptionValue::chosen('Jeanne Lévesque'),
    'tribute_notify' => OptionValue::chosen('famille@example.org'),
]));

if ($tip->isPositive()) {
    $modifier->add($cart, SellableReference::of(DonationLine::TIP_TYPE, 'general'), 1, $context, LineConfiguration::of([
        'amount' => OptionValue::chosen((string) $tip->minorUnits),
    ]));
}
```

Un fonds inconnu, un don mensuel à un fonds qui n'en accepte pas, ou le prélèvement suivant d'un engagement qui n'est
pas actif, n'est rien de vendable : le commerce refuse la ligne. Un fonds fermé aux dons mensuels accepte encore les
prélèvements suivants des engagements ouverts avant. Un fonds vend dans sa devise seulement ; une commande
dans une autre refuse la ligne.

## Enregistrement

À chaque `OrderPurchased`, `DonationPurchases` lit la commande et enregistre chaque ligne de type `donation` comme un
`Donation`, reçu au paiement de la commande, et diffuse `DonationReceived` avec des identifiants et l'heure du don
seulement :

- **le premier don mensuel ouvre son engagement**, `Pledge::idFor()` de la commande et du fonds ;
- **un prélèvement suivant fait passer l'engagement à son mois suivant** ;
- **enregistrer de nouveau la même commande n'enregistre rien de plus** ;
- **un don est enregistré même si son fonds a fermé depuis le panier** : l'argent est celui du donateur une fois payé ;
- **un hommage à moitié rempli est laissé tomber**, ou son adresse seule quand ce n'en est pas une : le don est déjà
  payé ;
- **un point collé entre deux mots du nom reçoit une espace**, `J.Robert` devenant `J. Robert` : l'avis qui part à un
  tiers ne contient jamais une adresse web qu'un logiciel de courriel changerait en lien.

À chaque `OrderRefunded`, `DonationRefunds` retire le remboursement des dons de la commande au prorata : une commande
remboursée d'un cinquième retire un cinquième de chacun de ses dons, un pourboire à la plateforme portant sa propre
part. La part se compte d'après tous les remboursements de la commande : remboursée en entier, elle ne laisse rien.
`DonationRefunded` annonce chaque don touché.

Ce qui suit un don, le remerciement, l'avis et le reçu fiscal, est décrit dans [La suite d'un don](follow-ups.md).

## Engagements mensuels

Un `Pledge` revient le jour du mois où il a commencé, le dernier jour d'un mois plus court à sa place, à l'heure et
dans le fuseau horaire de son début. `Pledges` est ce dont se servent une tâche planifiée et la page de compte d'un
donateur :

```php
foreach ($pledges->due($clock->now()) as $pledge) {   // at most 500, the longest due first
    $order = $this->renewalOrder($pledge);              // a line DonationLine::renewal($pledge), its amount
    $this->chargeStoredMethod($order);                  // the application's gateway
}

$pledges->ofCustomer($customer);
$pledges->pause($id, $clock->now());
$pledges->resume($id, $clock->now());   // the months paused are skipped, never caught up
$pledges->cancel($id, $clock->now());
```

La commande payée enregistre le mois : un prélèvement fait en retard garde le jour de l'engagement, et un prélèvement
fait d'avance couvre le mois dû. Un donateur qui a choisi l'anonymat le garde chaque mois.

### Prélevés par les abonnements

Quand `PhilCommerceSubscriptionBundle` est inscrit, un nouvel engagement est plutôt prélevé par un abonnement de
`phil/commerce-subscription-bundle` : son balayage commande chaque mois, ses reprises suivent un paiement refusé, et
`Pledges::due()` ne donne plus cet engagement. Chaque mois payé est enregistré comme un don de l'engagement.

- **L'application valide** : comme les services du commerce, `Pledges` laisse l'abonnement au prochain `flush` du
  gestionnaire d'entités. Appelez-le après `pause()`, `resume()` et `cancel()`, et après l'application du paiement.
- **Mettre en pause ou annuler un engagement** annule son abonnement à la fin du mois payé ; le reprendre revient sur
  cette annulation, ou ouvre un autre abonnement.
- **Un abonnement que le donateur annule** annule l'engagement une fois terminé ; un abonnement terminé par ses
  paiements refusés le met en pause.
- **L'engagement d'un invité**, ou d'un client dont l'identifiant est une adresse courriel, reste à l'application, par
  `Pledges::due()`. Les engagements ouverts avant l'installation du module aussi, jusqu'à une pause et une reprise.
- **`phil_donations.subscriptions: false`** laisse les nouveaux engagements à l'application ; ceux déjà prélevés par un
  abonnement continuent.

## Objectifs

```php
$standing = $goals->standing('general', $clock->now(), $storedUnlocks);

$standing->raised;       // Money: the starting amount and what the goal counts
$standing->target;       // the first step not reached, or the highest once all are
$standing->nextStep;     // its identifier, null once every step is reached
$standing->percent;      // whole percent of the target, above 100 past it
$standing->barWidth;     // 0 to 10000, logarithmic below 30 %, then linear
$standing->remaining;    // what is still to raise
$standing->progress;     // the phil/milestones progress, with the unlocks given
$standing->forMessage(); // ['raised' => '1500.00', 'target' => '5000.00', ..., 'percent' => 30]
```

| Base | Ce que l'objectif compte en plus de son montant de départ |
|---|---|
| `balance` | Chaque don au fonds, net des remboursements |
| `annual_budget` | Les dons ponctuels des douze derniers mois, nets des remboursements, et douze fois chaque engagement actif |

Un don mensuel compte dans un budget annuel comme l'année de son engagement, jamais comme les mois déjà prélevés. Pour
annoncer un palier atteint, faites avancer les jalons de `FundingGoal::$milestones` avec le montant recueilli et gardez
les déblocages, comme `phil/milestones` le décrit.
