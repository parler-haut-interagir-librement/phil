<!-- phil-dev source-sha256=05a1899ef4f74c71b21529e549d776670f2d537df8ab005d69baf3e00f703b26 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Décrire les produits en vente | Implémenter `Phil\DigitalDownloads\Contract\Catalog` et nommer votre service dans `catalog` |
| Donner l'adresse de l'acheteur d'une commande | Implémenter `Application\Port\Recipients` et nommer votre service dans `commerce.recipients` |
| Garder les droits ailleurs | Implémenter `Phil\DigitalDownloads\Contract\EntitlementStore` et en faire un alias de votre service |
| Garder les demandes de produits gratuits ailleurs | Implémenter `Phil\DigitalDownloads\Contract\ClaimStore` et en faire un alias de votre service |
| Lire les fichiers depuis un stockage objet | Implémenter `Phil\DigitalDownloads\Contract\FileReader` et nommer votre service dans `pages.reader` |
| Changer les pages ou les courriels | Remplacer les gabarits dans `templates/bundles/PhilDigitalDownloadsBundle/`, ou nommer votre mise en page dans `pages.layout` |
| Donner un produit gratuitement, ou le vendre | Régler `free` sur le `Product` que rend votre catalogue |
| Marquer les PDF d'un produit, ou non, contre le défaut | Régler `watermark` sur le `Product` : les produits gratuits sont marqués par défaut, les produits vendus non |
| Accorder, révoquer, émettre une page, signer un lien ou livrer | Appeler le service public `Phil\DigitalDownloads\Downloads` |
| Révoquer sur un remboursement partiel | Écouter `OrderRefunded` vous-même et appeler `Downloads::revokeOrder()` |

## Le pont avec le commerce

`CommercePurchases` écoute trois événements de `phil/commerce-bundle` :

| Événement | Ce qu'il fait |
|---|---|
| `OrderPurchased` | Accorde chaque produit des lignes de téléchargement de la commande à l'adresse que donne `Recipients`, une fois quelle que soit sa quantité. Un paiement notifié deux fois accorde une fois. |
| `OrderRefunded` | Révoque tous les droits de la commande une fois que ses remboursements rendent tous ses paiements capturés, un litige perdu comptant pour le paiement entier. Un remboursement partiel ne révoque rien. |
| `OrderCancelled` | Révoque tous les droits de la commande ; une commande annulée sans paiement n'en a aucun. |

Un remboursement est annoncé dès qu'il est exécuté, parfois avant que la notification du processeur n'augmente le
montant remboursé du paiement : le pont compte les remboursements exécutés d'un paiement, ou son montant remboursé
quand il est plus grand.

Le pont s'exécute pendant que le paiement est appliqué. Une ligne dont le catalogue n'a pas le produit, ou une adresse
qui n'en est pas une, est journalisée comme erreur par le service `logger` et les autres lignes sont accordées : une
exception déferait le paiement. Une commande sans adresse n'accorde rien, et est journalisée aussi.

```php
use Phil\DigitalDownloadsBundle\Application\Port\Recipients;
use Phil\DigitalDownloadsBundle\Application\Recipient;

final readonly class OrderRecipients implements Recipients
{
    public function __construct(private Checkouts $checkouts)
    {
    }

    public function of(string $order, ?string $customer): ?Recipient
    {
        $checkout = $this->checkouts->ofOrder($order);

        return null === $checkout ? null : new Recipient($checkout->email, $checkout->fullName);
    }
}
```
