<!-- phil-dev source-sha256=0a43183ed447e3e76143e4065e11f82c2e2a7318b583903dcd99970656b76e7c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/equipment-rental-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2027-01-01

### Ajouté

- L'équipement, les lots, les accessoires et les locations de `phil/equipment-rental` dans neuf tables, sur la connexion
  de `phil/stockroom-bundle`. Une location verrouille son équipement et ses articles : la dernière pièce sort une fois ;
  un interblocage remonte comme la `RetryableException` de Doctrine, et les pages demandent de réessayer.
- Les pages d'un comptoir : ce qui est à préparer, en retard, à régler ; une nouvelle location, avec la prochaine
  période libre quand celle demandée est prise ; la remise, avec un avertissement et une case à cocher quand une remise
  en état n'est pas finie ; le retour, pièce par pièce, avec une note, compté une seule fois
  quand le formulaire est envoyé deux fois ; le dépôt et le règlement ; un calendrier par
  équipement ; l'équipement et les lots. Elles sont dessinées avec des recettes de `phil/ux-kit-bundle`.
- La page des locations d'une personne, en lecture seule.
- Les dépôts retenus par un fournisseur de paiement, ou notés à la main.
- Les accessoires d'une salle de `phil/reservation-bundle`, retenus, confirmés, déplacés et annulés avec elle.
- L'export et l'effacement de `phil/privacy-bundle`, et la conservation des locations.
- Les commandes `phil:equipment-rental:schema`, `phil:equipment-rental:expire-holds` et `phil:equipment-rental:forget`.
- Les événements `PhotosForgotten` et `AccessoriesMissing`.
- Une recette Flex, et la documentation en anglais et en français.
