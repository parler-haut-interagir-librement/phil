<!-- phil-dev source-sha256=1606533620af0b5536fed809774ec9fe9d3426ad82192d076c5ee06c58f37c0e -->
# Montrer les boutons

Le paquet ne montre rien : voici ce qu'il faut à la page de l'application pour servir tout le monde.

## Les boutons

- Prenez les boutons officiels d'Apple et de Google, dans la langue de la page. Ne les redessinez pas et ne les animez
  pas : les deux entreprises le demandent. Le paquet ne les livre pas.
- Donnez à chacun un texte de remplacement : « Ajouter à Apple Wallet », « Ajouter à Google Wallet » ; en anglais, « Add
  to Apple Wallet », « Add to Google Wallet ».
- Donnez au bouton de Google 48 pixels indépendants de la densité de haut au moins, avec 8 autour.
- Montrez toujours les deux boutons : ne devinez pas le téléphone. On peut acheter à l'ordinateur pour un téléphone, ou
  pour quelqu'un d'autre.

## À côté des boutons

- Gardez le billet en PDF ou sur une page. Un portefeuille n'est jamais la seule façon d'entrer.
- Écrivez l'état du billet en mots, jamais par la couleur seule.
- À côté du bouton de Google, dites que Google garde le passe sur ses serveurs.

## Dans le passe

- `description` est ce que VoiceOver dit du passe : nommez l'événement, pas « passe ».
- Donnez à chaque code-barres son texte dessous, `altText` : il peut être lu à voix haute ou tapé quand le lecteur
  échoue.
- Donnez à chaque image de Google sa description, que TalkBack dit.
- Les couleurs sont refusées sous un contraste de 4,5:1.
