<!-- phil-dev source-sha256=f20b26ca2d3becea60dd4256816dc68770cfa5a8ea1d63221ae5dbf7ff70608e -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son journal des modifications dit comment.

| Pour | Faire |
|---|---|
| Garder les marques ailleurs | Implémentez `Contract\VerificationMarksStoreInterface` et passez-le à `VerificationMarks`. |
| Décider qui accorde, déclare un robot, parle au nom d'un organisme ou révoque | Implémentez `Contract\VerifierPolicyInterface` et passez-le à `VerificationMarks`. |
| Nommer l'enregistrement TXT et le fichier *well-known* | Passez le nom comme dernier argument de `VerificationMarks`. |
| Prévenir un compte qu'il a reçu ou perdu une marque | Écoutez `Event\MarkIssued` et `Event\MarkRevoked` sur le répartiteur PSR-14. |
| Vider un profil en cache, mettre à jour une liste de robots | Écoutez `Event\MarkIssued` et `Event\MarkRevoked`. |
| Récupérer les pages et lire les enregistrements TXT | Employez le client HTTP et le résolveur de l'application ; la bibliothèque lit ce qu'ils donnent. |
| Figer le temps | Passez une horloge PSR-20. |

## Implémenter le magasin

- Indexez les marques par identifiant, par compte et par sorte ; rendez les marques d'un compte dans l'ordre où elles
  ont été données, révoquées comprises.
- `findStanding()` trouve la marque en vigueur d'un compte, d'une sorte et d'une affirmation : une clé unique sur ces
  trois colonnes, limitée aux marques en vigueur, en garde une au plus.
- `subjectsWith()` donne chaque compte une fois, dans l'ordre où sa première marque en vigueur de la sorte a été donnée,
  une page à la fois.
- `provenCheckedBefore()` donne les liens et les domaines en vigueur vérifiés pour la dernière fois avant un moment, le
  plus ancien d'abord : indexez la sorte, la révocation et le moment de la vérification.
- Gardez les défis en attente par compte et par domaine ; `saveChallenge()` remplace celui qui s'y trouve.
- `marksInvolving()` donne les marques qu'un membre a données ou révoquées ; `forgetMember()` remplace ces noms par null
  et garde les marques ; `forgetSubject()` supprime les marques et les défis d'un compte.
- La bibliothèque vérifie chaque identifiant, chaque borne et chaque droit avant d'appeler le magasin : le magasin garde
  ce qu'on lui donne.
