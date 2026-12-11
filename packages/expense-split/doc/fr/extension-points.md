<!-- phil-dev source-sha256=475d42220b14a670580b3ebaeb390ca765430a6cc70dec30024f6ddd38ba42af -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Ranger un groupe | Gardez `GroupJson::encode()` dans une colonne JSON, à côté de l'identifiant du groupe et des colonnes que l'application cherche |
| Donner leurs données aux membres | Remettez-leur `GroupJson::encode()` |
| Convertir une dépense dans une autre devise | Donnez à `ExchangeRate::of()` le taux du jour de la source à laquelle l'application se fie |
| Garder les justificatifs | Rangez le fichier là où l'application garde ses fichiers, et donnez sa clé comme justificatif de la dépense |
| Limiter qui voit une dépense | Montrez-la par `expensesInvolving()` et `receiptFor()`, pour le membre qu'est l'utilisateur |
| Ouvrir un groupe sans compte | Gardez `SecretLink::digest()`, mettez le jeton dans l'adresse et vérifiez-le avec `matches()` |
| Payer un remboursement | Laissez-le aux membres, et notez ce qu'ils ont payé comme un `Settlement` |
| Afficher un solde dans une langue | Formatez le `Money` d'un `Statement` avec le formateur de l'application |
