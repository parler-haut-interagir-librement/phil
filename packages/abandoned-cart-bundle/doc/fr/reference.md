<!-- phil-dev source-sha256=b804de6ea64c231cdc8ed7cd822b5775ea38185c232674ca15b0f7716bc97c6c -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `PhilAbandonedCartBundle` | Le bundle : configuration `phil_abandoned_cart`, services, écouteur et commandes. |
| `Application\AbandonedCarts` | Le service : `watch()`, `end()`, `sweep()`, `reopen()`, `unsubscribe()`, `purge()`, `purgeConsents()`. |
| `Application\ReminderConsents` | Consentement exprès donné et retiré, `allows()`, `history()`, `forgetWithdrawnBefore()`. |
| `Application\OrderEndListener` | Arrête la surveillance d'un panier sur `OrderPurchased` et `OrderCancelled`. |
| `Application\Port\ReminderSender` | Écrit et envoie un rappel ; celui de l'application, ou celui de `phil/notifications-bundle`. |
| `Application\Port\SubjectAddresses` | Les adresses de la personne d'une demande d'accès ou d'effacement. |
| `Domain\WatchedCart` | Un panier surveillé pour son unique rappel : adresse, dernier changement, langue, rappel, hachés et échéances des liens, fin. |
| `Domain\WatchEnd` | Pourquoi une surveillance a pris fin : `Purchased`, `Cancelled`, `NotACart`, `Emptied`, `ConsentWithdrawn`, `Stale`. |
| `Domain\Reminder` | Ce dont l'expéditeur se sert pour écrire : numéro de commande, adresse, les deux jetons et leurs échéances, identité de l'expéditeur, langue. |
| `Domain\ReminderPolicy` | Le délai, la fenêtre, la durée du lien de retour, la conservation, et combien de temps la preuve du consentement survit à son retrait. |
| `Domain\SenderIdentity` | Le nom, l'adresse postale et le moyen de joindre que montre chaque rappel. |
| `Domain\SweepResult` | Les paniers qu'un balayage a envoyés, manqués et terminés, ou `busy()` quand un autre balayage tenait le verrou. |
| `Domain\CustomerLanguage` | La langue que le client a choisie pour le panier, une locale comme `fr_CA`. |
| `Domain\EmailAddress` | Une adresse de 254 octets au plus, son domaine en minuscules : la clé de son consentement. |
| `Domain\Consent\ConsentRecord` | Un changement de consentement, avec son libellé. |
| `Domain\Consent\ConsentSource` | D'où il vient : `Checkout`, `Preferences`, `Unsubscribe`, `Application`, `Erasure`. |
| `Domain\Contract\WatchedCarts` | Garde les paniers surveillés. |
| `Domain\Contract\ConsentLedger` | Garde les changements de consentement. |
| `Domain\Exception\AbandonedCartExceptionInterface` | Chaque exception du paquet. |
| `Domain\Exception\InvalidAbandonedCart` | Une adresse, une langue, un enregistrement de consentement, une politique ou une identité d'expéditeur refusés. |
| `Domain\Exception\ReminderNotSent` | Ce que lance un expéditeur quand un rappel n'a pas pu partir. |
| `Infrastructure\Console\SweepCommand` | `phil:abandoned-cart:sweep`. |
| `Infrastructure\Console\PurgeCommand` | `phil:abandoned-cart:purge`. |
| `Infrastructure\Doctrine\AbandonedCartTables` | Ajoute les deux tables à un schéma. |
| `Infrastructure\Doctrine\AbandonedCartSchemaListener` | Les ajoute au schéma que l'ORM génère pour leur connexion. |
| `Infrastructure\Doctrine\DbalWatchedCarts` | Les paniers surveillés par Doctrine DBAL. |
| `Infrastructure\Doctrine\DbalConsentLedger` | Le registre des consentements par Doctrine DBAL. |
| `Infrastructure\Memory\InMemoryWatchedCarts` | Les paniers surveillés en mémoire, vidés par `reset()`. |
| `Infrastructure\Memory\InMemoryConsentLedger` | Le registre des consentements en mémoire, vidé par `reset()`. |
| `Infrastructure\Notifications\NotificationsReminderSender` | Le `ReminderSender` sur le canal courriel de `phil/notifications-bundle`. |
| `Infrastructure\Privacy\AbandonedCartPrivacy` | Le module `abandoned_cart` des demandes d'accès et d'effacement de `phil/privacy-bundle`. |
| `Infrastructure\Privacy\SubjectIsAddress` | Le `SubjectAddresses` par défaut : l'identifiant est l'adresse. |
