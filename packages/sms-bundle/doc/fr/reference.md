<!-- phil-dev source-sha256=c69210de22ab6d7c03fa34bc82a6a678c40f3325869ed4519ab8bf18319e57fe -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\SmsBundle\PhilSmsBundle` | Le bundle : sa configuration `phil_sms` et ses services. |
| `Application\SmsSender` | Envoie un texto après ses vérifications ; `preview()` compte ses segments. Un service public. |
| `Application\SmsReceiver` | Lit un texto reçu : son mot-clé, le consentement, la réponse, l'événement. Un service public. |
| `Application\Consents` | Le consentement de chaque numéro et sa preuve : `optOut()`, `optIn()`, `isOptedOut()`, `history()`, `key()`. Un service public. |
| `Domain\Segments` | Compte l'alphabet, les unités et les segments d'un texto. |
| `Domain\SegmentCount` | Ce que rend `Segments::count()` : `encoding`, `units`, `segments`, `ucs2Triggers`, `isUcs2BecauseOfOneCharacter()`. |
| `Domain\Encoding` | GSM-7 ou UCS-2, avec la taille d'un segment seul et d'un segment concaténé. |
| `Domain\Keyword` | STOP, START ou HELP ; `fromMessage()` en lit un dans un message entier. |
| `Domain\InboundSms` | Un texto reçu : expéditeur, corps, instant, le numéro auquel il a été envoyé, l'identifiant du fournisseur. |
| `Domain\ConsentRecord` | Un changement de consentement gardé en preuve. |
| `Domain\ConsentStatus` | A consenti ou s'est désabonné. |
| `Domain\ConsentSource` | Un mot-clé, un rapport du fournisseur, ou l'application. |
| `Domain\DeliveryStatus` | Livré, échoué ou cliqué. |
| `Domain\Contract\ConsentStoreInterface` | Là où sont gardés les changements de consentement. |
| `Domain\Event\SmsSent`, `SmsReceived`, `RecipientOptedOut`, `RecipientOptedIn`, `DeliveryReported` | Les événements. |
| `Domain\Exception\SmsExceptionInterface` | Chaque exception du paquet : `InvalidSms`, `NumberRefused`, `RecipientOptedOut`. |
| `Infrastructure\Memory\InMemoryConsentStore` | Les changements en mémoire, remis à zéro entre les requêtes ; le magasin par défaut. |
| `Infrastructure\RemoteEvent\SmsEventConsumer` | Lit les rapports SMS d'un webhook ; un service, `phil_sms.remote_event_consumer.<nom>`, par nom configuré. |

Les espaces de noms ci-dessus sont sous `Phil\SmsBundle\`.
