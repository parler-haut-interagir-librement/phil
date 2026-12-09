<!-- phil-dev source-sha256=b96dc724e8909a3494460780ae1f54c17516986fc07d4bac418adf254d9d2193 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son journal des modifications dit comment.

| Pour | Faire |
|---|---|
| Garder les versions ailleurs | Implémenter `Contract\EasyReadStoreInterface` et le passer à `EasyRead`. |
| Changer une limite, laisser une règle de côté | Passer un `Checker` avec les règles à faire tourner, chacune avec ses `Rule\Limits`. |
| Ajouter une règle du style maison | Implémenter `Contract\RuleInterface` et l'ajouter aux règles du vérificateur. |
| Demander plus de lecteurs | Passer le nombre d'approbations du groupe de lecteurs, de 1 à 20, comme dernier argument d'`EasyRead`. |
| Dire à un auteur que sa version est validée, mettre une page à jour | Écouter `Event\VersionDrafted`, `Event\VersionValidated` et `Event\VersionWithdrawn` sur le répartiteur PSR-14. |
| Décider qui relit dans quel rôle | Le vérifier dans l'application avant qu'elle appelle `review()`. |
| Figer le temps | Passer une horloge PSR-20. |

## Implémenter une règle

- `id()` donne un identifiant fixe, de 1 à 40 lettres minuscules, chiffres ou `-`.
- `check()` lit le `Document`, ses paragraphes de `Sentence`, chacune avec son texte et ses mots, et donne un `Finding`
  par chose trouvée, avec l'identifiant de la règle et la place que donne `Document::sentences()`.
- Une règle qui ne sait rien de la langue ne trouve rien, plutôt que de deviner.
- Le vérificateur garde au plus 1 000 constats ; une règle n'a pas à se borner elle-même.

## Implémenter le magasin

- Clé des versions par identifiant, index par contenu ; rendre les versions d'un contenu dans l'ordre de leur création,
  une page à la fois.
- `findValidated()` trouve la version validée d'un contenu, d'un niveau et d'une langue : une clé unique sur les trois,
  limitée aux versions validées, en garde une au plus.
- Garder le public, les justifications et les relectures avec la version, dans une colonne JSON ou dans leurs propres
  tables.
- `versionsInvolving()` donne les versions qu'un membre a écrites, révisées, relues dans leur ronde en cours ou
  retirées ; `forgetMember()` met ces noms à null et garde les versions ; `forgetContent()` supprime les versions d'un
  contenu.
- La bibliothèque vérifie chaque identifiant, chaque borne et chaque étape avant d'appeler le magasin : le magasin garde
  ce qu'on lui donne.
