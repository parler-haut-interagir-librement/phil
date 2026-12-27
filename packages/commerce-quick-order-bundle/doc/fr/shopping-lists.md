<!-- phil-dev source-sha256=84470ca1399496bef8ab88834a9e519aade48caad7d80293e77dbc9f17dedbf4 -->
# Listes d'achat

`ShoppingLists` garde des listes nommées de ce qu'il faut acheter, et `QuickOrder` les charge dans le panier.

## Propriétaires

Une liste appartient à un **propriétaire** : l'identifiant stable d'un client, ou d'un compte que ses acheteurs
partagent — jamais une adresse courriel. Chaque opération nomme la liste par son identifiant **et** son propriétaire :
la liste d'un autre propriétaire répond comme une liste absente, avec le même message. Une liste n'est jamais choisie
par son nom, que deux listes peuvent partager.

## Limites

- Un propriétaire garde au plus `max_lists` listes, 100 par défaut.
- Une liste contient au plus 500 lignes, de 1 à 9 999 unités chacune.
- Un nom compte de 1 à 255 caractères sur une ligne.
- Une ligne est un article sans valeurs d'options : celui qui en demande est ajouté depuis sa page.

## Faire une liste

```php
$list = $lists->create($owner, 'December purchases', $now);
$created = $lists->fromCart($cart, $owner, 'Saved cart', $now);
$created = $lists->fromOrder($pastOrder, $customerId, $owner, 'Order 1042 again', $now);
$created = $lists->fromPreview($preview, $owner, 'Pasted', $now);
```

`CreatedList` donne la liste et ce qu'elle a laissé de côté : les lignes avec des valeurs d'options, les lignes après
la 500e, et pour un aperçu les codes qui n'ont pas été résolus. Une commande passée doit être passée ou annulée et
appartenir au client qui demande. Une ligne de plus de 9 999 unités en garde 9 999.

## Changer une liste

```php
$lists->rename($id, $owner, 'January purchases', $now);
$lists->set($id, $owner, $reference, 4, $now);
$lists->removeLine($id, $owner, $reference, $now);
$copy = $lists->duplicate($id, $owner, 'January again', $now);
$lists->remove($id, $owner);
```

Une ligne garde sa référence même une fois que le catalogue la retire : le chargement la signale comme `Unknown`, pour
que l'acheteur voie quoi remplacer.

Chaque liste porte une version. Deux acheteurs d'un même compte qui enregistrent la même liste en même temps ne
perdent jamais un changement en silence : le second enregistrement est refusé avec `QuickOrderRefused`, et l'acheteur
relit la liste.

## Copier des lignes entre listes

```php
$copied = $lists->copy($clubSuggestions, $decemberPurchases, $owner, [$french, $english, $expansion], $cart, $now);
```

Chaque `CopiedLine` dit le sort d'une ligne :

| Résultat | Ce qu'il veut dire |
|---|---|
| `Added` | La ligne a été ajoutée à la destination, avec les unités de la source. |
| `AlreadyPresent` | La destination la contient déjà ; ses unités sont laissées telles quelles. |
| `NotFound` | La source ne la contient pas, ou le catalogue ne la vend plus, ou pas à cet acheteur. |
| `ListFull` | La destination contient déjà 500 lignes. |

La source est laissée telle quelle, pour que l'acheteur puisse remplacer ce que le catalogue a retiré.

Le panier dit qui demande, par son client et son groupe de clients : un produit dont la vente est [réservée à
d'autres](quick-order.md#produits-réservés) est `NotFound`, même quand la destination le contient, pour que rien ne le
distingue d'un produit qui n'existe pas. Le panier lui-même n'est pas changé.

## Charger une liste dans le panier

```php
$preview = $quickOrder->previewList($list, $cart, PasteMode::SetTo);
$applied = $quickOrder->load($list, $cart, PasteMode::SetTo, $now);
```

L'aperçu montre, ligne par ligne, les unités que le panier contient et celles qu'il contiendrait : les collisions avec
ce que le panier contient déjà se voient avant que rien ne change. Les autres lignes du panier ne sont jamais
touchées. Le chargement vérifie chaque ligne contre le catalogue tel qu'il est maintenant, comme un
[collage](quick-order.md).
