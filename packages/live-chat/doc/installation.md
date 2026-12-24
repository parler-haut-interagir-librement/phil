# Installation

```sh
composer require phil/live-chat
```

The package needs PHP 8.5 or later with `ext-filter`, `ext-mbstring` and `ext-sodium`, and
`phil/conversation-bundle`, whose `Conversations` service carries the messages. Install and configure the bundle
first, as its own installation guide says: its key management service, the blocks between members, its tables and its routes.

## Building the service

`LiveChat` takes the bundle's `Conversations`, a store and a PSR-20 clock; the rest is optional.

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

In a Symfony application, declare it as a service and let autowiring pass the bundle's `Conversations`:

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

`InMemoryLiveChatStore` keeps the chats as long as the object: it is for tests and scripts. An application keeps them
in its database, as [Extension points](extension-points.md) describes.
