<!-- phil-dev source-sha256=1fe98f5ac4b2da9f821d28c1affac3756fe6413235f87bbe58e1d22482169887 -->
# Vie privée

Une location garde sa personne par l'identifiant que donne votre application, jamais par une adresse courriel : la
bibliothèque en refuse une. Qui a loué quoi, quand, et les notes sur les pièces restent des données personnelles.

- **Export** : avec `phil/privacy-bundle`, le module `equipment_rental` donne les locations d'une personne, leurs dates,
  leurs pièces, leurs notes et leurs montants. La référence du fournisseur de paiement n'y est pas.
- **Effacement** : une location fermée et réglée oublie sa personne, ses références, ses notes et ses photos. Les pièces
  et les dates restent, puisqu'une remise en état peut encore courir.
- **Attente** : une location dont les pièces sont sorties, ou qui n'est pas réglée, garde sa personne. Le rapport dit
  `Survives`, et `phil:equipment-rental:forget` termine une fois qu'elle est réglée. Un dépôt à régler retarde donc aussi
  un effacement.
- **Conservation** : la même commande retire les locations fermées et réglées depuis plus de `keep_days` jours.

## Ce qui reste ailleurs

Le stock écrit aussi la note d'une pièce dans son journal, avec la location comme emprunteur. `phil/stockroom-bundle` n'a
pas encore de moyen de l'oublier : le rapport dit `Survives` pour ces notes. Demandez au personnel de ne pas écrire de nom
dans une note.

Les événements, les exceptions et les journaux du bundle ne portent que des identifiants.

Sans `phil/privacy-bundle`, appelez vous-même `HolderErasure::erase()`.
