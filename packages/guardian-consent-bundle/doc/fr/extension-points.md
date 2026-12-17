<!-- phil-dev source-sha256=72a9409214f2bd46d24c8cd42773d9ab7fe1a6d5e962c6ded39ea61ca269b26c -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son journal des modifications dit comment.

| Pour | Faites |
|---|---|
| Envoyer la confirmation autrement | Nommez votre `Phil\GuardianConsent\Contract\Notifier` dans `notifier`, et retirez `mailer` |
| Laisser les adultes qui gèrent un compte retirer un consentement | Nommez votre `Phil\GuardianConsent\Contract\GuardianLink` dans `guardian_link` |
| Donner au parent le nom du membre, et au membre son avis de passation | Nommez votre `Phil\GuardianConsentBundle\Application\Contract\MemberDirectory` dans `member_directory` |
| Trouver le membre connecté autrement que par l'identifiant de l'utilisateur Symfony | Nommez votre `Phil\GuardianConsentBundle\Application\Contract\CurrentMember` dans `current_member` |
| Changer une page ou un courriel | Remplacez son gabarit, comme les liste [Pages et messages](pages.md) |
| Réagir à un consentement | Écoutez les événements de phil/guardian-consent sur le répartiteur d'événements : `ConsentRequested`, `ConsentDecided`, `ConsentRevoked`, `HandoverDue`, `HandoverCompleted`, `RequestErased` |
| Inscrire, demander, retirer | Injectez `Phil\GuardianConsent\GuardianConsent`, public dans le conteneur |
| Exporter et effacer | Injectez `Phil\GuardianConsent\Contract\SubjectRights`, public dans le conteneur |

Les magasins et les transactions sont ceux des contrats de la bibliothèque, `MinorStore`, `RequestStore`,
`ProofStore` et `Transactions`, des alias vers ceux de Doctrine : un alias de l'application les remplace.
