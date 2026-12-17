<!-- phil-dev source-sha256=9024df6bb3378000c6b51f2a60063b382337596cc0bcb3272811d10c84a6a2bf -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder la programmation ailleurs | Implémentez `Phil\ConventionBundle\Domain\Contract\ProgrammeStore` et faites-en l'alias de votre service ; suivez l'ordre de ses listes et faites de `transactional()` une seule unité |
| Prendre les verrous dans votre magasin | Réglez `lock_factory` sur le service d'une `LockFactory` dont tous les serveurs partagent le magasin |
| Dater les inscriptions avec votre horloge | Réglez `clock` sur le service d'une horloge PSR-20 |
| Nommer les meneurs dans l'export frab | Implémentez `Domain\Contract\PublicNames` et réglez `public_names` à votre service |
| Rembourser une place payée libérée | Écoutez `Domain\Event\PaidSeatReleased` et accordez le remboursement dans `phil/commerce-bundle` |
| Prévenir les joueurs d'une table quittée | Écoutez `Domain\Event\GameMasterWithdrew` |
| Importer d'une autre plateforme | Construisez un `Application\Import\ImportedProgramme` — une source au préfixe de votre plateforme pour chaque séance — et donnez-le à `ProgrammeImport::import()` |
| Remplir vous-même les événements du calendrier | Appelez `ProgrammeCalendar::draftOf()`, complétez le brouillon et programmez-le avec le `Calendar` du calendrier |

Les tests des deux magasins partagent un seul contrat, `tests/Unit/Infrastructure/ProgrammeStoreContract.php` : un
magasin à vous peut le passer.
