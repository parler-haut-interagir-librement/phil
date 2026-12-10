<!-- phil-dev source-sha256=239de78e02b50b6a3abce76a0e9b81b349741f3011d25dc756a91fc5d8358f6d -->
# Installation

```sh
composer require phil/abandoned-cart-bundle
```

Le paquet demande PHP 8.5 ou plus avec `ext-filter` et `ext-mbstring`, `phil/commerce-bundle`, Doctrine DBAL et ORM,
et les composants Config, Console et DependencyInjection de Symfony.

## Le bundle

Symfony Flex inscrit le bundle et copie `config/packages/phil_abandoned_cart.yaml`, éteint jusqu'à ce que l'expéditeur
et la façon d'envoyer les rappels soient donnés. Sans Flex, activez le bundle vous-même. Configurez-le ensuite :

```php
// config/bundles.php
return [
    Phil\AbandonedCartBundle\PhilAbandonedCartBundle::class => ['all' => true],
];
```

```yaml
# config/packages/phil_abandoned_cart.yaml
phil_abandoned_cart:
    sender:
        name: Dice Shop
        mailing_address: 1 Main Street, Montréal QC H2X 1Y4
        contact: https://shop.example/contact
    delay_minutes: 600
    window_days: 7
    reopen_hours: 48
    retention_days: 90
    consent_proof_years: 3
    lock_factory: lock.factory
```

| Clé | Par défaut | Rôle |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle |
| `store` | `doctrine` | Où sont gardés les paniers surveillés et les consentements : `doctrine`, ou `memory` pour les tests |
| `connection` | `default` | La connexion Doctrine DBAL des tables |
| `sender.name`, `sender.mailing_address`, `sender.contact` | aucune, obligatoires | Qui envoie les rappels : le nom sous lequel le commerce fait affaire, son adresse postale, et un numéro de téléphone, une adresse courriel ou une adresse web pour le joindre |
| `delay_minutes`, `window_days`, `reopen_hours`, `retention_days` | 600, 7, 48, 90 | La `ReminderPolicy`, choix par défaut du paquet — voir [Rappels](reminders.md#les-délais-par-défaut) |
| `consent_proof_years` | 3 | Combien d'années l'historique des consentements d'une adresse est gardé après son retrait, de 3 à 10 — voir [Demandes sur les renseignements personnels](privacy.md#leffacement) |
| `lock_factory` | `lock.factory` | L'identifiant de service de la `LockFactory` où le balayage prend son verrou ; son magasin doit être partagé par chaque hôte qui balaie |
| `privacy.enabled` | `true` | Répond aux demandes d'accès et d'effacement de `phil/privacy-bundle`, quand il est installé — voir [Demandes sur les renseignements personnels](privacy.md) |
| `notifications.enabled` | `false` | Envoie les rappels par le canal courriel de `phil/notifications-bundle` — voir [Envoi](sending.md) |
| `notifications.reopen_route`, `notifications.unsubscribe_route` | aucune, obligatoires une fois activé | Les routes des deux liens, chacune prenant le paramètre `token` |
| `notifications.channel` | `email` | `email`, ou `email/<transport>` pour un transport Mailer à lui |
| `notifications.locale` | `null` | La langue des rappels d'un panier surveillé sans langue ; celle du traducteur quand `null` |

L'identité de l'expéditeur est celle que la LCAP exige de tout message commercial ; le bundle refuse de démarrer sans
elle.

Les rappels partent par le canal courriel de `phil/notifications-bundle` une fois `notifications` activé :

```yaml
phil_abandoned_cart:
    notifications:
        enabled: true
        reopen_route: shop_cart_reopen
        unsubscribe_route: shop_cart_unsubscribe
```

Sinon, l'application fournit un service à elle, le `Application\Port\ReminderSender` qui écrit et envoie le message —
voir [Envoi](sending.md) :

```yaml
# config/services.yaml
services:
    Phil\AbandonedCartBundle\Application\Port\ReminderSender: '@App\Cart\MailedReminderSender'
```

Le bundle enregistre alors :

| Service | Rôle |
|---|---|
| `Application\AbandonedCarts` | Le service, public |
| `Application\ReminderConsents` | Les consentements, public |
| `Application\OrderEndListener` | Écoute `OrderPurchased` et `OrderCancelled` |
| `phil:abandoned-cart:sweep` | Rappelle une fois chaque panier resté intact au-delà du délai ; échoue quand un rappel n'a pas pu partir, réussit sans rien faire pendant qu'un autre balayage tourne |
| `phil:abandoned-cart:purge` | Efface les paniers surveillés devenus inutiles, puis les historiques de consentement au-delà de la prescription |
| `Infrastructure\Doctrine\AbandonedCartSchemaListener` | Ajoute les tables au schéma de la connexion |
| `Infrastructure\Notifications\NotificationsReminderSender` | Avec `notifications` : le `ReminderSender` |
| `Infrastructure\Privacy\AbandonedCartPrivacy` | Avec `phil/privacy-bundle` : le module `abandoned_cart` de ses demandes |

Planifiez les deux commandes, le balayage aux quelques minutes, la purge une fois par jour. Le balayage prend son propre
verrou, `phil_abandoned_cart.sweep`, à la `LockFactory` de `lock_factory` : un balayage lancé pendant qu'un autre tourne
ne fait rien, et la planification n'a pas besoin de verrou à elle. Le magasin de cette fabrique doit être partagé par
chaque hôte qui balaie, une base de données ou Redis plutôt que `flock` dès qu'il y en a plus d'un :

```yaml
# config/packages/lock.yaml
framework:
    lock: '%env(LOCK_DSN)%'
```

```php
#[AsSchedule]
final readonly class CartSchedule implements ScheduleProviderInterface
{
    public function getSchedule(): Schedule
    {
        return new Schedule()
            ->add(RecurringMessage::every('10 minutes', new RunCommandMessage('phil:abandoned-cart:sweep')))
            ->add(RecurringMessage::every('1 day', new RunCommandMessage('phil:abandoned-cart:purge')));
    }
}
```

## Les tables

`doctrine:migrations:diff` écrit la migration des deux tables du paquet, qu'`AbandonedCartSchemaListener` ajoute au
schéma de sa connexion. Sans le bundle, `Infrastructure\Doctrine\AbandonedCartTables::configure()` les ajoute à un
schéma :

```php
$schema = AbandonedCartTables::configure($schema, $connection->getDatabasePlatform());
```

| Table | Contient |
|---|---|
| `phil_abandoned_cart_watches` | Une ligne par panier surveillé : le numéro de commande, l'adresse, le dernier changement, la langue du client, et une fois rappelé, le SHA-256 du jeton de chaque lien et son échéance, puis pourquoi la surveillance a pris fin |
| `phil_abandoned_cart_consents` | Une ligne par changement de consentement, jamais modifiée : l'adresse, donné ou retiré, quand, d'où, et son libellé |

Les dates sont gardées en texte UTC à la microseconde. Sur MySQL et MariaDB, les colonnes de texte prennent
`utf8mb4_bin`, pour que les adresses se comparent octet par octet.

Un panier est enregistré en une seule instruction sur PostgreSQL, SQLite, MySQL et MariaDB — `INSERT … ON CONFLICT DO
UPDATE` ou `ON DUPLICATE KEY UPDATE` —, pour que deux requêtes qui surveillent le même panier en même temps
n'interrompent jamais la transaction où elles tournent, comme le fait une insertion ratée sur PostgreSQL. Un
enregistrement ne reprend jamais ce qu'un autre processus a gardé avant lui : le rappel et l'adresse où il est parti, la
fin de la surveillance, une activité plus récente. Ailleurs, la ligne est mise à jour, ou insérée, puis mise à jour de
nouveau quand un autre processus l'a insérée entre-temps.

## Sans le bundle

```php
$consents = new ReminderConsents(new DbalConsentLedger($connection));
$carts = new AbandonedCarts(
    new DbalWatchedCarts($connection),
    $orderRepository,
    $consents,
    $reminderSender,
    new SenderIdentity('Dice Shop', '1 Main Street, Montréal QC H2X 1Y4', 'https://shop.example/contact'),
    new ReminderPolicy(delayMinutes: 600, windowDays: 7, reopenHours: 48, retentionDays: 90),
);

$dispatcher->addListener(OrderPurchased::class, $listener = new OrderEndListener($carts));
$dispatcher->addListener(OrderCancelled::class, $listener);
```

Validez après chaque appel, comme pour les services de `phil/commerce-bundle`.
