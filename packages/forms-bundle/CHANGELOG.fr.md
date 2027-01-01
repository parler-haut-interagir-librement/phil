<!-- phil-dev source-sha256=47bcd4a55a3a54ee1fc625c3d468dc60dbc907e135a67c6530c87e7850f87641 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/forms-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.6.0-alpha.

**À faire à la mise à niveau** : exécutez `doctrine:migrations:diff`, puis la migration qu'il écrit, avec le déploiement.
Elle ajoute `sent_key` à `phil_form_entry`, que lit toute lecture d'une entrée. Voir les
[notes de mise à niveau](UPGRADE.fr.md).

### Ajouté

- `previous_digest_keys` garde les clés que `digest_key` a remplacées : les demandes d'accès et d'effacement par adresse
  trouvent encore les entrées conservées sous elles. `digest_key` vaut `kernel.secret` par défaut : après un changement de
  ce secret, ces demandes ne trouvaient rien, et un effacement se disait fait.
- `phil:forms:rekey-addresses` recalcule sous `digest_key` les empreintes conservées sous les clés d'avant, à partir de
  l'adresse que porte chaque entrée : l'ancienne clé peut quitter la configuration tout de suite, après une fuite par
  exemple. Voir [Changer la clé](doc/fr/entries.md#changer-la-clé-des-adresses).
- Une demande d'accès ou d'effacement dont le sujet est `guest:` suivi d'une adresse n'atteint que les entrées des
  visiteurs, jamais celles d'un compte dont l'identifiant est cette adresse. Le `GuestSubjects` par défaut de
  `phil/privacy-bundle` donne encore l'adresse nue : voir
  [Entrées](doc/fr/entries.md#un-visiteur-dont-ladresse-est-lidentifiant-dun-compte).

### Modifié

- **Rupture.** `FormRepository::about()` prend autant d'empreintes qu'il en faut,
  `about(string $subject, string ...$emailDigests)`. Un dépôt à vous suit ; un appel avec une seule empreinte ne change
  pas.
- Exige `phil/spam-protection` 0.2, dont le bundle nomme maintenant les types lui-même.

### Corrigé

- Appuyer deux fois sur Envoyer ne montre plus un refus pour une réponse pourtant reçue, ce qui poussait à la renvoyer :
  la seconde requête reçoit la même réponse que la première, une seule entrée est conservée et une seule place prise. Une
  page renvoyée avant cela, ou avec d'autres valeurs, dit qu'elle a déjà été envoyée.

## 0.5.0-alpha - 2026-12-26

**À faire à la mise à jour** : exécutez `doctrine:migrations:diff`, puis la migration qu'elle écrit, avec le
déploiement. Elle crée `phil_form_attachment` et `phil_form_abandonment`, que lisent le retrait d'un formulaire ou d'une
entrée et `phil:forms:purge`.

### Ajouté

- Les fichiers joints à une entrée partent avec elle : `EntryAttachments::attach()` inscrit la référence d'un fichier
  que garde l'application, et l'`AttachmentStore` de l'application le supprime une fois l'entrée supprimée, effacée ou
  retirée avec son formulaire. Un échec est réessayé par `phil:forms:purge`, qui échoue tant qu'il reste un fichier. Une
  exportation de vie privée liste les références.
- `confirmation` sur un champ de texte, de courriel ou d'URL : saisi une seconde fois, comparé, jamais conservé.
- `requiredFrom` et `frozenFrom` sur un champ : requis, ou plus demandé, à partir d'un jour.
- Des liens personnels avec `phil/access-links` et `links.keys` : une personne répond sans se connecter, et l'entrée la
  concerne. L'invitation, répondue ou non, est exportée et effacée avec les entrées de la personne, part avec l'entrée
  qui y a répondu, et `phil:forms:purge` supprime les expirées. Exige `phil/access-links` 0.3.
- `abandonment: true` compte, par champ, les formulaires quittés sans être envoyés : un total, sans date, ni valeur, ni
  rien sur le visiteur.
- Le `<title>` d'un formulaire refusé commence par le nombre d'erreurs.

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Le jeton CSRF du formulaire est sans état, sous son propre identifiant `phil_forms_entry` : il retombait sur la
  session, quelle que soit la configuration de l'application, si bien que la page ouvrait une session. La
  documentation énumère les pièges de cette protection, et dit pourquoi la page reste hors des caches HTTP.

## 0.4.4-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.
- Exige `phil/spam-protection-bundle` 0.4.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.4.3-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

### Sécurité

- Refuse `symfony/http-client`, `symfony/mailer`, `symfony/routing` et `symfony/security-core` avant la 8.2.2 quand ils
  sont installés : le paquet s'en sert à l'exécution quand l'application les a, et les versions de sécurité de Symfony
  du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-client` `CVE-2026-151740` (élevé), `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`,
  `CVE-2026-149651`, `CVE-2026-149652`, `CVE-2026-151737`, `CVE-2026-151741` et `CVE-2026-149626` ; `symfony/mailer`
  `CVE-2026-149610` et `CVE-2026-151733` ; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627`.

## 0.4.2-alpha - 2026-12-16

### Modifié

- Accepte `phil/standard-webhooks` 0.2, la version mineure publiée le 2026-12-16, comme la 0.1.

### Sécurité

- Exige `symfony/form`, `symfony/http-foundation` et `symfony/http-kernel` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/form` `CVE-2026-151734` et `CVE-2026-149616` ; `symfony/http-foundation` `CVE-2026-149603` (élevé),
  `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`,
  `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743`.
- Exige `phil/email-address` 0.1.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/spam-protection-bundle` 0.4.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.4.1-alpha - 2026-12-15

### Sécurité

- Une demande d'accès ou d'effacement par adresse n'atteint plus les entrées qu'une personne connectée a envoyées :
  l'empreinte du champ de courriel désigné ne correspond plus qu'aux entrées conservées sans identifiant, celles déjà
  conservées comprises. Avant, prouver une boîte aux lettres, comme le font les demandes sans compte de
  `phil/privacy-bundle`, exportait les entrées de tout compte qui avait saisi cette adresse, leurs valeurs scellées
  ouvertes, ou les effaçait (P-3 de l'audit du 2026-12-13).
- Exige `phil/spam-protection-bundle` 0.4.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

### Modifié

- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.

## 0.4.0-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/stimulus-bundle`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

### Modifié

- Accepte `phil/spam-protection-bundle` 0.4.0-alpha, sortie le même jour, ainsi que 0.3.2.
- Une valeur scellée nomme son algorithme : `KeyManagementFieldSealer` scelle au format 3, dont l'enveloppe commence
  par l'octet de format et un octet d'algorithme, `1` pour le chiffrement d'enveloppe du composant KeyManagement, tous
  deux authentifiés avec la valeur devant son contexte (DM-1, agilité cryptographique). Les valeurs du format 2
  s'ouvrent toujours ; celles du format 3 ne s'ouvrent pas avec une version antérieure.
  `KeyManagementFieldSealer::FORMAT` vaut maintenant 3 ; `LEGACY_FORMAT` et `ALGORITHM` sont nouveaux.

## 0.3.1-alpha - 2026-12-08

### Sécurité

- `Notification::to()` et `Form::notify()` nomment un destinataire qui n'est pas une adresse courriel par sa position,
  `The recipient 2 of the notifications is not an email address.`, sans copier l'adresse dans le message, qui peut
  atteindre un journal.
- Une URL de webhook refusée par `Form::notify()`, ou à laquelle `WebhookNotifier` n'a pu livrer, est montrée par
  `Phil\Url\ShownAddress`, par sa seule origine, `/…` remplaçant ses informations d'utilisateur, son chemin, sa requête
  et son fragment, là où un récepteur garde son secret, et est coupée à 100 caractères ; des informations d'utilisateur
  vides sont aussi cachées, `https://hooks.example.com/…`. Une erreur de transport est transmise avec chaque URL de son
  message montrée ainsi, et non plus comme exception précédente, puisque le client HTTP y écrit l'URL entière.
- `Form::notify()` lit l'URL du webhook avec `phil/url`, désormais exigé, là où une expression régulière la coupait,
  et garde sa forme canonique : `HTTPS://Bücher.Example:443/a/../hook` est gardée comme
  `https://xn--bcher-kva.example/hook`. Un hôte qui est une adresse IP, publique comprise, un nom simple comme
  `intranet`, une dernière étiquette numérique, un nom d'utilisateur ou un mot de passe sont refusés, tout comme
  `http`, `localhost` et les noms sous `.localhost`, avec `"https://8.8.8.8/…" is not an https URL on a host name.` et
  le refus de `phil/url` comme exception précédente ; une URL de plus de 2000 caractères une fois encodée en
  pourcentage est aussi refusée, là où sa colonne l'aurait coupée. Un webhook déjà stocké n'est pas relu de lui-même :
  il est encore envoyé par `NoPrivateNetworkHttpClient`.
- `phil:forms:reread-webhooks`, `RereadWebhooksCommand`, relit les webhooks stockés avant ces règles, avec
  `Form::rereadWebhook()` : sans `--write`, elle n'enregistre rien et nomme les formulaires qu'elle changerait ; une URL
  que les règles acceptent est gardée sous sa forme canonique, une URL qu'elles refusent est laissée en place et nommée
  avec la raison, et la commande échoue tant qu'il en reste une.
- Un champ `email`, les destinataires de `Notification::to()` et ceux de `Form::notify()` sont vérifiés par
  `phil/email-address` au lieu du `FILTER_VALIDATE_EMAIL` de PHP, comme dans les autres paquets PHIL : une adresse dont
  le domaine est dans une autre écriture, `andre@exemple.québec`, est acceptée ; une partie entre guillemets avant le
  @, une adresse IP en guise de domaine et, pour un destinataire, une espace autour de l'adresse sont refusées. Exige
  `phil/email-address` 0.1.

## 0.3.0-alpha - 2026-12-01

### Ajouté

- `EmailNotifier` traite un transport Mailer qui dépasse la limite de son propre `rate_limiter` comme un refus du
  transport : les autres courriels de l'inscription sont encore essayés, et `NotificationFailed` est levée une fois
  qu'ils l'ont été, là où l'exception du limiteur arrêtait le notificateur au premier courriel. Voir
  [Notifications](doc/fr/notifications.md#courriel).

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.

### Sécurité

- Exige `phil/spam-protection-bundle` 0.3.2-alpha, qui garde le nonce d'un jeton hors de ses clés de verrou et de
  cache et dérive la clé des comptes par client par HKDF, et n'accepte plus les versions vulnérables de ses propres
  dépendances ; les versions antérieures ne sont plus acceptées.

## 0.2.2-alpha - 2026-11-25

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.2.1-alpha - 2026-11-24

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.3, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- `EmailNotifier` reçoit un `TransportInterface` de Mailer, le service `mailer.transports`, au lieu de
  `MailerInterface`.
- `symfony/messenger` est dans `require-dev`, pour le test qui route `SendEmailMessage` vers un transport asynchrone.
- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `twig/twig` 3.31,
  `phil/spam-protection-bundle` 0.3) et de chaque dépendance de développement (`doctrine/doctrine-bundle` 3.4,
  `doctrine/persistence` 4.2, `symfony/http-client-contracts` 3.8, `symfony/stimulus-bundle` 3.8, …).

### Corrigé

- `phil/spam-protection-bundle` 0.3 est accepté à côté de 0.1 et 0.2 : le paquet ne s'installait pas à côté de la
  version publiée le 2026-11-20.

### Sécurité

- L'empreinte de l'adresse d'une inscription était le HMAC sous `digest_key` lui-même, `%kernel.secret%` par défaut,
  et phil/email-address-bundle gardait le même HMAC de la même adresse comme empreinte : deux tables censées garder des
  pseudonymes distincts se rejoignaient par une jointure. `HmacEmailDigester` dérive sa clé par HKDF-SHA256 sous
  `phil_forms.email_digest` (`HmacEmailDigester::USAGE`). Les empreintes gardées changent : une inscription gardée avant
  la mise à jour n'est plus trouvée par son adresse, pour une exportation ou un effacement, jusqu'à ce que son
  empreinte soit calculée de nouveau.
- Le courriel d'une inscription ne passe plus par `MailerInterface`, qui mettait un `SendEmailMessage` sur le bus quand
  l'application le routait : le courriel non rendu, avec l'inscription, son formulaire et chaque valeur — une valeur
  scellée en clair avec `allow_unsealed_sensitive` — dans son contexte, gardé par le transport Messenger et son
  transport d'échec. Le courriel est rendu et envoyé dans la requête, par les transports de Mailer.

## 0.2.0-alpha - 2026-11-18

Les clés des formulaires, des inscriptions et des comptes de places se comparent octet par octet sur MySQL et
MariaDB, et les tables peuvent être créées sur MySQL. Voir [Mise à niveau depuis 0.1](doc/fr/installation.md#mise-à-niveau-depuis-01).

### Ajouté

- `Infrastructure\Doctrine\BinaryKeysListener`, sur l'événement `loadClassMetadata` de l'ORM, et ses `FIELDS` : les
  champs des entités du bundle qui se comparent octet par octet sur MySQL et MariaDB.

### Modifié

- Sur MySQL et MariaDB, `id` et `form_key` de `phil_form`, `id`, `form`, `locale`, `subject` et `email_digest` de
  `phil_form_entry`, et `form`, `field_name` et `choice` de `phil_form_choice_count` prennent le jeu de caractères
  `utf8mb4` et la collation `utf8mb4_bin` dans le schéma que génère l'ORM, par
  `Infrastructure\Doctrine\BinaryKeysListener`. PostgreSQL et SQLite gardent leur valeur par défaut, qui compare déjà
  les octets.
- `phil_form.notifications` et `phil_form_entry.sealed_fields` n'ont pas de valeur par défaut : le bundle écrit les
  deux sur chaque ligne.

### Corrigé

- MySQL refusait de créer `phil_form` et `phil_form_entry` : leurs colonnes JSON portaient la valeur par défaut
  littérale `'[]'`.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, le formulaire `Contact` était trouvé pour
  `contact`, les inscriptions de la personne `Ann` étaient listées et effacées pour `ann`, et les places prises par le
  choix `Yes` étaient comptées pour `yes`.

## 0.1.1-alpha - 2026-11-17

### Modifié

- Il accepte `phil/spam-protection-bundle` 0.2 à côté de 0.1.

## 0.1.0-alpha - 2026-11-14

### Ajouté

- `Form`, dont le webhook est une URL `https` sur un hôte public et dont les `fields()` sont construits une fois tant
  que leurs définitions tiennent, et `Form::identifyBy()`, un champ courriel dont l'inscription garde l'adresse comme
  `Entry::$emailDigest`, par `HmacEmailDigester` sous la clé `digest_key` ; `Entry`, dont les heures se lisent en UTC
  quel que soit le fuseau horaire par défaut de PHP, et `Entry::$subject`, la personne que concerne l'inscription :
  l'identifiant de la personne quand il est connu, tel que le garde `Entry::subjectKey()` — un identifiant avec des
  espaces, ou de plus de 255 octets, par son SHA-256 —, venu de `CurrentSubject` — `TokenCurrentSubject` avec Symfony
  Security — ; `Field`, `FieldType`, `FormRepository`, avec `about()`, `FormsException`, `InvalidForm` et
  `InvalidEntry`.
- `FieldType::BirthDate`, une date qui n'est ni après le jour où arrive l'inscription ni plus de 130 ans avant, refusée
  comme `birth_date` ; ses âges, `Field::$minAge` et `Field::$maxAge` (`min_age`, `max_age`, de 0 à 130, inclus),
  comptés en années complètes par `Field::age()` à la `Field::$referenceDate` (`reference_date`) ou au jour où arrive
  l'inscription, refusés comme `too_young` ou `too_old` avec l'âge comme `%age%`, une personne née un 29 février ayant
  un an de plus le 1er mars d'une année ordinaire ; `Field::errorParameters()` ; des choix de 1 à 255 caractères, au
  plus 500.
- Les questions posées sous condition : `Field::$shownWhen`, une condition dont le JSON est un sous-ensemble de
  JsonLogic, lue par le port `ConditionEvaluator` — `BasicConditions`, `==`, `!=` et `in` sur un champ, la valeur par
  défaut —, vérifiée selon les types des champs qui la précèdent par `Form::define()`, et `Form::holds()` ; un champ
  posé quand sa condition tient et que chaque champ qu'elle lit a été posé, un champ non posé ne gardant aucune valeur ;
  `phil/form-logic` suggéré, dont `JsonLogicConditions` lit tout son sous-ensemble.
- `BasicConditions` lit `!=` comme le font JsonLogic et `phil/form-logic` : un champ laissé vide n'est pas `"Blue"`,
  donc la condition tient ; un champ non posé ne satisfait encore aucune condition.
- Les volets : `Field::$tiers`, `Field::isFor()`, `Form::fieldsFor()`, les `$tiers` de `Form::accept()`,
  `Form::submit()` et `Submissions::submit()`, et l'option `tiers` d'`EntryType`.
- Les choix éliminatoires : `Field::$disqualifying` et `Field::disqualification()`, l'inscription refusée comme
  `disqualified`, le message du formulaire sur le champ de la page.
- Les places dans les choix : `Field::$capacities` et `Field::capacity()`, le port `ChoicePlaces`, implémenté par
  `DoctrineFormRepository` sur la table `phil_form_choice_count` (`ChoiceCount`), comptées en une instruction sous la
  capacité et rendues quand une inscription est refusée, ne peut être gardée ou est retirée ; l'inscription refusée
  comme `full`, `Submissions::fullChoices()`, et l'option `full_choices` d'`EntryType`, les choix offerts désactivés.
- Les autres notifications : `Notification`, ses destinataires, son objet avec des espaces réservés `{field}` et sa
  condition, `Form::notifyAlso()` et `Form::notifications()`, au plus 20, gardées dans la colonne `notifications`.
- Les champs sensibles : `Field::$sensitive`, jamais envoyés par courriel ou par webhook — `data.withheld` les
  nomme —, scellés par le port `FieldSealer`, `Entry::$sealed`, `Entry::context()`, `SealedValues` et
  `UnreadableValue` ; `KeyManagementFieldSealer`, le sceau par défaut, sur le chiffrement d'enveloppe du composant
  KeyManagement de Symfony (`phil_forms.sealing.key` et `sealing.kms`, `symfony/key-management` suggéré), ses valeurs
  `phs1.<key>.<envelope>`, câblé par `FieldSealerPass`, qui arrête le conteneur quand le composant ou son client
  manque. Sans sceau, un formulaire avec un champ sensible est refusé par `EntryType` et `Form::submit()` —
  `Form::checkSealing()`, `UnsealedSensitiveField`, dont le message dit quoi configurer —, à moins que
  `allow_unsealed_sensitive` soit vrai.
- `Submissions`, qui reçoit une `ClockInterface` obligatoire et un `EmailDigester`, puis les facultatifs
  `ConditionEvaluator`, `FieldSealer`, `ChoicePlaces` et si les valeurs sensibles peuvent être gardées telles
  qu'envoyées, et dont `submit()` reçoit le sujet et les volets ; une erreur d'un notificateur, de quelque genre qu'elle
  soit, est journalisée, sa classe et son message sans les valeurs, et les autres notificateurs s'exécutent encore.
  `Retention`, `EntryNotifier` et `NotificationFailed`.
- `DoctrineFormRepository`.
- `PhilFormsBundle`, alias d'extension `phil_forms`, clés `sender`, `subject_prefix`, `webhook_secret`, `template`,
  `digest_key`, `allow_unsealed_sensitive` et `sealing`, dont `key` et `kms` prennent nul ou un texte non vide ;
  `NOTIFIER_TAG` ; le bundle câble le service `clock` du conteneur, par `FormsServices`.
- `EntryType`, `FormController` et sa route.
- Les conditions appliquées dans le navigateur quand `phil/form-logic` est installé : `LogicSteps`, les conditions des
  champs qu'une page montre comme les étapes du contrôleur Stimulus de cette bibliothèque, un champ montré seulement
  quand les champs que lit sa condition le sont ; `EntryType`, construit avec `$browserConditions` et le
  `ConditionEvaluator`, nomme chaque rangée conditionnelle dans `data-form-logic-field` et donne à sa vue
  `phil_form_logic_steps`, que `_form.html.twig` écrit sur le formulaire avec le contrôleur ; sans la bibliothèque, ou
  sans conditions, la page est rendue comme avant. La suite de navigateur de la page, sous Panther.
- `EmailNotifier`, qui envoie aussi les autres notifications dont la condition tient, chaque courriel étant essayé, et
  `WebhookNotifier`, avec une `ClockInterface` obligatoire, qui envoie par le service `phil_forms.webhook_client`,
  `NoPrivateNetworkHttpClient` quand `symfony/http-client` est installé.
- `PurgeEntriesCommand`.
- Les gabarits et les traductions, en anglais et en français.
- La recette Flex, `recipe/0.1` : le bundle enregistré, `config/packages/phil_forms.yaml` avec les valeurs par défaut
  et `config/routes/phil_forms.yaml`, les pages sous `/forms`.
- `FormEntriesPrivacy`, le module `forms` des réponses d'accès et d'effacement de `phil/privacy-bundle`, les valeurs
  scellées ouvertes ou listées sous `unreadable`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
