<!-- phil-dev source-sha256=aadb6355384f01b4cd9f12102bf35a8a426273ff29000a390c1812c7f268bd31 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/sms-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.0-alpha.

### Ajouté

- `SmsSender::preview()` et `send()` prennent les paramètres du texto : les segments, et les vérifications avant l'envoi,
  sont ceux du texto une fois ses valeurs en place. Compté avec ses marqueurs, un texto pouvait être annoncé à deux
  segments et partir en un seul, ou l'inverse. Voir [Les paramètres](doc/fr/sending-and-receiving.md#les-paramètres).

## 0.3.0-alpha - 2026-12-29

**À la mise à niveau** : exécutez la migration que le prochain `doctrine:migrations:diff` écrit **avant** que le nouveau
code réponde. Elle ajoute deux colonnes à `phil_sms_consent` et garde chaque ligne. Voir
[Mise à niveau depuis 0.2](doc/fr/configuration.md#mise-à-niveau-depuis-02).

### Sécurité

- Un START et un STOP lus par deux processus à la fois ne laissent plus le numéro abonné : le STOP l'emporte, dans
  quelque ordre que les deux aient été enregistrés, sauf si le START a été envoyé après lui. Il n'y a rien à migrer. Voir
  [Un START et un STOP à la fois](doc/fr/sending-and-receiving.md#un-start-et-un-stop-à-la-fois).
- **Migration.** Un START que le fournisseur livre de nouveau, ou en retard, après un STOP ne redonne plus le
  consentement : la personne recevait de nouveau des textos sans l'avoir demandé. Un texto déjà lu est reconnu par son
  identifiant, et un START envoyé avant le dernier retrait ne change rien ; ni l'un ni l'autre n'a pour réponse un mot de
  bienvenue. Donnez à `InboundSms` son `id`, et l'heure d'envoi du texto. Voir
  [Recevoir](doc/fr/sending-and-receiving.md#recevoir).
- FIN, ANNULER, QUITTER, ARRET TOUT et STOP ALL retirent le consentement, comme le recommandent les politiques
  canadiennes des numéros courts : le texto était lu comme un message, et la personne continuait de recevoir des textos.
  Si vos textos demandent de répondre ANNULER pour autre chose, changez de mot.
- `SmsPrivacy` : avec `phil/privacy-bundle` 0.6.4 ou plus, les consentements des numéros d'une personne font partie de
  ses demandes d'accès. Un effacement retire un consentement encore valable et garde l'historique comme preuve. Sauf si
  vos membres sont nommés par leur numéro, implémentez `SubjectPhones`. Voir
  [Demandes d'accès et d'effacement](doc/fr/extension-points.md#demandes-daccès-et-deffacement).

### Ajouté

- `Consents::text()` enregistre ce qu'une personne a envoyé par texto, et `InboundSms::digest()` distingue un texto d'un
  autre. Un `ConsentRecord` garde l'empreinte de son message et l'heure de son envoi.
- Le paramètre de conteneur `phil_sms.default_region`, pour les paquets qui envoient des textos par `symfony/notifier`.

### Modifié

- **Rupture** : `ConsentStoreInterface` gagne `holds()` : un dépôt écrit par vous l'implémente, et garde `messageDigest`
  et `messageAt`.
- `ConsentSource` gagne `Erasure` : un `match` à vous sur ses cas en prend un de plus.

### Corrigé

- Un second STOP, ou le même livré de nouveau, envoie encore `RecipientOptedOut`, avec `repeated` à vrai : un écouteur
  tombé la première fois n'était jamais rappelé. Un écouteur qui écrit à quelqu'un ou qui compte lit d'abord `repeated`.

## 0.2.0-alpha - 2026-12-26

### Ajouté

- REVOKE, OPT OUT, OPT-OUT et OPTOUT retirent le consentement, comme le demande la FCC aux États-Unis. Voir
  [Recevoir](doc/fr/sending-and-receiving.md#recevoir).

### Corrigé

- « Arrêt ! » et « DÉSABONNER » retirent le consentement quand le téléphone envoie l'accent comme un signe après sa
  lettre, en Unicode décomposé : le texto était lu comme un message, et la personne continuait d'en recevoir.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `DbalConsentStore` : les changements de consentement dans la table `phil_sms_consent`, par DBAL, une insertion
  chacun et jamais une mise à jour ; `ConsentTable` pour une migration et `ConsentSchemaListener` pour le schéma que
  l'ORM génère. Une ligne qui ne se lit plus lève `UnreadableConsentRecord` au lieu d'être sautée.
- La configuration `consent_connection`, la connexion Doctrine de la table ; pas avec `consent_store`.
- `SmsSender` : `send()` par le texter de `symfony/notifier`, vers le numéro en E.164, après ses vérifications — un
  texto en UTF-8 qui dit quelque chose et ne prend pas plus de `max_segments` segments, un numéro d'un plan de
  numérotation, mobile sauf si `require_mobile` vaut `false`, un destinataire qui n'a pas retiré son consentement ;
  `preview()` compte les segments.
- `Segments` et `SegmentCount` : GSM-7 en 160 et 153 septets, UCS-2 en 70 et 67 unités de code, les caractères
  d'extension et les paires de substitution comptés deux et jamais coupés, les caractères qui ont fait passer un texto
  en UCS-2 nommés, et l'avertissement quand un seul caractère l'a fait ; `Encoding`.
- `SmsReceiver` : STOP, START et HELP lus à la réception, en anglais et en français (`Keyword`), le consentement retiré
  aussitôt avec le message en preuve, redonné, une réponse par mot-clé ; `InboundSms`.
- `Consents` : le consentement de chaque numéro, chaque changement enregistré avec son instant, sa source et sa preuve ;
  `ConsentRecord`, `ConsentStatus`, `ConsentSource`, `Contract\ConsentStoreInterface` et `InMemoryConsentStore`.
- `SmsEventConsumer` : les rapports SMS des webhooks de `symfony/webhook` nommés dans `remote_event_consumers` —
  `SmsEvent::UNSUBSCRIBED` retire le consentement, une livraison, un échec ou un clic envoie `DeliveryReported`.
- Les événements `SmsSent`, `SmsReceived`, `RecipientOptedOut`, `RecipientOptedIn` et `DeliveryReported`, et les
  exceptions `InvalidSms`, `NumberRefused` et `RecipientOptedOut` sous `SmsExceptionInterface`.
- La configuration `from`, `require_mobile`, `max_segments`, `default_region`, `consent_store`, `replies` et
  `remote_event_consumers`.
- La cible de fuzz `sms-text`, sur le compteur de segments et le lecteur de mots-clés.
- La recette Flex dans `recipe/0.1` : le bundle inscrit et `config/packages/phil_sms.yaml`, son magasin de
  consentements et ses webhooks en commentaire.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Modifié

- Dans l'environnement `prod`, le bundle refuse de démarrer avec les changements en mémoire : nommez
  `consent_connection` ou `consent_store`. La recette met `consent_connection: default` en commentaire.
