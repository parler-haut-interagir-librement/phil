<!-- phil-dev source-sha256=bb261548c6e00e83defccbe0802b03e68e9914696e07103376b43d6437269f23 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/equipment-rental` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2027-01-01

### Ajouté

- `Equipment` : des articles de la réserve qui se remplacent l'un l'autre, comptés en quantité ou suivis un à un, avec
  sa préparation, sa remise en état, ses pièces mises de côté, son dépôt et ses frais de retard. `Kit` : des équipements
  loués ensemble. `EquipmentCatalog` veille à ce que chaque pièce ne soit offerte qu'une fois, et change un
  équipement sous son verrou.
- `RentalAvailability` : les pièces libres pour une période, la prochaine période avec la quantité demandée, les lots
  libres, les occupations où la location se distingue de sa préparation et de sa remise en état, un calendrier jour par
  jour, et si les pièces déjà sorties peuvent le rester plus longtemps : tant qu'aucune autre location ne les attend.
- `RentalDesk` : des locations de plusieurs équipements retenues, réservées, confirmées, déplacées, prolongées et
  annulées, tous les équipements ou aucun ; des retenues qui expirent ; les vieilles locations oubliées.
- `Accessory` : des équipements réservés avec une ressource réservée ailleurs, obligatoires ou choisis, qui suivent sa
  réservation.
- `RentalCounter` : ce qu'il faut préparer et où le trouver, la remise, les retours en partie ou au complet, l'état de
  chaque pièce avec une note et des photos, les pièces abîmées gardées, les pertes radiées, les locations en retard.
  Les pièces encore en remise en état partent en dernier, et seulement si quelqu'un l'accepte :
  `turnaroundPending()` les nomme, avec l'heure où elles sont prêtes. Un compte envoyé deux fois est refusé s'il dit ce
  qu'il avait vu.
- `RentalDeposits` et le port `DepositHolder` : un dépôt retenu, puis débité des frais de retard et des dommages.
- `RentalShop` : les heures du comptoir, les règles, la durée d'une retenue et les jours facturés. `DayCount` :
  ils se comptent en jours du calendrier, par défaut, ou en tranches de 24 heures entamées.
- Les ports `Equipments`, `Kits`, `Accessories` et `Rentals`, avec leurs adaptateurs en mémoire, et huit événements.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
