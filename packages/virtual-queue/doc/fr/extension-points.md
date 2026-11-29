<!-- phil-dev source-sha256=3767b2153efb40f51e93d3ecb1f9519c99165cd4485b2d8a98341a3d87dbff39 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Stocker une file dans une colonne, un cache ou un fichier | Employer `LineCodec`, et enregistrer par-dessus la `version()` chargée |
| Stocker les billets dans ses propres rangées | Construire des `Ticket` depuis ses rangées et appeler `Line::restore()` |
| Dire aux visiteurs qu'ils sont appelés ou que leur tour approche | Distribuer les identifiants que retournent `callNext()`, `call()` et `dueReminders()`, puis `markReminded()` |
| Formuler les refus | Traduire chaque valeur de `Refusal` |
| Afficher un écran d'appel | Lire `withStatus(TicketStatus::Called)` |
| Suivre un billet sans compte | Employer `TicketCode::generate()` comme identifiant et `TicketCode::normalize()` sur ce que tapent les visiteurs |
| Faire tourner la fenêtre de retour | Appeler `expire()` avant chaque appel, ou selon un horaire |
| Changer l'estimation du rythme | Régler `throughputWindow`, `minSamples` et `serviceSeconds` |

## Ce qui est stable

- Les valeurs de `TicketStatus`, `Refusal` et `EstimateBasis`, propres aux colonnes de base de données et aux clés de
  traduction.
- La forme JSON de la version 1 de `LineCodec` : une forme ultérieure prend une autre version.
- L'ordre des appels : par numéro, les groupes d'abord, un groupe plus grand jamais dépassé sauf quand les places sont
  comblées.

## Exceptions

Chaque exception implémente `Exception\VirtualQueueExceptionInterface` :

- `Exception\InvalidPolicy` : un réglage hors de sa plage ;
- `Exception\JoinRefused` : un groupe que la file ne peut pas prendre, avec sa `reason` ;
- `Exception\InvalidInput` : un identifiant que la file ne tient pas ou ne peut pas accepter, un appel sans places, un
  billet dont les heures ne concordent pas, une file reconstruite à partir de billets qui ne vont pas avec sa
  politique ;
- `Exception\InvalidTransition` : une étape que le billet ou la file ne peut pas franchir, avec le `status` du billet
  quand il y en a un ;
- `Exception\InvalidEncoding` : une file stockée que le codec refuse.
