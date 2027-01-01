<!-- phil-dev source-sha256=bf98d31a913ecc87c99578e7f06b1b8b1391ed47304c458f577c543b2576feb6 -->
# Référence

| Type | Genre | Rôle |
|---|---|---|
| `PhilFormsBundle` | `final class`, `AbstractBundle` | Alias `phil_forms` ; `NOTIFIER_TAG` |
| `Domain\Model\Form`, `Entry` | entités | Un formulaire ; une entrée |
| `Domain\ValueObject\Field` | valeur | Un champ : son type, sa condition, ses paliers, ses choix disqualifiants, ses capacités, sa sensibilité, les âges d'une date de naissance ; `Field::age()` |
| `Domain\ValueObject\Notification` | valeur | Un courriel envoyé de chaque entrée sous une condition |
| `Domain\Model\ChoiceCount` | entité | Les places occupées dans un choix, pour le schéma |
| `Domain\Model\Attachment`, `AbandonmentCount` | entités | Un fichier joint à une entrée ; les fois où un formulaire a été quitté après un champ, pour le schéma |
| `Domain\Contract\ConditionEvaluator`, `FieldSealer`, `ChoicePlaces` | interfaces | Les conditions ; le scellement des valeurs sensibles ; les places dans les choix |
| `Domain\Contract\AttachmentStore`, `EntryAttachments`, `AbandonmentCounts` | interfaces | Supprimer un fichier joint ; les fichiers des entrées ; les fois où un formulaire a été quitté |
| `Domain\Contract\AddressDigests` | interface | Les empreintes d'adresses que gardent les entrées, remplacées après un changement de clé |
| `Domain\Contract\SentForms` | interface | Si la même page a déjà été envoyée |
| `Domain\Logic\BasicConditions` | `final readonly class` | Les conditions `==`, `!=` et `in` sur un champ |
| `Domain\Field\FieldType` | enum | Ce qu'un champ accepte |
| `Domain\Repository\FormRepository` | interface | Enregistrer, trouver, lister, ce qui a expiré, les entrées qui concernent une personne |
| `Domain\Subject\EmailDigester`, `PreviousEmailDigests` | interfaces | L'empreinte à clé d'une adresse ; celles sous les clés remplacées |
| `Domain\Exception\FormsException`, `InvalidForm`, `InvalidEntry`, `UnreadableValue`, `UnsealedSensitiveField` | exceptions | Tout ce que le bundle lance ; `UnsealedSensitiveField` pour un formulaire qui a un champ sensible et aucun scelleur |
| `Domain\Exception\InvalidAttachment` | exception | Un fichier qui ne peut être joint |
| `Domain\Exception\AlreadySent` | exception | La même page envoyée deux fois en même temps, son entrée déjà conservée |
| `Application\AddressRekeying` | `final readonly class` | Recalcule les empreintes d'adresses conservées sous une clé remplacée |
| `Application\Submissions` | `final readonly class` | Accepte une entrée et ses places, avertit les notificateurs |
| `Application\SealedValues` | `final readonly class` | Les valeurs d'une entrée, celles qui sont scellées étant ouvertes |
| `Application\Retention` | `final readonly class` | Supprime ce qui a expiré |
| `Application\HmacEmailDigester` | `final readonly class` | HMAC-SHA256 de l'adresse normalisée |
| `Application\SentKeys` | `final readonly class` | L'empreinte à clé d'une page envoyée et de ses valeurs |
| `Application\CurrentSubject` | interface | L'identifiant de la personne qui envoie un formulaire |
| `Application\Contract\PersonalLinks`, `Application\LinkAccess` | interface, valeur | Les liens qui ouvrent un formulaire pour une personne ; ce qu'ouvre l'un d'eux |
| `Application\EntryNotifier`, `NotificationFailed` | interface, exception | Avertir quelqu'un d'une entrée |
| `Infrastructure\Doctrine\DoctrineFormRepository` | adaptateur | Doctrine ORM ; les places dans les choix |
| `Infrastructure\Doctrine\DoctrineAttachments`, `DoctrineAbandonmentCounts` | adaptateurs | Les fichiers joints ; les décomptes d'abandon |
| `Application\Contract\LinkRecords` | interface | Ce que les liens personnels gardent sur les personnes : exporté, effacé, supprimé à terme |
| `Infrastructure\AccessLinks\AccessLinksPersonalLinks`, `InvitationRecords`, `LinkSchemaListener` | adaptateurs, écouteur | Les liens personnels de `phil/access-links` et ce qu'ils gardent ; ses tables dans le schéma de l'ORM |
| `Infrastructure\Doctrine\BinaryKeysListener` | écouteur | Les clés des tables en `utf8mb4_bin` sur MySQL et MariaDB, au `loadClassMetadata` de l'ORM ([installation.md](installation.md#collation-des-clés)) |
| `Infrastructure\KeyManagement\KeyManagementFieldSealer` | adaptateur | Le scellement par le chiffrement d'enveloppe du composant KeyManagement de Symfony |
| `Infrastructure\DependencyInjection\FormsServices`, `FieldSealerPass` | câblage | Les services de la configuration ; le scelleur quand `sealing.key` nomme une clé maîtresse |
| `Infrastructure\Form\EntryType` | type de formulaire | Le formulaire Symfony d'une définition ; avec `phil/form-logic`, ses rangées conditionnelles nommées et le `phil_form_logic_steps` de sa vue |
| `Infrastructure\Form\LogicSteps` | `final readonly class` | Les conditions des champs qu'affiche une page, comme les étapes du contrôleur Stimulus de `phil/form-logic` |
| `Infrastructure\Http\FormController` | contrôleur | La page d'un formulaire |
| `Infrastructure\Http\AbandonmentController` | contrôleur | Reçoit le nom du champ sur lequel un formulaire a été quitté |
| `Infrastructure\Mailer\EmailNotifier` | notificateur | Le courriel |
| `Infrastructure\Webhook\WebhookNotifier` | notificateur | Un webhook signé |
| `Infrastructure\Console\PurgeEntriesCommand` | commande de console | `phil:forms:purge` |
| `Infrastructure\Console\RereadWebhooksCommand` | commande de console | `phil:forms:reread-webhooks` |
| `Infrastructure\Console\RekeyAddressesCommand` | commande de console | `phil:forms:rekey-addresses` |
| `Infrastructure\Security\TokenCurrentSubject` | adaptateur | L'utilisateur connecté par Symfony Security |
| `Infrastructure\Privacy\FormEntriesPrivacy` | module de `phil/privacy-bundle` | Exporte et efface les entrées qui concernent une personne |
