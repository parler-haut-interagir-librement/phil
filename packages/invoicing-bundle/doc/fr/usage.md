<!-- phil-dev source-sha256=14d34981abd687d00ed53f3fcfc34c4f26732d7e8017e5f10fac7aef2035311c -->
# Utilisation

`Phil\InvoicingBundle\Application\InvoiceDesk`, tiré du conteneur, fait ce que l'application fait des factures. Chaque
changement lit la facture, la change et l'enregistre dans une transaction du stockage, puis la rend.

## Le brouillon

```php
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Tax\TaxRate;

$cad = Currency::of('CAD');
$rates = [TaxRate::ofPercent('GST', '5'), TaxRate::ofPercent('QST', '9.975')];

$invoice = $desk->draft(Customer::of('C-42', 'Ann Example', 'ann@example.org', ['1 Main Street', 'Québec QC']), $cad);
$desk->addLine($invoice->id, InvoiceLine::of('Consulting, November', 12, Money::of(9_500, $cad), $rates));
$desk->addLine($invoice->id, InvoiceLine::of('Loyalty discount', 1, Money::of(-5_000, $cad), $rates));
$desk->removeLine($invoice->id, 1);
```

- **Le client est copié** sur la facture : un changement de nom ou d'adresse ne l'atteint jamais ensuite.
- **Une ligne** a une description d'au plus 500 caractères, une quantité de 1 à 1 000 000, un prix unitaire avant taxes
  — négatif pour une remise — et ses taux, chaque code une fois. Chaque taxe est arrondie sur sa ligne ; `taxes()` les
  additionne par code.
- **Un brouillon tient jusqu'à 500 lignes**, dans une seule devise.

### Pour qui une ligne est vendue

Une ligne vendue pour un autre que le vendeur — l'exemplaire d'un consignataire, le produit d'un agent — le nomme, avec
la règle convenue avec lui pour cette ligne :

```php
use Phil\InvoicingBundle\Domain\ValueObject\Beneficiary;

$desk->addLine($invoice->id, InvoiceLine::of('Carcassonne', 1, Money::of(4_000, $cad), $rates, Beneficiary::of('artisan-bo', 'commission 300000 ppm')));
```

Le bénéficiaire tient de 1 à 64 caractères et la règle de 1 à 200, l'un et l'autre sur une ligne, sans les espaces des
bouts, tels que l'application les écrit. La facture les garde sur la ligne et ne change rien à ses totaux : ce que le
vendeur reverse à chaque bénéficiaire se calcule sur ses propres lignes, jamais sur la facture entière. Une ligne sans
bénéficiaire est enregistrée comme avant.

## L'émission et l'envoi

```php
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;

$issued = $desk->issue($invoice->id);                         // the configured terms
$issued = $desk->issue($invoice->id, PaymentTerms::of(30, '2', 10)); // or its own

$issued->number();        // "INV-00000001"
$issued->dueOn();         // 30 days after today
$issued->discountUntil(); // 10 days after today, or null
$desk->send($invoice->id);
```

- **L'émission prend le numéro suivant** de la série `invoice` du registre des documents, dans la transaction qui
  enregistre la facture : une émission annulée rend son numéro.
- **Une facture est émise avec une ligne ou plus, pour un montant au-dessus de zéro**, et n'est plus jamais modifiée.
- **`send()` remet une facture émise à l'`InvoiceSender`** ; l'envoyer de nouveau en envoie une copie. Un brouillon
  n'est jamais envoyé.

## Les paiements

```php
$desk->recordPayment($invoice->id, 'ch_3Q1x', Money::of(50_000, $cad), 'card');
$desk->recordPayment($invoice->id, 'TRF-0042', Money::of(81_072, $cad), 'transfer', new DateTimeImmutable('2026-12-20'));

$invoice = $desk->get($invoice->id);
$invoice->balance();  // what is still owed
$invoice->status();   // InvoiceStatus::Paid once the balance is zero
```

- **Un paiement est au-dessus de zéro et au plus le solde** ; sa référence, telle que la donne le processeur ou la
  banque, n'est prise qu'une fois par facture, pour qu'un webhook livré deux fois ne le note qu'une fois.
- **Son jour** est le jour où il a été reçu, aujourd'hui par défaut.
- **Le paiement qui ramène le solde à zéro règle la facture** : `Paid`, plus jamais changée.

### L'escompte de règlement

Avec des conditions « 2 % 10, net 30 », un paiement du solde moins 2 % du total, reçu dans les 10 jours de l'émission,
règle la facture ; l'escompte est noté comme pris. `amountToSettleOn($day)` dit ce qui la règle un jour donné.

```php
$invoice->amountToSettleOn(new DateTimeImmutable('2026-12-08')); // the balance less the discount
$invoice->discountTaken();                                       // the discount, once taken
```

L'escompte est de 2 % du total, taxes comprises, arrondi au cent le plus proche. Après sa période, le solde est dû en
entier.

## L'annulation

```php
$desk->void($invoice->id, 'Billed to the wrong customer');
```

Un brouillon, ou une facture émise sur laquelle rien n'a été payé, est annulé avec sa raison : son numéro reste utilisé,
et la facture reste lisible. Une facture qui a des paiements n'est jamais annulée : remboursez d'abord ses paiements.

## Les relances

```php
$run = $desk->remind();

$run->reminded; // ["INV-00000003" => 1, ...]: number → step
$run->failed;   // ["INV-00000007" => "The mail server is down."]
```

- **Chaque facture en retard reçoit une relance par étape** de `reminder_days`, comptée depuis son échéance ; jamais
  deux le même jour, jamais après la dernière étape. Une exécution qui a manqué des jours rattrape par une seule
  relance, pas par chaque étape manquée.
- **Une relance est notée une fois envoyée.** Un expéditeur qui lève `InvoiceNotSent` la laisse non notée, et
  l'exécution suivante la tente de nouveau.
- **Une exécution lit jusqu'à 500 factures**, la plus anciennement échue d'abord.
