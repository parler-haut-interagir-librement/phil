<!-- phil-dev source-sha256=f2d3b3a7a0d73b6e8a8c17e9ecf03140a26499aff1d24ebf0ccd7e87e4850308 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/sms-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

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
