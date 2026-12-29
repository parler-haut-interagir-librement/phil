<!-- phil-dev source-sha256=ac0ae80b7fcf2b83179e485da076069bafd85400aac75853de6c7579eef08ca8 -->
# Notes de frais

## Une note de frais

Une note appartient à son demandeur, l'identifiant que l'application donne à la personne. C'est un remboursement, payé
à cette personne, ou une facture, payée au fournisseur qu'elle nomme comme bénéficiaire. Son titre devient public une
fois qu'elle est approuvée ; les descriptions de ses lignes, non.

Seul son demandeur la change, et seulement en brouillon :

| Étape | Méthode |
|---|---|
| L'écrire | `Expenses::draft()`, puis `describe()` pour changer son titre ou son bénéficiaire |
| Ajouter un montant dépensé | `addLine()` : une catégorie, une date, une description et un montant dans la devise de la politique |
| Ajouter une distance parcourue | `addMileage()` : une `Distance` lue telle que tapée, comme `12.5` ; une facture n'en a pas |
| Retirer une ligne | `removeLine()`, avec ses reçus ; la position des autres ne change jamais |
| Joindre un reçu | `attachReceipt()` sur une ligne, ou sur toute la note si la ligne est `null`, comme une facture |
| La vérifier | `check()` : chaque `PolicyViolation`, aucune si elle peut être soumise |
| La soumettre | `submit()`, refusé avec chaque manquement si elle contrevient à la politique |

### Deux requêtes à la fois

Une note a une version, que chaque changement de la note, de ses lignes ou de ses reçus fait avancer. De deux requêtes
qui ont lu la même note — l'une la soumet pendant que l'autre ajoute une ligne —, la première à valider l'emporte ; le
`flush` de la seconde lève l'`OptimisticLockException` de Doctrine et n'écrit rien. Attrapez-la autour du `flush`, et
montrez de nouveau la note telle qu'elle est maintenant : ce que la politique a vérifié est toujours ce que lisent les
réviseurs. Les événements de la requête refusée sont déjà partis : envoyez les courriels après le `flush`.

La commande quotidienne valide tous ses brouillons ensemble : quand quelqu'un change une de ces notes à ce moment, elle
échoue et n'en rédige aucun. Relancez-la : les notes sont toujours dues.

## La politique

`Expenses::policy()` donne le texte à montrer au demandeur avant qu'il soumette, ses catégories et ses seuils. À la
soumission, le bundle vérifie que la note a des lignes, que la catégorie de chaque ligne est toujours dans la
politique, que chaque montant au-dessus de `receipt_required_above` a un reçu, qu'aucune ligne ne dépasse la limite de
sa catégorie, et qu'une facture est jointe. La note garde le SHA-256 du texte sous lequel elle a été soumise, et le
nombre d'approbations que son total demande.

## Taxes et kilométrage

Un montant dépensé comprend ses taxes, comme un reçu les montre. Quand sa catégorie nomme des taxes récupérables,
elles en sont retirées avec phil/tax aux taux de la politique : 10,00 $ avec la TPS et la TVQ en contient 0,44 $ et
0,87 $. L'approbation inscrit le montant hors de ces taxes au compte de la catégorie, et les taxes à récupérer à part.

Une distance se garde en dixièmes de l'unité et se paie au taux publié, arrondie au cent supérieur à partir du
demi-cent : 12,5 km à 0,70 $ font 8,75 $. Le kilométrage ne demande aucun reçu.

## Révisions

| Étape | Méthode | Qui |
|---|---|---|
| Approuver | `approve()` | Toute personne sauf le demandeur ; la seconde approbation, si le total la demande, toute personne sauf le demandeur et la première |
| Refuser | `reject()`, avec un motif | Toute personne sauf le demandeur |
| Renvoyer pour un changement | `returnToRequester()`, avec ce qu'il faut changer | Toute personne sauf le demandeur ; les approbations déjà données tombent |
| Retirer | `withdraw()` | Le demandeur, avant une décision |
| Payer | `pay()`, avec la référence du paiement | Toute personne sauf le demandeur |

L'application décide qui peut réviser et payer, avec ses rôles et ses voteurs ; le bundle refuse seulement ce qu'aucun
rôle ne permet, avec `ExpenseRefused`.

## Répétitions

`repeat()` fait un nouveau brouillon d'une note aux 1 à 12 mois, le premier autant de mois plus tard ;
`stopRepeating()` y met fin, et un retrait aussi. Les occurrences se comptent à partir du premier jour : une note
répétée chaque mois à partir du 31 janvier tombe le 28 février, puis le 31 mars. La commande quotidienne rédige chaque
note due, ses lignes datées de l'occurrence et sans reçus ; `RepeatDrafted` en avise son demandeur.

## Le journal et les événements

Chaque étape est une ligne du journal de la note, écrite une fois : ce qui s'est passé, quand, qui l'a fait, et son
motif ou sa référence. Chaque étape lance son événement avant que l'application valide : `ExpenseSubmitted`,
`ApprovalRecorded` pour la première de deux approbations, `ExpenseApproved`, `ExpenseRejected`, `ExpenseReturned`,
`ExpenseWithdrawn`, `ExpensePaid` et `RepeatDrafted`.

## Le registre public

`publicLedger($from, $until)` donne les notes approuvées pendant cette période en `PublicExpense` : leur sorte, leur
titre, leur total, la part de chaque catégorie, et quand elles ont été approuvées et payées. Qui a demandé, qui a été
payé, les descriptions des lignes et les reçus restent dehors : un budget transparent le publie tel quel.
