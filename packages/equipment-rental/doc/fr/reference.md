<!-- phil-dev source-sha256=144923d347ba5a5100842b0325eacdade33207238e4ba304fba229ba7f821c2b -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `RentalShop` | Comment on loue : le fuseau horaire, les heures du comptoir, les règles, les retenues, les jours facturés |
| `DayCount` | Comment se comptent les jours facturés : jours du calendrier, ou tranches de 24 heures entamées |
| `EquipmentCatalog` | Ajoute les équipements, les lots et les accessoires ; met des pièces de côté |
| `RentalAvailability` | Ce qui est libre, la prochaine période, les occupations et le calendrier |
| `RentalDesk` | Retient, réserve, confirme, change, annule et oublie les locations ; réserve les accessoires d'une réservation |
| `RentalCounter` | Prépare, remet, reprend, radie, liste les locations en retard |
| `RentalDeposits` | Retient, libère et règle les dépôts |
| `Equipment` | Des articles de la réserve offerts sous un même nom, avec leurs conditions |
| `Kit` | Des équipements loués ensemble |
| `Accessory` | Un équipement qui accompagne une ressource réservée ailleurs |
| `LateFee` | Ce que coûte une pièce en retard |
| `RentalLine`, `Selection` | Tant de pièces d'un équipement ; ce que quelqu'un veut louer |
| `Rental` | Une location : sa période, ses lignes, ses pièces, son état |
| `RentedLine` | Une ligne d'une location avec les conditions de sa réservation |
| `RentalStatus` | Retenue, confirmée, sortie, revenue, annulée ou expirée |
| `PickedPiece`, `HandedPiece` | Une pièce choisie au comptoir ; une pièce partie |
| `CountedPiece`, `ReturnedPiece` | Une pièce comptée au retour ; une pièce qui a fini sa location |
| `PieceCondition` | Bonne, abîmée ou perdue |
| `Evidence` | Une note et des photos d'une pièce |
| `Settlement` | Ce que coûte une location revenue, et ce que son dépôt en paie |
| `RentalDecision`, `RentalRefusal` | Si une location peut être réservée, et chaque raison d'un refus |
| `QuantityAnswer` | Les pièces libres et la prochaine période pour une quantité |
| `Occupation`, `OccupationKind` | Une période où des pièces ne sont pas libres, et pourquoi |
| `EquipmentDay` | Un équipement pour un jour du calendrier |
| `PreparationLine` | Ce qu'il faut réunir pour une location, et où |
| `Rule\CounterHours` | Une location commence et finit quand le comptoir est ouvert |
| `Contract\Equipments`, `Contract\Kits`, `Contract\Accessories`, `Contract\Rentals` | Les ports des magasins |
| `Contract\DepositHolder` | Le port du fournisseur de paiement |
| `Memory\InMemoryEquipments`, `Memory\InMemoryKits`, `Memory\InMemoryAccessories`, `Memory\InMemoryRentals` | Les magasins en mémoire, remis à zéro entre les requêtes |
| `Event\RentalHeld`, `Event\RentalConfirmed`, `Event\RentalExpired` | Une retenue, une réservation, une retenue dépassée |
| `Event\RentalRescheduled`, `Event\RentalCancelled` | Un changement, une annulation |
| `Event\RentalHandedOver`, `Event\PiecesReturned`, `Event\RentalSettled` | Une remise, un retour, un règlement |
| `Exception\RentalException` | Chaque exception propre à la bibliothèque |
| `Exception\InvalidRental` | Une valeur ou un changement qu'elle n'accepte pas |
| `Exception\UnknownRental` | Une location, un équipement, un lot ou un article qui n'existe pas |
| `Exception\RentalRefused` | Une location qui ne peut pas être réservée, avec sa décision |

Un mouvement que la réserve refuse — un contenant qui n'existe pas, des pièces que l'application a déplacées elle-même —
lève les exceptions de `Phil\Stockroom\Exception`.
