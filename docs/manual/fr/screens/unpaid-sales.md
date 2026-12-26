---
title: Ventes impayées (ancienne liste de crédit)
route: debit/view, debit/repayment_today, debit/make_payment
permission: debit.view
summary: L'ancienne liste des ventes impayées, facture par facture. Gardée pour l'historique — payez depuis Recevoir un paiement.
---

# Ventes impayées (ancienne liste)

Avant le grand livre, un remboursement était toujours rattaché à **une facture**. Cet
écran liste encore les ventes qui portent un solde impayé, et c'est ainsi que vous
trouvez *de quelle vente* vient la dette d'un client.

## Ce qu'il affiche

| Colonne | Signification |
|---|---|
| N° de vente | La facture. |
| Date / point de vente / client | Qui a acheté quoi, où. |
| Total général | Ce que la vente valait. |
| Montant impayé | Ce qui reste dû **sur cette facture**. |

Les lignes sont des ventes avec un solde restant — un client avec trois factures impayées
apparaît trois fois.

## Payer aujourd'hui

Ne payez **pas** facture par facture. Utilisez [Recevoir un paiement](help/receive-payment) :
il enregistre l'argent contre le **client**, pas contre la facture, et c'est ce que le
solde, le relevé et la liste des remboursements lisent tous.

> Le formulaire de paiement par facture existe encore pour les vieux liens, mais il
> découpe la même dette en deux enregistrements. Si un client insiste pour payer « cette
> facture », enregistrez-le dans Recevoir un paiement et écrivez le numéro de facture dans
> la note.

## Quand utiliser cet écran

- « De quelle vente vient ce solde ? »
- « Quel âge a cette dette ? »
- Vérifier qu'un règlement a bien soldé le bon compte.

## Erreurs fréquentes

- Payer une facture directement puis payer aussi le solde du client — le client est
  crédité deux fois.
- Lire le total de la liste comme de l'argent dû : un client avec trois factures est compté
  trois fois. Le **solde client** est l'argent dû.

## Voir aussi

- [Recevoir un paiement](help/receive-payment)
- [Liste des paiements reçus](help/repayment-list)
- [Relevé client](help/customer-statement)
