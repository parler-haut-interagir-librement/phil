<!-- phil-dev source-sha256=77f6b277fa2ff952d7b7e1a0847c09d63e694958a5e3011aca31af673dfa5085 -->
# Reçus, notes de ligne, codes QR et étiquettes de remise

## Une note sur une ligne

Le caissier écrit une note libre sur une ligne du panier — « emballer en cadeau », « pour Marie » — et le reçu
l'imprime sous la ligne. Une note tient sur une ligne d'au plus 64 caractères, deux lignes du rouleau le plus étroit ;
elle ne change aucun prix, à la différence des options que déclare le catalogue, que le noyau valorise.

```php
$lineNotes->write($order, SellableReference::of('product', 'GAME'), 'Gift wrap');
$lineNotes->write($order, SellableReference::of('product', 'GAME'), '');   // removes it
$lineNotes->of($order);   // ['product:GAME' => 'Gift wrap'], the notes of the lines the cart still holds
```

Une note s'écrit sur un panier seulement, sur une ligne qu'il tient ; une ligne retirée depuis garde sa note hors du
reçu.

## Le paiement par code QR

En convention, le terminal peut n'avoir aucun réseau : le client paie sur son téléphone, par une passerelle en ligne
du noyau. La caisse commence le paiement et montre sa page en code QR ; la notification du processeur le règle, par le
webhook du noyau, et la session le compte une fois capturé.

```php
$qr = $qrPayments->present($order, $session, 'stripe_checkout', $clock->now());   // all that is left to pay, or a part
// Show $qr->url as a QR code: phil/qr-code draws one.

// Polled by the till, or on the core's event:
if ($qrPayments->settle($qr->payment, $session, $clock->now())) {
    // counted in the session, with the processor's reference as its approval
}
```

Seuls les moyens de `qr_payment_methods` sont montrés, aucun par défaut. Une passerelle qui ne donne aucune page à
ouvrir, seulement un secret pour un script de la page, voit son paiement abandonné aussitôt et `present()` lève
`PosRefused`. `settle()` répond faux tant que le processeur n'a pas capturé le paiement, et le compte une fois :
redemandé, il ne compte rien de plus. Un paiement que le client a laissé tomber revient au noyau à abandonner, comme
tout autre.

## Les étiquettes de remise

Une étiquette collée sur un article — une boîte abîmée, un dernier exemplaire — porte un code-barres qui applique une
remise connue quand le lecteur le lit. L'application déclare ses étiquettes par code-barres, chacune avec un montant en
moins, en unités mineures de la devise de la commande, ou une part, en points de base, et un motif :

```yaml
phil_commerce_pos:
    discount_labels:
        DMG-20: { share: 2000, reason: 'Damaged box' }
        LAST-5: { amount: 500, reason: 'Last copy' }
```

Le lecteur tape le code, que la caisse transmet :

```php
$label = $discountLabels->apply($order, $scanned, 'cashier-7', $lastItemScanned);   // null when it is no label
```

Une étiquette est la remise manuelle du noyau, accordée par le caissier qui l'a lue avec le motif de l'étiquette, sur
la ligne donnée — l'article où l'étiquette est collée — ou sur tout le panier. Un code qui n'est pas une étiquette
n'applique rien et revient `null`, pour que la caisse le cherche comme un produit. La même étiquette lue deux fois sur
une ligne est refusée ; sur une autre ligne, elle s'applique de nouveau. Le retour qu'un lecteur clavier envoie après
le code est ignoré. Le noyau a besoin de son `ManualDiscountProcessor` parmi ses processeurs de commande.

## Le reçu thermique

`ThermalReceipt` imprime une vente de caisse en texte brut pour une imprimante thermique : 32 caractères par ligne sur
un rouleau de 58 mm, 48 sur un de 80 mm.

```php
$text = $thermalReceipt->text($order, $sale, ReceiptWidth::Narrow, ['Gnome Games', '2026-12-12 10:00'], $tender);
```

```text
          Gnome Games
        2026-12-12 10:00
Order A-1
--------------------------------
Les aventuriers du rail — 124.95
édition anniversaire
Product GAME               84.00
  2 x 42.00
  Damaged box             -16.80
  * Gift wrap
--------------------------------
Subtotal                  192.15
Tip                         5.00
GST                         9.61
QST                        19.16
Total CAD                 225.92
--------------------------------
cash                      225.92
Rounding                   -0.02
Tendered                  300.00
Change                     74.10
```

- **Un montant n'est jamais coupé** : une longue description se poursuit sur les lignes suivantes, et le montant reste
  sur sa première ligne, sur l'une et l'autre largeur. Un mot plus large que la place qui reste est coupé.
- **Chaque article** montre son sous-total, la quantité et le prix unitaire au-delà d'un, ses options et ses remises,
  et sa note.
- **La commande** montre le sous-total, ce qui s'ajoute sur aucune ligne — le pourboire, la livraison —, les taxes
  ajoutées, additionnées par libellé, le total, et après lui les taxes que les prix comprennent.
- **Les paiements** sont ceux que la session a comptés pour la commande ; avec le `CashTender` qui vient d'être pris,
  le reçu ajoute l'arrondi des espèces, ce qui a été remis et la monnaie. Un reçu réimprimé n'a pas de remise
  d'espèces.
- **« Vous économisez »** le termine quand la vente a économisé sur des prix barrés.

Les lignes d'en-tête sont celles de l'application — le nom du magasin, son adresse, la date dans son fuseau —,
centrées. Les mots et le séparateur décimal sont ceux de `receipt`, dans la langue du magasin. Le texte est en Unicode :
l'application l'encode pour la table de caractères de son imprimante, ESC/POS ou une autre, l'envoie, et vérifie les
accents sur chaque modèle avec un reçu témoin — « Échange », « reçu », « Noël ». Chaque caractère de contrôle d'un
texte, nom de produit ou libellé, s'imprime comme une espace : un ESC ou un GS atteindrait sinon l'imprimante comme une
commande, pour ouvrir le tiroir-caisse ou couper le rouleau.
