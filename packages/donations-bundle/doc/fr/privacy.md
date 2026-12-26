<!-- phil-dev source-sha256=053484534b663d258488d703ee2de9be964bf40ed9c8029267791cedd1a68c3f -->
# Renseignements personnels

Les dons gardent l'identifiant de client du donateur, son message, le nom au nom duquel un don est fait et l'adresse
pour en aviser quelqu'un : cette adresse est celle d'un tiers, donnée par le donateur.

Quand `phil/privacy-bundle` est inscrit, le module `donations` répond aux demandes d'accès et d'effacement. La personne
concernée est un donateur, par son identifiant de client, ou la personne à aviser d'un don, par son adresse courriel.

| Demande | Donateur | Personne à aviser |
|---|---|---|
| Accès | Ses dons et ses engagements | Le nom et la date de chaque avis pas encore envoyé ; jamais qui a donné, ni combien |
| Effacement | Engagements annulés ; identifiant, message et noms effacés ; montants, dates et numéros de commande gardés pour la comptabilité | L'adresse effacée |

Les commandes, les abonnements et les reçus fiscaux émis relèvent de leurs propres modules. **La commande garde les
options que le donateur a choisies sur sa ligne**, dont le message, le nom et l'adresse à aviser du don : les effacer du
don les laisse là, et `phil/commerce-bundle` n'en efface encore aucune. Effacez-les dans l'application, ou ne demandez
pas l'adresse dans votre formulaire si vous ne le pouvez pas. Les reçus de paiement peuvent les omettre, voir [La suite
d'un don](follow-ups.md#les-reçus-de-paiement).

Les dons d'un invité ne nomment aucun client : trouvez-les par leur commande, avec `DonationRepository::ofOrder()`.

Une adresse est effacée du don dès que son avis est envoyé. Pour celles qu'aucun avis n'a prises, donnez au stockage
`phil_donation.tribute_notify` une règle au mécanisme `job` dans votre calendrier de conservation :
`TributeAddressPurger` l'applique.
