<!-- phil-dev source-sha256=ea2026455f88644e30866c10a634142cefdd98ab563356ad780c37d47ad51dd7 -->
# Commande rapide

`QuickOrder` remplit un panier à partir de beaucoup de lignes d'un coup. Chaque opération se fait en deux temps : un
aperçu, qui n'écrit rien, puis une application, qui recherche tout de nouveau et change le panier par l'`OrderModifier`
du noyau. L'application valide le panier ensuite.

Chaque opération refuse une commande qui n'est plus un panier, avec `QuickOrderRefused`.

## Coller

Un collage contient une ligne par article vendable : `code` ou `code quantité`.

- Le code et la quantité sont séparés par une **tabulation**, un **point-virgule**, une **virgule** ou des
  **espaces**, cherchés dans cet ordre sur chaque ligne, pour que les colonnes d'un tableur l'emportent sur les espaces
  qu'une cellule peut contenir.
- Un code compte de 1 à 128 caractères ASCII visibles ; un code seul demande **une unité**, comme une lecture.
- Une quantité est un nombre entier d'unités de 1 à 9 999 ; les zéros de tête et un signe plus sont lus.
- Les cellules vides de fin sont laissées ; les lignes vides sont sautées mais gardent la numérotation, et une marque
  d'ordre des octets au début est ignorée.
- Un collage plus long que `max_bytes`, ou qui a plus de lignes non vides que `max_lines`, est refusé en entier avant
  que rien ne soit lu.

```php
$preview = $quickOrder->preview($cart, "DICE-D20\t3\n9780306406157\nsku;quantity", PasteMode::SetTo);
```

## L'aperçu

Chaque `QuickOrderLine` garde le numéro de la ligne dans le texte, son code, la quantité demandée, et un statut :

| Statut | Ce qu'il veut dire |
|---|---|
| `Resolved` | Un seul article répond, le canal du panier le vend, et le panier peut contenir les unités. |
| `Ambiguous` | Plusieurs articles répondent : `candidates` les énumère, pour que l'acheteur en choisisse un. |
| `Unknown` | Rien ne répond au code, le catalogue ne le vend plus, ou sa vente est réservée à d'autres. |
| `Unavailable` | L'article existe mais le canal du panier ne le vend pas maintenant. |
| `QuantityRefused` | La quantité n'est pas de 1 à 9 999 unités, ou le panier en contiendrait plus de 9 999, ou plus qu'une commande ne peut en contenir de cet article, ou une quantité qu'une règle de la boutique refuse. |
| `Unreadable` | La ligne n'est ni `code` ni `code quantité` ; son texte n'est pas gardé, seulement son numéro. |
| `NeedsOptions` | L'article prend des valeurs d'options : l'acheteur l'ajoute depuis sa page. |

Une ligne résolue donne aussi la `description` de l'article, les unités que le panier contient (`inCart`) et celles
qu'il contiendrait (`resulting`). **Les lignes d'un même article comptent ensemble** : un code et le code-barres d'un
même produit sur deux lignes montrent le total que le panier contiendrait.

Un article vendu en certaines quantités seulement, par une règle de `phil/commerce-wholesale-bundle` ou de l'application,
les donne sur chacune de ses lignes, résolue ou refusée : `minimum`, `maximum` et `step`, le pas entre deux quantités
permises, compté depuis le minimum. Chacun est `null` quand il ne limite rien. `maximum` est aussi le plus d'unités
qu'une commande peut contenir de l'article, quand ce nombre est plus bas. Une ligne qui laisserait une autre quantité
dans le panier est `QuantityRefused` dès l'aperçu : la page peut dire « de 6 à 60, par 6 » avant tout ajout.

Une application dont le `UnitPriceResolver` refuse des quantités les annonce en implémentant `AllowedQuantities` du
noyau, ou `SmallestQuantity` pour un minimum seul.

`PasteMode` dit ce qu'une quantité fait à la ligne du panier :

- `SetTo` : le panier contient la quantité demandée. Coller deux fois la même liste laisse le panier comme le premier
  collage l'a laissé.
- `Add` : la quantité s'ajoute à ce que le panier contient.

## Appliquer

```php
$applied = $quickOrder->apply($cart, $pasted, PasteMode::SetTo, $now, [$line->key => 'product:GAME-EN']);
```

Le collage est lu et recherché de nouveau : l'aperçu n'est jamais renvoyé par l'acheteur. `$choices` donne la valeur du
candidat choisi pour un code ambigu, selon la `$key` qu'avait sa `QuickOrderLine` dans l'aperçu ; une valeur qui n'est
pas l'un des candidats de la ligne la laisse ambiguë.

La clé suit le code et la quantité de la ligne, pas son numéro : nommez le champ du formulaire d'après elle, et un
collage que l'acheteur modifie après avoir choisi garde les choix des lignes qui n'ont pas changé. Une ligne modifiée, ou
dont la jumelle a été ajoutée ou enlevée, redevient ambiguë.

Chaque `AppliedLine` donne le résultat de la ligne — `Added`, `Changed`, `Unchanged` ou `Refused` —, son statut,
l'article et les unités que le panier en contient maintenant. Les prix sont ceux que donnent les résolveurs du noyau :
un collage nomme quoi acheter et combien, jamais ce que ça coûte. Un article retiré ou plus vendu entre l'aperçu et
l'application, ou qui demande des valeurs d'options, est refusé avec son statut, et les autres lignes passent.

Une quantité que l'aperçu refuse est refusée ici aussi, avec les mêmes `minimum`, `maximum` et `step`. Une règle
qu'aucun service n'a annoncée à l'aperçu se découvre à l'application de la ligne : son statut est alors
`QuantityRefused` aussi, et `messages` contient ce que dit la règle, traduit. Une ligne refusée garde les unités demandées dans `asked`, pour remplir
de nouveau le formulaire avec ce que l'acheteur a saisi.

## Lire un code

```php
$line = $quickOrder->scan($cart, $readCode, $now);
```

Une lecture ajoute une unité de ce qui répond à un code, comme un lecteur de codes-barres le tape à la caisse ou à
l'entrepôt. Le texte lu est rogné ; un texte qui contient une espace, une tabulation ou plus de 128 caractères est
`Unreadable`.

## Les codes

La recherche du catalogue, `CatalogCodeLookup`, essaie dans cet ordre :

1. le code comme SKU d'un produit, tel que tapé, puis en majuscules ;
2. le code comme GTIN (8, 12, 13 ou 14 chiffres, espaces et traits d'union ignorés) ou comme ISBN-10 ou ISBN-13, par
   le `GtinIndex` : le `DbalGtinIndex` du catalogue, ou celui de l'application.

Un SKU l'emporte sur un GTIN, pour qu'un SKU fait de chiffres ne soit jamais lu comme un code-barres. Un GTIN imprimé
sur plusieurs produits est ambigu. Une application qui vend autre chose donne son propre `CodeLookup`.

## Produits réservés

Un produit dont la vente est réservée à d'autres — par sa propre audience, celle de sa famille ou de sa sous-famille —
reçoit exactement la réponse d'un code inconnu : le même statut, aucun candidat, aucune description. Ni un collage, ni
une lecture, ni une liste d'achat, ni une commande passée ne disent qu'il existe. La recherche passe aussi par-dessus :
son SKU ne cache jamais le produit que trouve une autre lecture du code, et de plusieurs produits imprimés avec un même
GTIN, seuls les autres sont candidats.

L'acheteur est celui du panier : son client et son groupe de clients, comme quand le catalogue revoit le panier. Donnez
les deux au panier avant le premier aperçu, avec `Order::assignCustomer()` et `OrderModifier::changeAudience()` ; un
panier sans eux est celui d'un invité. Un produit annoncé à tous mais vendu à quelques-uns est aussi `Unknown` pour les
autres : sa page en dit plus.

## Acheter de nouveau une commande passée

```php
$preview = $quickOrder->previewReorder($pastOrder, $customerId, $cart, PasteMode::Add);
$applied = $quickOrder->reorder($pastOrder, $customerId, $cart, PasteMode::Add, $now);
```

La commande doit être passée ou annulée, et son client doit être celui qui demande ; sinon `QuickOrderRefused` dit la
même chose quelle que soit la raison, pour qu'un numéro de commande deviné n'apprenne rien. Chaque ligne est vérifiée
contre le catalogue tel qu'il est maintenant, au prix du jour ; une ligne avec des valeurs d'options est
`NeedsOptions`, puisque ses options ont pu changer. Pour garder la commande pour plus tard, faites-en une
[liste d'achat](shopping-lists.md).
