<!-- phil-dev source-sha256=d7609a558aa09e4a83e3551f4ac6f83b8e8ff2c43cc64253669da35ff4698d3b -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\AccessibilityInfoBundle\PhilAccessibilityInfoBundle` | Le bundle : sa configuration `phil_accessibility_info` et ses services. |
| `Domain\ValueObject\InfoKey` | La clé d'un lieu ou d'un événement : 1 à 64 lettres minuscules, chiffres ou `-`. |
| `Domain\ValueObject\AccessNeeds` | Ce qu'un participant déclare avoir besoin : des éléments, une personne de soutien, une note de 1 000 caractères au plus. |
| `Domain\Contract\InfoStore` | Les renseignements par clé ; `DbalInfoStore` et `InMemoryInfoStore` l'implémentent. |
| `Domain\Contract\AccessNeedsStore` | Les besoins scellés par clé et participant ; `DbalAccessNeedsStore` et `InMemoryAccessNeedsStore` l'implémentent. |
| `Domain\Exception\AccessibilityInfoBundleException` | Chaque exception du bundle : `InvalidKey`, `InvalidAccessNeeds`, `UnreadableAccessNeeds`. |
| `Application\AccessNeedsVault` | Déclare, lit et retire les besoins d'un participant, scellés. |
| `Application\Contract\AccessNeedsSealer` | Scelle et ouvre les besoins, liés à un contexte ; `KeyManagementSealer` l'implémente avec Symfony KeyManagement. |
| `Application\OrganizerReport` | Les manques des renseignements et les besoins déclarés mis en regard, pour les organisateurs. |
| `Application\NeedTally` | Combien de participants ont besoin d'un élément, et ce qu'en disent les renseignements. |
| `Infrastructure\Http\PageController` | La page publique, route `phil_accessibility_info`. |
| `Infrastructure\Http\OrganizerController` | La page des organisateurs, route `phil_accessibility_info_organizer`. |
| `Infrastructure\Doctrine\AccessibilityInfoTables` | Les tables `phil_accessibility_info` et `phil_accessibility_info_access_need`, ajoutées au schéma de la connexion. |
