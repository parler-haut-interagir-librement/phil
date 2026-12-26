<!-- phil-dev source-sha256=56c0adcd6b0277c29ff63a2105bdc6c78bd70b9954eca687ccb35e347d3e3f5b -->
# Mise à niveau

## De 0.1 à 0.2

**Avant de déployer**, vérifiez que `var/secrets-rotation/`, ou votre `directory`, est partagé entre les versions. S'il
était recréé à chaque déploiement, vos clés étaient remplacées chaque fois sans un mot ; la commande échoue maintenant.

**La première installation** demande `phil:secrets-rotation:advance --init`, une seule fois, à la main. Cela comprend un
nouvel environnement et une intégration continue qui part d'un magasin vide. Une installation qui a ses anneaux ne
change rien : laissez `--init` hors du script de déploiement. Le calendrier quotidien journalise une erreur, et ne crée
rien, sur un magasin vide.

**Un service qui déchiffre ou qui cherche dans une liste de recherche** avec `KeyRings::materials()` prend plutôt
`readingMaterials()` : voir les [points d'extension](extension-points.md#lire-ce-quune-ancienne-clé-a-écrit). Gardez
`materials()` pour vérifier les signatures.

**Les anneaux de 24 clés ou plus** ne tournent plus. `phil:secrets-rotation:status` nomme les secrets dont la
`retirement_window` est trop longue pour leur `max_age`.

**Une surveillance qui lit le JSON** de `phil:secrets-rotation:status` peut rencontrer un secret qui n'a que `secret` et
`error`.
