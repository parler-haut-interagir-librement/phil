<!-- phil-dev source-sha256=5a015643625cac81c96a57081fc197e6650aa1d3e0c1185f46ad806ed4c93dd8 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/ai-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

**À la mise à niveau** : `JournalRepository` a une méthode de plus, `finish()`, que votre propre journal implémente, et
`Outcome` un cas de plus, `Running`, qu'un `match` sur lui traite. Aucune migration.

### Sécurité

- Une tâche encore en cours quand son sujet est effacé n'écrit plus de ligne à son nom. Le journal ouvre la ligne avant
  l'appel, `running`, et écrit la fin de la tâche par-dessus : une ligne prise par un effacement n'est pas réécrite, ni
  les compteurs du sujet. Le plafond de l'application compte toujours ce que la tâche a dépensé. Les totaux laissent de
  côté les tâches encore en cours.
- Un effacement atteint les compteurs du quota, qui gardaient l'identifiant du sujet. `AiTasks::erase()`, pour un compte
  ou un projet fermé, les retire tous ; le module `ai` de `phil/privacy-bundle` retire ceux des fenêtres terminées, garde
  les autres jusqu'à la fin de leur fenêtre, pour qu'un compte encore ouvert ne retrouve jamais son quota, le dit dans
  son rapport, et les exporte.
- Demande `phil/usage-meter` 0.2, et n'accepte plus les versions antérieures, où MySQL comptait sur un seul compteur
  deux comptes dont les identifiants diffèrent par la casse ou les accents. Exécutez sa migration sur MySQL et MariaDB.

## 0.1.5-alpha - 2026-12-26

### Modifié

- Les dépendances de développement prennent `phil/user-secrets-bundle` 0.4, et aucune version antérieure.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Exige `phil/usage-meter` 0.1.1-alpha ; les versions antérieures ne sont plus acceptées.

### Sécurité

- Une image de Replicate tient son type de ses premiers octets, jamais du `Content-Type` annoncé : tout ce qui n'est pas
  une image PNG, JPEG, GIF, WebP ou AVIF fait échouer la tâche. Du HTML ou du SVG gardait son type, et arrivait dans la
  page par `Media::toDataUri()`.
- `Media::toDataUri()` n'écrit que le type d'une image matricielle ou d'un son, sans ses paramètres ; tout autre type
  s'écrit `application/octet-stream`. `mimeType` reste le type annoncé.
- `TaskRequest` refuse plus de 100 paramètres, ou plus de 1 Mio de noms et de valeurs, avec `InvalidAiValue`, avant que
  quoi que ce soit soit compté ou appelé.
- Une réponse en flux s'arrête à 4 Mio, son texte et ses appels d'outils ensemble, avec `TaskFailed` : un flux sans fin
  remplissait la mémoire.
- Un flux renouvelle sa place parmi les tâches en cours en même temps. Une place était libérée après 300 secondes,
  réponse finie ou non, et laissait passer plus de tâches que `quota.concurrency`. La nouvelle option
  `quota.concurrency_ttl`, 300 par défaut, tient une place plus longtemps pour les appels que rien ne renouvelle : voir
  [Les tâches en cours en même temps](doc/fr/keys-and-quotas.md#les-tâches-en-cours-en-même-temps).

## 0.1.4-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/user-secrets-bundle` 0.3, la version mineure publiée le 2026-12-15, et
  aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

## 0.1.3-alpha - 2026-12-15

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.
- Exige `doctrine/dbal` 4.6, que `doctrine/orm` installait déjà : l'écouteur du journal lit ses plateformes.
- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.

### Sécurité

- Le journal compare les sujets octet par octet. Sur MySQL et MariaDB, dont les collations par défaut confondent casse
  et accents et dont `utf8mb4_bin` complète par des espaces, le sujet `alice` listait, exportait, effaçait et
  additionnait les tâches de `Alice` et de `alice ` (audit P-85) : `Doctrine\ExactSubjectListener` associe `subject` en
  `utf8mb4_0900_bin` sur MySQL 8 et en `utf8mb4_nopad_bin` sur MariaDB, et une entrée que la base rend pour un autre
  sujet n'est jamais listée, exportée ni effacée, quelle que soit la collation (`JournalEntry::isOf()`). Lancez
  `doctrine:migrations:diff` : voir [Mise à niveau depuis 0.1](doc/fr/installation.md#mise-à-niveau-depuis-01).

## 0.1.2-alpha - 2026-12-01

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4 et `phil/user-secrets-bundle` 0.2, les versions
  mineures de leurs branches principales et aucune plus ancienne, pour que le paquet s'installe seul à côté de ces
  bundles.

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-24

### Ajouté

- `Application\TaskDefinition::maxOutputTokens()`, l'option `max_tokens` de la tâche, ou sa réserve ; la borne de
  coût d'une tâche, le prix du modèle pour sa réserve lue et pour sa plus longue réponse écrite, plus le prix par
  appel, réservée sur le budget et sur le plafond.
- L'option `phil_ai.quota.concurrency` : combien de tâches d'un même sujet s'exécutent en même temps, par un sémaphore
  de `symfony/semaphore` — suggéré, désactivé par défaut — dont `phil_ai.quota.semaphore_factory` nomme la fabrique ;
  `Application\Quota::enter()` et `Application\Exception\TooManyTasks`.

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.3, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/collections` 3.1,
  `symfony/http-client-contracts` 3.8, `symfony/translation-contracts` 3.8) et de chaque dépendance de développement
  (`doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4).

### Sécurité

- Le quota réserve chaque tâche de façon atomique avant l'appel, par le `consume()` de `phil/usage-meter` : ses jetons
  sur le compteur de jetons, sa borne de coût sur le budget du sujet et sur le plafond de l'application, et une tâche,
  tout ou rien. Des tâches commencées au même moment ne passent plus toutes une vérification de la marge restante pour
  dépasser ensemble le quota, le budget ou le plafond. Après l'appel, la réservation est réglée avec ce qui a été
  dépensé — le surplus rendu, l'excédent consigné sous la clé `<id>:adjust` —, et un appel échoué ou un flux quitté tôt
  rend le tout. Le code qui appelle `Quota` lui-même, plutôt que par `AiTasks`, passe la borne de coût à `admit()` et ce
  qu'il a réservé à `charge()` : `charge()` sans eux consigne tout ce qui a été dépensé en plus de la réservation.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `Domain\ValueObject\TaskKind`, `Subject`, `Tokens`, `Cost` — des millionièmes d'une devise ISO 4217 — et `Price` —
  des millionièmes par million de jetons lus et écrits, arrondis au millionième supérieur, et par appel — ;
  `InvalidAiValue` pour une valeur mal formée, derrière
  `AiException`.
- `Domain\Model\JournalEntry`, la ligne de la table `phil_ai_journal` : sorte, `Output`, sujet, plateforme, modèle,
  `KeySource`, `Outcome`, jetons, coût, début, durée et `Decision`, jamais une invite ni une réponse ; une suggestion
  tranchée une seule fois, `AlreadyDecided` sinon. `Domain\Repository\JournalRepository`, le port du journal : lire,
  enregistrer, lister par sujet et par intervalle, additionner l'intervalle d'un sujet, effacer un sujet.
- `Domain\Journal\JournalTotals` : ce qu'ont totalisé les tâches d'un sujet — tâches, échecs, jetons, coûts par
  devise, décisions —, à partir des entrées ou des lignes d'une requête groupée.
- `Application\TaskDefinition` et `TaskCatalog` : la plateforme, le modèle, les options et la réserve de jetons de
  chaque sorte, ce qu'elle demande — du texte, des données structurées d'une classe, une image, de la parole —, les
  `ToolDefinition` que le modèle peut proposer d'appeler, et sa finalité ; `UnknownTask`.
- `Application\PromptTemplates` : les messages `<kind>.system` et `<kind>.user` d'un domaine de traduction, remplis
  avec les `{placeholders}` de la tâche dans un catalogue simple ou ICU ; `MissingPrompt`.
- `Application\PriceList` : le coût de chaque tâche par modèle.
- `Application\KeyPolicy` et le port `UserKeys`, avec `NoUserKeys` : la clé de l'application, la propre clé de la
  personne quand elle en a une, ou seulement la sienne ; `NoUserKey`.
- `Application\Quota` : un compteur de jetons de `phil/usage-meter` vérifié contre la réserve de la tâche et débité des
  jetons dépensés, un compteur de tâches consommé avant chacune et rendu quand l'appel échoue, un budget de coût par
  sujet et un plafond pour toute l'application, la propre clé de la personne exclue sauf configuration contraire.
- `Application\AiTasks` : une `TaskRequest` exécutée en une `Suggestion` par le port `Completions`, ou diffusée en un
  `SuggestionStream` lu une seule fois, journalisée en cas de succès comme d'échec — `TaskFailed`, sans le message du
  fournisseur — ; `accept()`, `acceptEdited()`, `reject()` par l'identifiant de la suggestion, `UnknownSuggestion` ;
  `totals()` et `erase()` d'un sujet.
- `Application\Suggestion` : le texte, les données structurées, les `ProposedToolCall` jamais exécutés, ou les `Media`
  générés, et `disclosure()`, la façon dont l'œuvre qui la reprend a été faite, sous forme de `CreationDisclosure` de
  `phil/creation-disclosure`.
- `Application\AiNotice` : les avis qu'une personne parle à une IA et que ce qu'elle voit a été généré, dans le domaine
  de traduction `phil_ai_notice`, fournis en anglais et en français.
- `Application\AiUsageRegister` et `AiUse` : les utilisations de l'IA par l'application, lues dans ses tâches.
- Des journaux Doctrine et en mémoire, les totaux Doctrine additionnés par une seule requête groupée.
- La configuration `phil_ai` : plateformes, devise, prix par jeton et par appel, tâches avec leur sortie, leur
  structure, leurs outils et leur finalité, politique de clés, compteur d'utilisation, quota, compteurs de budget et de
  plafond, domaine de traduction, stockage, gestionnaire d'entités ; le mappage Doctrine ajouté au début ; l'adaptateur
  des secrets câblé quand
  `phil/user-secrets-bundle` est enregistré.
- `Infrastructure\SymfonyAi\SymfonyAiCompletions` : l'invite comme messages système et utilisateur vers une plateforme
  Symfony AI, ou l'invite utilisateur seule pour une image ou de la parole, entière ou diffusée, la sortie structurée
  par `response_format`, les outils comme outils Symfony AI, les jetons tirés de ses métadonnées `token_usage` ;
  `UserKeyPlatformFactory` construit une plateforme sur la clé de la personne ; `UnknownPlatform`.
- `Infrastructure\Replicate\ReplicatePlatformFactory`, `ReplicateImageClient` et `ReplicateImageConverter` : une
  plateforme Symfony AI de modèles d'images de Replicate, l'image récupérée seulement depuis le réseau de diffusion de
  Replicate, dans une borne de taille.
- `Infrastructure\Privacy\AiJournalPrivacy` : le module du journal pour `phil/privacy-bundle`, l'exportation et
  l'effacement des lignes d'un sujet.
- `Infrastructure\UserSecrets\UserSecretsKeys` : la clé de la personne lue dans `phil/user-secrets-bundle` par une de
  ses tâches, un secret manquant ou révoqué ne valant aucune clé.
- La recette Flex dans `recipe/0.1` : le bundle enregistré et `config/packages/phil_ai.yaml` avec la devise des coûts,
  les plateformes et les tâches laissées à l'application à déclarer.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
