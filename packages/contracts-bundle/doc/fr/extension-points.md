<!-- phil-dev source-sha256=a9ead2f1c239f24b36a4df4bb43b2e78add21d53f2913ecace3ec77567130946 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Stocker les contrats ailleurs qu'avec Doctrine | Implémentez `Phil\ContractsBundle\Domain\Contract\ContractRepository`, et déclarez les services du bundle avec lui |
| Envoyer à chaque signataire son lien | Écoutez `SignatureRequested`, dont le `token` est la seule copie lisible du secret du lien : envoyez-le, sans jamais le journaliser ni le stocker |
| Agir sur la vie d'un contrat — une facture, un accès, un rappel de renouveler | Écoutez `ContractSent`, `SignatureRecorded`, `ContractCompleted`, `ContractDeclined`, `ContractExpired`, `ContractTerminated`, `ContractRenewed` et `ContractEnding` |
| Imprimer le contrat | Rendez `Contract::$document`, suivi du `toText()` du certificat, avec phil/paged-media pour un PDF par exemple |
| Répondre aux demandes d'accès | Installez phil/privacy-bundle ; le bundle étiquette son exportateur `phil_privacy.exporter` |
