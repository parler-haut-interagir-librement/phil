<!-- phil-dev source-sha256=b9505823517317a2aaca362ca6040187fe148f0b03de7ecd5e192280e66f89ae -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/carpool-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.10, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.9.

## 0.2.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne. Voir [Mise à niveau depuis
0.1](doc/fr/installation.md#mise-à-niveau-depuis-01). Sur PostgreSQL, il n'y a rien à exécuter.

### Corrigé

- Les pages n'ont plus de style écrit dans leur code, qu'une politique de sécurité du contenu stricte refusait : leur
  apparence vient de `public/carpool.css`, que `assets:install` publie.
- Les pages suivent le thème sombre de la personne, et une longue adresse se coupe au lieu d'élargir une page de 320
  pixels.
- L'effacement des données d'un membre supprime aussi une demande que le conducteur refuse pendant l'effacement : elle
  restait, avec l'identifiant du membre, dans un rapport qui la disait supprimée.

### Sécurité

- Sur MySQL et MariaDB, les évènements `Fall` et `fall` sont deux : enregistrer le second échouait, et ses trajets, ses
  demandes et sa liste d'attente se lisaient dans le premier ; ces colonnes ne fixaient aucune collation, si bien
  qu'elles ignoraient la casse et les accents. `BinaryKeysListener` leur donne `utf8mb4_bin`.
- Refuse `phil/notifications-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions antérieures ne sont plus acceptées.

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.9, la version mineure qui sort avec lui, et
  aucune plus ancienne.

## 0.1.0-alpha - 2026-12-26

### Ajouté

- `CarpoolEvents` : les événements qui ont un covoiturage, et la purge de tout ce qu'ils contiennent quelques jours après
  leur fin.
- `Rides` : une personne au volant offre un trajet aller, un retour, ou les deux à la fois, le modifie et l'annule ;
  l'équipe de l'événement peut en retirer un.
- `Seats` : un passager demande des places, dans les deux sens à la fois s'il le veut ; la personne au volant accepte,
  refuse ou reprend les places, et peut annuler un refus. Une personne a des places dans un seul trajet au plus par sens.
- `CostSharing` : un trajet coûte ses kilomètres à un taux réglable, divisés entre toutes les personnes à bord, celle au
  volant comprise ; aucune place ne demande plus.
- `WaitingList` : les membres sans trajet qui ont choisi d'y être ; l'équipe de l'événement propose des places, la
  personne confirme, puis celle au volant accepte. Une acceptation retire la personne de la liste. La personne au volant lit
  combien de gens attendent, jamais qui.
- `CarpoolBoard` : ce que voit chaque lecteur — le quartier pour tous, le point de rencontre pour les passagers acceptés
  seulement —, avec une recherche par endroit et par nombre de places.
- `AreaLocator` : un endroit trouvé par un géocodeur de `phil/geo`, ses coordonnées gardées à un kilomètre près environ.
- Les membres qui se sont bloqués tenus à l'écart avec `phil/user-blocks-bundle`, des liens pour écrire à un membre avec
  `phil/conversation-bundle`, des notifications avec `phil/notifications-bundle`.
- `CarpoolPrivacy` : export et effacement avec `phil/privacy-bundle`.
- La purge par la commande `phil:carpool:purge`, par le message `PurgeEndedEvents` ou à l'horaire `phil_carpool`.
- La recette Flex `recipe/0.1` : le bundle inscrit, sa configuration avec la purge quotidienne, ses routes sous
  `/carpool`.
- Des pages qui marchent sans JavaScript, en anglais et en français, et leurs routes dans `config/routes.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
