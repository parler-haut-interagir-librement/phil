<!-- phil-dev source-sha256=fd0184bd7e3d1ffff2e2f8d988eb52ecc57f6b0eae3fe0ef0430de40a7b92b63 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les coupons ailleurs | Implémentez `Domain\Contract\CouponStore` et pointez l'alias vers votre service ; son `claim()` doit compter un usage en une seule étape atomique, comme `DbalCouponStore` le fait d'un seul `UPDATE` conditionnel |
| Garder ailleurs les codes envoyés | Implémentez `Domain\Contract\CouponDeliveries` et pointez l'alias vers votre service |
| Émettre le coupon de la prochaine commande à partir de vos commandes | Appelez `Application\NextOrderCoupons::issue()` depuis l'écouteur de vos commandes confirmées ; avec `phil/commerce-bundle`, le bundle écoute déjà `OrderPurchased` |
| Envoyer les codes à votre façon | Implémentez `Application\Contract\CouponSender`, en lançant `CouponNotSent` quand il ne le peut pas, et nommez son service dans `sender` |
| Formuler autrement le code notifié | Redéfinissez les clés `phil_coupons.code.title` et `.body` du domaine `phil_notifications` |
| Formuler un refus autrement | Redéfinissez les clés `coupon.refused.*` du domaine de traduction `phil_coupons` dans les traductions de l'application |
| Tirer les codes d'un autre générateur | Construisez `Application\Batches` avec votre propre `Random\Randomizer` ; gardez un moteur cryptographiquement sûr hors des tests |
