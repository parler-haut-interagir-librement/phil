<!-- phil-dev source-sha256=efd994d946f5a26ba3655698329fb0de46609edd62e24e998d814f9bddef8369 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les coupons ailleurs | Implémentez `Domain\Contract\CouponStore` et pointez l'alias vers votre service ; son `claim()` doit compter un usage en une seule étape atomique, comme `DbalCouponStore` le fait d'un seul `UPDATE` conditionnel |
| Émettre le coupon de la prochaine commande à partir de vos commandes | Appelez `Application\NextOrderCoupons::issue()` depuis l'écouteur de vos commandes confirmées |
| Formuler un refus autrement | Redéfinissez les clés `coupon.refused.*` du domaine de traduction `phil_coupons` dans les traductions de l'application |
| Tirer les codes d'un autre générateur | Construisez `Application\Batches` avec votre propre `Random\Randomizer` ; gardez un moteur cryptographiquement sûr hors des tests |
