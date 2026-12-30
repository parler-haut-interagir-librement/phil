<!-- phil-dev source-sha256=f6d249d0e868856d99b94312800de652e10a3aa305ccfc7e8b83131ec6c7b639 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\SmsBundle\PhilSmsBundle` | Le bundle : sa configuration `phil_sms` et ses services. |
| `Application\SmsSender` | Envoie un texto après ses vérifications ; `preview()` compte ses segments, ses paramètres en place. Un service public. |
| `Application\SmsReceiver` | Lit un texto reçu : son mot-clé, le consentement, la réponse, l'événement. Un service public. |
| `Application\Consents` | Le consentement de chaque numéro et sa preuve : `optOut()`, `optIn()`, `isOptedOut()`, `history()`, `key()`. Un service public. |
| `Application\Contract\SubjectPhones` | Les numéros d'une personne, pour ses demandes d'accès et d'effacement ; l'application l'implémente. |
| `Domain\Segments` | Compte l'alphabet, les unités et les segments d'un texto. |
| `Domain\SegmentCount` | Ce que rend `Segments::count()` : `encoding`, `units`, `segments`, `ucs2Triggers`, `isUcs2BecauseOfOneCharacter()`. |
| `Domain\Encoding` | GSM-7 ou UCS-2, avec la taille d'un segment seul et d'un segment concaténé. |
| `Domain\Keyword` | STOP, START ou HELP ; `fromMessage()` en lit un dans un message entier. |
| `Domain\InboundSms` | Un texto reçu : expéditeur, corps, instant, le numéro auquel il a été envoyé, l'identifiant du fournisseur. |
| `Domain\ConsentRecord` | Un changement de consentement gardé en preuve. |
| `Domain\ConsentStatus` | A consenti ou s'est désabonné. |
| `Domain\ConsentSource` | Un mot-clé, un rapport du fournisseur, l'application, ou une demande d'effacement. |
| `Domain\DeliveryStatus` | Livré, échoué ou cliqué. |
| `Domain\Contract\ConsentStoreInterface` | Là où sont gardés les changements de consentement. |
| `Domain\Event\SmsSent`, `SmsReceived`, `RecipientOptedOut`, `RecipientOptedIn`, `DeliveryReported` | Les événements. |
| `Domain\Exception\SmsExceptionInterface` | Chaque exception du paquet : `InvalidSms`, `NumberRefused`, `RecipientOptedOut`, `UnreadableConsentRecord`. |
| `Infrastructure\Doctrine\DbalConsentStore` | Les changements dans la table `phil_sms_consent`, par DBAL ; le magasin de `consent_connection`. |
| `Infrastructure\Doctrine\ConsentTable` | La table des changements, pour une migration. |
| `Infrastructure\Doctrine\ConsentSchemaListener` | Ajoute la table au schéma que l'ORM génère pour la connexion. |
| `Infrastructure\Memory\InMemoryConsentStore` | Les changements en mémoire, remis à zéro entre les requêtes ; le magasin par défaut hors production. |
| `Infrastructure\Privacy\SmsPrivacy` | Avec `phil/privacy-bundle` : le module `sms` de ses demandes. |
| `Infrastructure\Privacy\SubjectIsPhone` | Le `SubjectPhones` par défaut : l'identifiant de la demande est le numéro, en E.164. |
| `Infrastructure\RemoteEvent\SmsEventConsumer` | Lit les rapports SMS d'un webhook ; un service, `phil_sms.remote_event_consumer.<nom>`, par nom configuré. |

Les espaces de noms ci-dessus sont sous `Phil\SmsBundle\`.
