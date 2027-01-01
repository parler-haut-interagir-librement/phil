<!-- phil-dev source-sha256=7fc1b0a5798997ccec250aa5cb01dd30d65766e2648489fb243378d5ed963ed2 -->
# Coupons

## Les offres

Une offre est le rabais, gardé à part des codes qui le donnent. Son identifiant compte jusqu'à 64 lettres minuscules,
chiffres, `_`, `.` ou `-`, et une offre ne change jamais une fois définie : un autre rabais est une autre offre.

| Offre | Ce qu'elle donne |
|---|---|
| `Offer::percentage('members', 15, ['membership'])` | 15 % sur les articles qu'elle couvre, arrondi au cent inférieur |
| `Offer::amount('five-off', $fiveDollars, ['donation'])` | Un montant fixe sur les articles qu'elle couvre, jamais plus que leur total, dans sa devise seulement |
| `Offer::unlock('sponsors', ['ticket:sponsor'])` | Aucun rabais : les références des articles cachés que les codes débloquent, que l'application montre alors |

Les **portées** d'une offre nomment les articles qu'elle couvre, par les références de l'application : `ticket` couvre
`ticket` et chaque `ticket:…`, `membership:family` couvre `membership:family` et ce qui suit son deux-points ; aucune
portée couvre tous les articles. Une référence compte jusqu'à 128 lettres minuscules, chiffres, `_`, `.`, `:` ou `-`.

```php
$coupons->define(Offer::percentage('members', 15, ['membership', 'ticket']));
```

## Les codes et leurs conditions

Un code compte de 4 à 32 lettres majuscules et chiffres. Ce qu'une personne tape est lu avec indulgence : minuscules,
espaces, tabulations et traits d'union sont acceptés et laissés de côté, pour que `spring-26`, `SPRING 26` et
`SPRING26` trouvent le même coupon. `Code::grouped()` le récrit en groupes, `SPRI-NG26`, plus facile à lire à voix
haute.

```php
$coupons->create('BENEVOLES-2026', 'members', new Terms(
    maxUses: 50,                                   // purchases, all customers together
    customer: null,                                // or the stable identifier of the only customer allowed
    firstPurchaseOnly: false,
    startsAt: new DateTimeImmutable('2026-12-01'),
    endsAt: new DateTimeImmutable('2027-01-01'),   // excluded
    budget: Money::of(50_000, Currency::of('CAD')),// discount, all uses together
    label: 'Volunteers',
    oncePerCustomer: true,                         // each customer once
));
```

Un code **une fois par client** reste public — imprimé sur un dépliant, affiché sur une page — mais chaque client
l'utilise une fois. Un invité ne se distingue pas d'un autre, alors le code lui demande de se connecter. Un usage rendu
par `release()` permet au client d'utiliser le code de nouveau.

Un code n'est jamais pris deux fois, même une fois retiré : `Coupons::archive()` lui fait refuser tout achat et le
garde, pour qu'un vieux dépliant ne donne jamais une nouvelle offre.

## La vérification

Pendant que le client paie, `Coupons::check()` dit ce qu'un code donne à l'achat. L'achat nomme ses articles, dans une
seule devise, qui paie — `null` pour un invité — et s'il s'agit de son premier achat, ce que l'application sait :

```php
$purchase = new Purchase(Currency::of('CAD'), [
    new Item('ticket:gala', Money::of(8_000, Currency::of('CAD'))),
    new Item('donation', Money::of(2_000, Currency::of('CAD'))),
], customer: $customerId, firstPurchase: false);

$result = $coupons->check($typed, $purchase);

if ($result instanceof Refusal) {
    $message = $translator->trans($result->translationKey(), [], 'phil_coupons');
} else {
    // $result->discount, $result->unlocks, $result->coupon, $result->offer
}
```

Les conditions sont vérifiées d'abord, dans cet ordre, puis les usages du client, puis l'offre :

| Refus | Quand |
|---|---|
| `Unknown` | Aucun coupon n'a ce code, ou le texte tapé ne peut pas en être un |
| `Archived` | Le coupon a été retiré |
| `NotYetValid` | Avant `startsAt` |
| `Expired` | À partir de `endsAt` |
| `Exhausted` | `maxUses` achats l'ont utilisé |
| `OtherCustomer` | Il a été donné à un autre client, ou l'achat n'en a aucun |
| `SignInRequired` | Il vaut une fois par client, et l'achat n'a pas de client |
| `FirstPurchaseOnly` | Il vaut pour un premier achat seulement |
| `AlreadyUsed` | Il vaut une fois par client, et le client l'a déjà utilisé |
| `NotApplicable` | L'offre ne couvre rien dans l'achat, son montant ou le budget est dans une autre devise, ou l'offre n'existe plus |
| `BudgetSpent` | Le budget a donné tout son rabais |

Un budget plafonne le rabais : un code à qui il reste 3 dollars de budget donne 3 dollars, quoi que donnerait son
offre.

## Les usages

Un usage est compté **une fois la commande passée**, jamais à la vérification : un panier abandonné n'utilise rien.

```php
// once the order is placed
$redemption = $coupons->redeem($typed, $orderNumber, $purchase);   // ->discount is the discount to apply

// when the order is cancelled
$coupons->release($orderNumber);
```

`redeem()` vérifie le code de nouveau, puis compte l'usage et son rabais en une seule étape atomique : un seul `UPDATE`
conditionnel, qui ne compte rien si le code a été retiré, a atteint sa limite ou dépasserait son budget depuis sa
vérification. Un code une fois par client prend aussi une ligne de son client, dont la clé primaire en refuse une
seconde, même à deux commandes du même client passées en même temps. Il lance alors `CouponRefused`, avec le motif lu de
nouveau : `Exhausted` ou `BudgetSpent` quand une autre commande a pris le dernier usage ou le reste du budget entre les
deux, `AlreadyUsed` quand c'était celle du client. La même commande et le même code ne sont comptés qu'une fois : un
second appel rend l'usage déjà compté. `release()` rend chaque usage que la commande a compté, et le code peut servir de
nouveau.

## Les lots

```php
$batch = $batches->generate('members', 500, new CodeFormat(prefix: 'GALA', length: 8), new Terms(maxUses: 1, label: 'Gala 2026'));
```

```sh
bin/console phil:coupons:generate members 500 --prefix=GALA --length=8 --max-uses=1 --ends-at=2027-01-01T00:00:00-05:00 --label="Gala 2026" > codes.txt
```

La commande écrit les codes un par ligne sur la sortie standard, et combien de codes le format permet sur la sortie
d'erreur. `--max-uses=0` ne fixe aucune limite.

L'alphabet par défaut, `CodeFormat::DICTATION_ALPHABET`, écarte 0 et O, 1, I et L, 2 et Z, 5 et S, 8 et B : il reste 25
caractères, et 8 d'entre eux permettent environ 150 milliards de codes. `CodeFormat::capacity()` dit combien, avant une
impression. Un lot compte de 1 à 10 000 codes et jamais plus du centième de la capacité : au-delà, on pourrait trouver
un code en en essayant d'autres. Chaque code est tiré au hasard, par un générateur cryptographiquement sûr, et tiré de
nouveau quand il est pris ; dix tirages pris de suite arrêtent le lot.

## Les liens

Un lien comme `https://example.com/donate?coupon=SPRING-26` garde le code dans la session du visiteur ; le code survit
à la connexion, puisque Symfony déplace les valeurs de la session dans la nouvelle session. Le paiement le lit,
l'applique, puis l'oublie :

```php
$code = $pendingCoupon->get();      // ?Code
// ... check it against the purchase
$pendingCoupon->forget();
```

Le lien ne vérifie jamais le code : un texte qui ne peut pas en être un est ignoré, et l'existence du code comme ce
qu'il donne sont vérifiés à l'achat.

## Les imports

Les codes choisis ailleurs — imprimés par un partenaire, vendus par une billetterie — viennent dans un fichier CSV :
une première ligne de noms de colonnes, puis une ligne par code. `code` est la seule colonne exigée ; `max_uses`,
`customer`, `first_purchase_only`, `once_per_customer`, `starts_at`, `ends_at` et `label` règlent ses conditions, une
cellule vide ne fixant aucune limite. Une date porte son décalage, `2026-12-31T23:59:59-05:00` ou
`2027-01-01T04:59:59Z` ; un oui ou un non s'écrit `1` ou `0`, `true` ou `false`.

```csv
code,max_uses,ends_at,label
PARTNER-A-2026,100,2027-01-01T00:00:00-05:00,Partner A
PARTNER-B-2026,50,,Partner B
```

```sh
bin/console phil:coupons:import members codes.csv --dry-run
bin/console phil:coupons:import members codes.csv --delimiter=";" --label="Import of December"
```

Chaque ligne est vérifiée avant qu'aucun code ne soit ajouté, et une seule ligne refusée n'en ajoute aucun : l'erreur
nomme chaque ligne refusée par son numéro, la première ligne étant la 1, vingt au plus. Un code présent deux fois dans
le fichier, ou déjà gardé, est refusé. Un import compte de 1 à 10 000 codes. `--delimiter` prend `,`, `;` — qu'écrivent
les tableurs en français — ou `\t` ; une marque d'ordre des octets est permise, et le fichier est lu en UTF-8. `--label`
étiquette les lignes qui n'en ont pas, pour retrouver l'import. `Application\Imports` fait de même à partir de lignes
que l'application lit elle-même.

## Les codes envoyés à une liste

`Distributions::distribute()` remet un code à chaque personne d'une liste — les membres d'un club, les bénévoles d'un
événement — et le lui envoie :

```php
$distributions->distribute('volunteers-2026', 'members', $memberIds, new Terms(maxUses: 1, label: 'Volunteers'));
```

```sh
bin/console phil:coupons:send volunteers-2026 members recipients.txt --max-uses=1 --ends-at=2027-01-01T00:00:00-05:00
```

Les destinataires sont les identifiants stables des membres de l'application : jusqu'à 128 lettres, chiffres, `_`,
`.`, `:` et `-`, un par ligne dans le fichier de la commande. Chaque code ne sert qu'à son destinataire, sauf avec
`--shared` (`personal: false`). La commande n'affiche jamais les codes.

Une campagne est nommée une fois, par jusqu'à 64 lettres minuscules, chiffres, `.`, `_` et `-`, et le code de chaque
personne est gardé sous son nom. Son envoi est noté à part de son tirage : une campagne envoyée de nouveau, après un
échec par exemple, ne tire que les codes qui manquent et n'envoie que ceux qui ne l'ont pas encore été. `--resend`
(`resend: true`) envoie de nouveau les mêmes codes à tout le monde. Un processus arrêté juste après un envoi, avant de
le noter, envoie ce seul code une deuxième fois.

Une campagne ne tire pas plus de codes qu'un lot de son format peut en contenir. Chaque
destinataire est vérifié avant qu'aucun code ne soit tiré.

Avec `phil/notifications-bundle` inscrit, les codes sont envoyés comme notifications du type `phil_coupons.code`, que
le bundle déclare — sur le site et par courriel, jamais laissées à un résumé — et sur les canaux que chaque
destinataire a choisis. La notification désigne le coupon par son code, écrit au moment où elle est montrée ou
envoyée, avec un lien vers `notifications.route` où le code est appliqué ; un code retiré depuis ne montre aucun
libellé. Son titre et son corps sont les clés `phil_coupons.code.title` et `phil_coupons.code.body` du domaine
`phil_notifications`, en anglais et en français, avec le code comme `%subject%`. Le même code n'est notifié qu'une fois
à la même personne dans la fenêtre des doublons. Un autre `sender` envoie les codes à la façon de l'application.

## Le coupon de la prochaine commande

Avec `phil/commerce-bundle` installé et `next_order.offer` réglé, le bundle écoute `OrderPurchased`, l'événement d'une
commande payée en entier : il émet le coupon de la prochaine commande du client et, avec un expéditeur, le lui envoie.
L'écouteur s'exécute pendant que le paiement est appliqué : un coupon qui ne peut pas être émis ou envoyé est consigné
comme avertissement, et ne fait jamais échouer le paiement. Le coupon d'un invité est émis sans être envoyé : le reçu
le montre en appelant de nouveau `NextOrderCoupons::issue()`, qui rend le coupon déjà émis.

```php
$coupon = $nextOrder->issue($orderNumber, $customerId);   // the same coupon at each call for this order
```

Le coupon donne `next_order.offer`, une fois, au même client, pendant `next_order.valid_days` jours. Appelé de nouveau
pour la même commande, l'émetteur rend le coupon déjà émis, pour qu'une application qui l'appelle aussi depuis son
propre écouteur n'en émette jamais deux. Le coupon d'un invité, `customer: null`, peut servir à quiconque le détient.
Sans offre configurée, `issue()` rend `null`.
