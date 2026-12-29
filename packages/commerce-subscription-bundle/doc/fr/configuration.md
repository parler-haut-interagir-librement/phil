<!-- phil-dev source-sha256=0bb0b8f38d3d48b49b5e599b2ca965645866188ceebb5e9899abfa3f891e7793 -->
# Configuration

L'alias de l'extension est `phil_commerce_subscription`.

```yaml
# config/packages/phil_commerce_subscription.yaml
phil_commerce_subscription:
    payment_attempts: 3             # the default
    abandon_pending_after_days: 7   # the default
    unpaid_after_days: 7            # the default
    end_past_due_after_days: 30     # the default
    immediate_downgrades: false     # the default
    gift_redeem_within_days: 365    # the default
    price_increases:
        minimum_notice_days: 30     # the default
        maximum_notice_days: 90     # the default
        refusal_days: 30            # the default
    delivery_addresses:
        retention_days: 90          # the default
        phone_required_methods: []  # the default
        purge_batch: 500            # the default
        schedule:
            enabled: true           # the default, with symfony/scheduler
            frequency: '1 day'      # the default
        lock_factory: lock.factory  # the default; null for none
```

| Clé | Type | Valeur par défaut | Effet |
|---|---|---|---|
| `payment_attempts` | entier, de 1 à 10 | `3` | Combien de paiements échoués d'un renouvellement mettent fin à un abonnement ; jusque-là, ou pendant `end_past_due_after_days`, il reste en souffrance, avec accès |
| `abandon_pending_after_days` | entier, de 1 à 365 | `7` | Combien de jours un abonnement dont la première période n'a jamais été payée reste en attente avant que `sweep()` y mette fin |
| `unpaid_after_days` | entier, de 1 à 60 | `7` | Combien de jours un renouvellement ou un changement de palier attend son paiement avant que `sweep()` le compte comme échoué : le renouvellement passe en souffrance, le changement est abandonné ; voir [Une commande laissée sans paiement](subscriptions.md#une-commande-laissée-sans-paiement) |
| `end_past_due_after_days` | entier, de 1 à 365 | `30` | Combien de jours un abonnement reste en souffrance avant que `sweep()` y mette fin, quel que soit le nombre de tentatives qui restent |
| `immediate_downgrades` | booléen | `false` | Si `changeNow()` vers un palier inférieur prend effet sur-le-champ, au prorata, plutôt qu'au renouvellement suivant |
| `gift_redeem_within_days` | entier, de 1 à 3650 | `365` | Combien de jours le code d'un cadeau payé permet de l'échanger |
| `price_increases.minimum_notice_days` | entier, de 0 à 365 | `30` | Combien de jours au moins séparent l'avis d'une hausse de prix du moment où elle s'applique ; voir [Hausses de prix](price-increases.md) |
| `price_increases.maximum_notice_days` | entier, de 0 à 365, pas moins que le minimum | `90` | Combien de jours au plus une hausse de prix est annoncée d'avance |
| `price_increases.refusal_days` | entier, de 0 à 365 | `30` | Combien de jours après son entrée en vigueur l'abonné peut encore refuser une hausse de prix |
| `delivery_addresses.retention_days` | entier, de 1 à 3650 | `90` | Combien de jours après le dernier envoi une adresse de livraison est effacée : à la fin de l'abonnement pour la sienne, au départ de l'envoi pour une copie |
| `delivery_addresses.phone_required_methods` | liste de chaînes | `[]` | Les modes de livraison dont le transporteur demande un numéro de téléphone ; tout autre mode n'en garde aucun |
| `delivery_addresses.purge_batch` | entier, de 1 à 10000 | `500` | Combien d'adresses et de copies chaque lot d'une purge efface |
| `delivery_addresses.schedule.enabled` | booléen | `true` | Si la purge récurrente est planifiée, avec `symfony/scheduler` |
| `delivery_addresses.schedule.frequency` | chaîne | `'1 day'` | À quelle fréquence la purge s'exécute, comme `RecurringMessage::every()` la lit |
| `delivery_addresses.lock_factory` | identifiant de service ou `null` | `'lock.factory'` | Le `LockFactory` sous lequel s'exécute la commande, quand le service existe ; `null` pour aucun. La planification prend son verrou de `scheduler.schedules` |

## Ce que le module enregistre

| Service | Rôle |
|---|---|
| `Application\OfferSellables` | Vend au noyau les offres en vente sous le type de référence `offer`, la période suivante d'un abonnement sous `subscription`, et les périodes d'un cadeau sous `gift` ; étiqueté par l'autoconfiguration du noyau |
| `Application\ProrationOrderProcessor` | Calcule au prorata les lignes `subscription:<id>` ; étiqueté `phil_commerce.order_processor` après les options et les promotions, avant les taxes |
| `Application\Subscriptions` (public) | Abonne, commande, enregistre les paiements, annule, change de palier au renouvellement ou sur-le-champ, balaie ; informe `FeatureAccess` de chaque changement |
| `Application\Gifts` (public) | Achète, commande, paie, annule et échange les cadeaux |
| `Application\PriceIncreases` (public) | Annonce une hausse de prix, liste les abonnés à qui un avis est dû, note les avis envoyés et les refus ; avise `FeatureAccess` d'un refus |
| `Application\Seats` (public) | Attribue et libère les places de l'abonnement d'une organisation |
| `Application\FeatureAccess` (public, étiqueté `kernel.reset`) | Les fonctionnalités qu'un abonné peut utiliser, lues une seule fois par abonné jusqu'à un changement ou une remise à zéro ; reçoit l'`OrganizationMembership` de l'application quand elle en déclare un, et l'horloge `clock` du conteneur pour les étapes de relance |
| `Application\DeliveryAddresses` (public) | Les adresses de livraison des abonnements et leurs copies dans chaque commande, leur effacement et leur purge ; donné à `Subscriptions`, qui fige l'adresse de chaque commande qu'il passe |
| `Application\ConfiguredPhoneRequirement`, avec l'alias `PhoneRequirement` | Les modes de livraison de `phone_required_methods` |
| `Application\Handler\PurgeDeliveryAddressesHandler` | Traite `PurgeDeliveryAddresses`, étiqueté `messenger.message_handler`, à l'heure de l'horloge `clock` du conteneur |
| `Infrastructure\Console\PurgeDeliveryAddressesCommand` | `phil:commerce-subscription:purge-addresses`, avec `symfony/console` |
| `Infrastructure\Scheduler\DeliveryAddressSchedule` | La planification `phil_commerce_subscription_addresses`, avec `symfony/scheduler`, avec un état par `scheduler.schedules` |
| `Infrastructure\Privacy\DeliveryAddressPrivacy` | Étiqueté `phil_privacy.exporter` et `phil_privacy.eraser`, avec `phil/privacy-bundle` enregistré |
| `Infrastructure\BenefitDeliverables\SubscriberAddresses`, avec l'alias `DeliveryAddressProvider` | Les adresses des exports d'envoi, avec `phil/benefit-deliverables` installé |
| `Infrastructure\Doctrine\DoctrineOfferRepository`, avec l'alias (public) `OfferRepository` | Avec DoctrineBundle seulement |
| `Infrastructure\Doctrine\DoctrineSubscriptionRepository`, avec l'alias (public) `SubscriptionRepository` | Avec DoctrineBundle seulement |
| `Infrastructure\Doctrine\DoctrineGiftRepository`, avec l'alias (public) `GiftRepository` | Avec DoctrineBundle seulement |
| `Infrastructure\Doctrine\DoctrineSeatRepository`, avec l'alias (public) `SeatRepository` | Avec DoctrineBundle seulement |
| `Infrastructure\Doctrine\DoctrineDeliveryAddressRepository`, avec l'alias (public) `DeliveryAddressRepository` | Avec DoctrineBundle seulement |
| `Infrastructure\Doctrine\DoctrinePriceIncreaseRepository`, avec l'alias (public) `PriceIncreaseRepository` | Avec DoctrineBundle seulement |

Avec DoctrineBundle, le module ajoute en tête la correspondance par attributs de `Domain\Model`. Générez une migration
pour les tables `phil_commerce_subscription_offer`, `phil_commerce_subscription`, `phil_commerce_subscription_gift`,
`phil_commerce_subscription_seat` et `phil_commerce_subscription_order_address`. Les colonnes `delivery_address`,
`last_shipped_at` et `unpaid_since` de `phil_commerce_subscription`, et celles d'une [hausse de prix](price-increases.md#stockage),
acceptent `NULL` ou ont une valeur par défaut : la migration qui les ajoute à une table existante laisse donc ses
rangées telles quelles. Sans DoctrineBundle, chaque service lit un dépôt : l'application les déclare elle-même, avec ses
propres adaptateurs.
