<!-- phil-dev source-sha256=e0af1bd854094c71090fa4d9e242fce0659e4281e878e798473fff7b1b48adea -->
# Utilisation

## Un groupe

Un `Group` tient ses membres, ses dépenses et ses remboursements, dans une seule devise. Il est toujours valide :
chaque dépense est payée et partagée par des membres, coûte au groupe dans sa devise et a un identifiant à elle ;
chaque remboursement est entre membres, dans la devise du groupe. Chaque changement rend un nouveau groupe.

```php
use Phil\ExpenseSplit\{Group, Member};
use Phil\Money\Currency;

$group = Group::of('weekend', 'Weekend of play', Currency::of('CAD'), [
    Member::of('ana', 'Ana'),
    Member::of('ben', 'Ben'),
]);

$group = $group->withMember(Member::of('cleo', 'Cleo'))->renamed('Weekend at the lake');
```

Les identifiants sont ceux de l'application : 1 à 64 lettres ASCII, chiffres, `-` ou `_`, commençant par une lettre ou
un chiffre. Un groupe tient au plus 200 membres, 10 000 dépenses et 10 000 remboursements. Un membre part avec
`withoutMember()` seulement avant qu'une dépense ou un remboursement le concerne : une fois qu'il a payé, partagé ou
remboursé, l'historique a besoin de lui.

## Partager une dépense

Une `Expense` est payée par un membre et partagée par un ou plusieurs, un jour donné :

```php
use Phil\ExpenseSplit\{Expense, Split};
use Phil\Money\Money;

$cad = Currency::of('CAD');

Split::equally('ana', 'ben', 'cleo');                              // 33.34, 33.33, 33.33 of 100.00
Split::byShares(['ana' => 2, 'ben' => 1]);                         // 66.67 and 33.33
Split::byPercentages(['ana' => '70', 'ben' => '30']);              // add up to exactly 100
Split::byAmounts(['ana' => Money::of(1000, $cad), 'ben' => Money::of(2000, $cad)]); // add up to the expense

$group = $group->withExpense(Expense::of('groceries', 'Groceries', 'ana', Money::ofDecimal('100.00', $cad),
    Split::equally('ana', 'ben', 'cleo'), new DateTimeImmutable('2026-12-11'), receipt: 'receipts/groceries.pdf'));
```

Chaque méthode revient à des poids entiers donnés à `Money::allocate()` : les parts s'additionnent à la dépense, à
l'unité, et les unités restantes vont aux parts les plus arrondies vers le bas, le premier participant d'abord en cas
d'égalité. Une part compte de 1 à 1 000 000 ; un pourcentage a au plus deux décimales et est au-dessus de zéro ; les
montants sont dans la devise de la dépense. Une dépense est au-dessus de zéro et d'au plus dix milliards d'unités de
sa devise.

Une dépense saisie par erreur part avec `withoutExpense()` ; pour en corriger une, retirez-la et ajoutez la bonne sous
un nouvel identifiant.

## Une autre devise

Une dépense payée dans une autre devise garde son montant payé, avec le taux du jour où elle a été payée. La
bibliothèque ne tient aucun taux : l'application donne celui auquel elle se fie, comme celui de la Banque du Canada ou
celui du relevé de carte.

```php
use Phil\ExpenseSplit\ExchangeRate;

$usd = Currency::of('USD');
$gas = Expense::of('gas', 'Gas', 'ben', Money::ofDecimal('50.00', $usd), Split::equally('ana', 'cleo'),
    new DateTimeImmutable('2026-12-11'), ExchangeRate::of($usd, $cad, '1.3725'));

$gas->cost;   // 68.63 CAD, what the group owes
$gas->amount; // 50.00 USD, as paid
```

La conversion arrondit à l'unité de la devise du groupe, la moitié loin de zéro ; les parts sont ensuite réparties à
partir de ce coût, et s'y additionnent. Un partage par montants donne ses montants dans la devise payée, et ils
deviennent les poids du coût. Un taux est au-dessus de zéro, avec au plus six chiffres avant la virgule et huit après.

## Les litiges

Un membre que la dépense concerne, celui qui l'a payée ou un participant, peut la contester. Tant que le litige n'est
pas réglé, la dépense ne compte dans aucun solde ni aucun plan de règlement ; les relevés montrent ce qu'elle retient.

```php
use Phil\ExpenseSplit\Dispute;

$group = $group->withDispute('rental', Dispute::of('ben', 'We never rented it', new DateTimeImmutable()));
$group->disputedExpenses(); // [rental]
$group = $group->withDisputeResolved('rental');
```

Une dépense n'a qu'un litige à la fois ; pour régler le litige dans l'autre sens, retirez la dépense.

## Les relevés

`statement()` et `statements()` disent où en est chaque membre, dans la devise du groupe :

| Partie | Ce que c'est |
|---|---|
| `paid` | Les dépenses qu'il a payées. |
| `owed` | Ses parts des dépenses. |
| `sent` | Les remboursements qu'il a faits. |
| `received` | Les remboursements qu'il a reçus. |
| `disputed` | Ce que les dépenses en litige ajouteraient à son solde une fois réglées, d'un signe ou de l'autre. |
| `balance()` | `paid − owed + sent − received` : au-dessus de zéro, le groupe lui doit ; sous zéro, il doit au groupe. |

Les soldes d'un groupe s'additionnent à zéro, à l'unité.

## Régler les comptes

Un `Settlement` note un remboursement qu'un membre dit avoir fait à un autre. La bibliothèque ne déplace jamais
d'argent.

```php
use Phil\ExpenseSplit\Settlement;

$group->settlementPlan(); // [Transfer cleo → ana 17.34, Transfer cleo → ben 15.30]

$group = $group->withSettlement(Settlement::of('s1', 'cleo', 'ana', Money::ofDecimal('17.34', $cad),
    new DateTimeImmutable(), 'Interac e-Transfer'));
```

`SettlementPlan` propose peu de remboursements : le membre qui doit le plus paie celui à qui l'on doit le plus, autant
que l'un des deux en a besoin, jusqu'à ce que personne ne doive rien ; une égalité va au premier membre. Chaque étape
met au moins un membre à zéro, de sorte qu'un groupe de n membres demande au plus n − 1 remboursements. Le plan est
court, pas toujours le plus court : trouver le moins de remboursements possible est NP-difficile. `isSettled()` dit
quand chaque solde est à zéro.

## Qui voit quoi

Le justificatif et les participants d'une dépense regardent les membres qu'elle concerne. `expensesInvolving()` donne
les dépenses qu'un membre a payées ou partage, et `Expense::receiptFor()` ne donne le justificatif qu'à eux. La
bibliothèque ne tient aucun utilisateur : l'application décide qui est quel membre.

## Un lien sans compte

Un groupe peut s'ouvrir à qui détient un lien, comme le fait Spliit :

```php
use Phil\ExpenseSplit\SecretLink;

$link = SecretLink::issue();
$link->token;    // 43 characters of base64url, for the address, shown once
$link->digest(); // its SHA-256, stored beside the group

SecretLink::fromToken($tokenFromTheAddress)->matches($storedDigest); // compared in constant time
```

`fromToken()` refuse un jeton qu'`issue()` n'aurait pas pu donner. Une base de données qui fuit ne contient que des
empreintes, qui n'ouvrent aucun groupe.

## Le stockage

`GroupJson` écrit un groupe en JSON, pour une colonne JSON ou un export que ses membres téléchargent, et le relit
strictement : une clé inconnue, un mauvais type ou une règle enfreinte est refusé avec sa place, comme
`expenses[2].split.weights[1]`.

```php
use Phil\ExpenseSplit\Format\GroupJson;

$json = GroupJson::encode($group);
$group = GroupJson::decode($json);
```

Les montants sont des décimaux dans leur devise, les jours s'écrivent `YYYY-MM-DD` et les moments en UTC à la seconde.
Un groupe rangé de plus de 8 Mio ou imbriqué plus profondément que sa forme est refusé avant d'être lu.
