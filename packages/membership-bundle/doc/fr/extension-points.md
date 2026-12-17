<!-- phil-dev source-sha256=615b8ca8fabed2f2fc1fde6d022c7f2daf1dbde967fd8c15dec73fc1e4fc2a09 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Stocker les adhésions ailleurs qu'avec Doctrine | Implémenter `Phil\MembershipBundle\Domain\Contract\MembershipRepository`, et déclarer les services du bundle avec |
| Réagir à la vie d'une adhésion — un message d'accueil, un badge, un rappel | Écouter `MembershipGranted`, `MembershipExtended`, `MembershipCancelled` et `MembershipExpiring` |
| Accorder des adhésions d'une autre provenance — une commande, un import | Appeler `Memberships::grant()` ou `Memberships::extendFromSource()` avec une `Source` de ce genre |
| Ouvrir les fonctionnalités des abonnements d'un organisme à ses membres | Mettre `organizations: true` ; le bundle implémente `OrganizationMembership` de phil/commerce-subscription-bundle |
| Répondre aux demandes d'accès | Installer phil/privacy-bundle ; le bundle étiquette son exportateur `phil_privacy.exporter` |
