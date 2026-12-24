<!-- phil-dev source-sha256=be7b45f3c3fa2823148b79e84c075733f4257308f76c732e2598bf8de177f642 -->
# Installation

```sh
composer require phil/live-chat
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-filter`, `ext-mbstring` et `ext-sodium`,
et `phil/conversation-bundle`, dont le service `Conversations` porte les messages. Installez et configurez d'abord le
bundle, comme le dit son propre guide d'installation : son service de gestion des clés, les blocages entre membres,
ses tables et ses routes.

## Construire le service

`LiveChat` prend le `Conversations` du bundle, un magasin et une horloge PSR-20 ; le reste est facultatif.

```php
use Phil\LiveChat\LiveChat;
use Phil\LiveChat\LiveChatLimits;

$chat = new LiveChat(
    $conversations,                 // Phil\ConversationBundle\Application\Conversations
    $store,                         // Contract\LiveChatStoreInterface
    $clock,                         // Psr\Clock\ClockInterface
    availability: $openingHours,    // Contract\AvailabilityInterface, AlwaysAvailable by default
    offline: $helpdeskHandoff,      // Contract\OfflineHandoffInterface, KeepInQueue by default
    mailer: $transcriptMailer,      // Contract\TranscriptMailerInterface, none by default
    events: $dispatcher,            // Psr\EventDispatcher\EventDispatcherInterface, none by default
    limits: new LiveChatLimits(queueSize: 50),
);
```

Dans une application Symfony, déclarez-le comme service et laissez l'injection automatique passer le `Conversations` du
bundle :

```yaml
# config/services.yaml
services:
    Phil\LiveChat\Contract\LiveChatStoreInterface: '@App\LiveChat\DoctrineLiveChatStore'
    Phil\LiveChat\HelpdeskHandoff:
        arguments:
            $queue: 'support'
    Phil\LiveChat\LiveChat:
        arguments:
            $availability: '@App\LiveChat\StaffHours'
            $offline: '@Phil\LiveChat\HelpdeskHandoff'
            $mailer: '@App\LiveChat\TranscriptMailer'
```

`InMemoryLiveChatStore` garde les clavardages aussi longtemps que l'objet : il sert aux tests et aux scripts. Une
application les garde dans sa base de données, comme le décrivent les [Points d'extension](extension-points.md).
