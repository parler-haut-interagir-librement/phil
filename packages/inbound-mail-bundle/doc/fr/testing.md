<!-- phil-dev source-sha256=1caa1647813f5e6e3514eeb192acee4f67c50bb72a396fa9c03b1a71a7a88c32 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données, sans serveur de courrier et sans
réseau. Elle couvre les adresses, les routes, la lecture d'`Authentication-Results` et le verdict pour chaque
alignement, les adresses de réponse, le texte de la réponse en anglais et en français, le tri du récepteur dans chacune
de ses issues, les magasins en mémoire et de fichiers sous un même contrat, le scelleur KeyManagement, les deux
commandes de console, la boîte IMAP face à un serveur scénarisé, les analyseurs du relais, de Postmark, de Mailgun et de
SES avec leurs signatures, le consommateur, la liste des suffixes publics, l'objet de fil, `HelpdeskReplies` sur
phil/helpdesk-bundle en SQLite, et la configuration du bundle jusqu'à un conteneur
compilé qui reçoit un message. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

Quatre cibles de fuzzing, lancées par `phil-dev fuzz`, donnent des entrées hostiles aux analyseurs :
`authentication-results`, dont les résultats restent bien formés et bornés, `reply-extractor`, dont la réponse est
toujours le texte ou son début, `thread-subject`, dont l'objet reste en UTF-8 aux espaces réduites, et
`public-suffix-list`, dont les suffixes et les domaines organisationnels terminent toujours le domaine.

## Tester un traitement

Construisez le récepteur avec le magasin en mémoire, une `MockClock` et le traitement, puis recevez un message brut :

```php
use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Phil\InboundMailBundle\Application\ScreeningPolicy;
use Phil\InboundMailBundle\Domain\Routing\Route;
use Phil\InboundMailBundle\Domain\Routing\Router;
use Phil\InboundMailBundle\Infrastructure\Memory\InMemoryRawMessageStore;
use Phil\MimeReader\MimeReader;
use Phil\UploadScan\FakeScanner;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ServiceLocator;

$receiver = new InboundMailReceiver(
    new MimeReader(),
    new InMemoryRawMessageStore(),
    new Router([new Route('support', 'support@example.org', 'support')]),
    new ScreeningPolicy(['mx.example.org']),
    new ServiceLocator(['support' => static fn () => $handler]),
    new MockClock(),
    1_048_576,
    new FakeScanner(),
);

$receipt = $receiver->receive("From: ada@example.net\r\nAuthentication-Results: mx.example.org; dmarc=pass header.from=example.net\r\n\r\nHello", ['support@example.org']);
```

`FakeScanner` de phil/upload-scan trouve la chaîne de test EICAR, pour qu'un test puisse envoyer une pièce jointe
infectée.
