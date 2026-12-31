<!-- phil-dev source-sha256=914f41e4dd0a64681476efba8df93696781801f844ee3009e8e7e3ffb401e524 -->
# Stockage

Neuf tables, sur la connexion de `phil/stockroom-bundle` : `equipment`, `equipment_item`, `kit`, `kit_part`,
`accessory`, `rental`, `rental_line`, `handed_piece` et `returned_piece`, chacune après le préfixe de la configuration.

Les moments sont en microsecondes depuis l'époque Unix, la période d'une location est en secondes, et les montants sont
en plus petites unités de la devise à côté d'eux. Les identifiants se comparent octet par octet. Il n'y a aucune clé
étrangère.

## Le verrou

Chaque changement d'une location se fait dans une transaction qui verrouille son équipement, puis leurs articles, puis
les mêmes articles dans le stock, chaque fois dans l'ordre des identifiants. Deux personnes qui demandent la dernière
pièce au même moment obtiennent une location et un refus.

- Une transaction déjà ouverte est refusée sur un serveur, sauf si son niveau d'isolation est « read committed » : en
  « repeatable read », le défaut de MySQL et de MariaDB, elle pourrait encore voir la pièce qui vient de sortir. Appelez
  les services hors de toute transaction.
- Rien n'est réessayé après un interblocage. La `RetryableException` de Doctrine remonte à l'appelant ; les pages
  demandent à la personne de réessayer. Sur MySQL et MariaDB, deux équipements ajoutés au même moment peuvent finir
  ainsi ; sur MariaDB à partir de la 11.6.2, un geste sur une location dont l'effacement est demandé à ce moment aussi.
- `RentalDeposits::release()` appelle le fournisseur de paiement sous le verrou : un fournisseur lent fait attendre les
  autres.

## Limites

- Le stock compté est celui d'aujourd'hui, même pour une location dans trois mois.
- Un mouvement du stock fait hors de `StockroomTransactions::run()` n'attend pas le verrou.
- SQLite verrouille le fichier entier : il convient aux tests et à un comptoir, pas à plusieurs à la fois.
