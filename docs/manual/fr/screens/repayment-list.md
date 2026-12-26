---
title: Liste des paiements reçus
route: debit/deposit_today, debit/repayment_list
permission: debit.deposit_list
summary: Chaque paiement reçu contre les soldes des clients — ceux du jour, ou toute période.
---

# Liste des paiements reçus

L'argent que les clients ont versé contre leurs soldes. C'est l'écriture derrière le
chiffre « Règlements » du tableau de bord et la note de bas de page du rapport des
ventes.

## La lire

| Colonne | Signification |
|---|---|
| Date / heure | Quand l'argent a été enregistré. |
| Client | Qui a payé. |
| Description | Le numéro de reçu (`RCP000123`) et la note tapée à l'encaissement. |
| Mode | Espèces, virement, carte… |
| Reçu par | L'employé qui l'a encaissé. |
| Montant | Combien. |
| Imprimer | Ouvre le reçu imprimable de ce paiement. |

Le **total** en bas est l'argent des règlements pour la période — ce n'est *pas*
l'argent des ventes, et c'est pourquoi il est rapporté à part du rapport des ventes.

## Filtres

- Aujourd'hui (par défaut) ou une plage de dates.
- Les filtres vivent dans la barre d'adresse : un favori ou un lien envoyé au comptable
  ouvre exactement la même plage.

## Modifier ou annuler

Seul le **super administrateur** voit le bouton Supprimer ici, et lui seul peut appeler
les points d'entrée derrière. Supprimer est une **suppression douce** : la ligne reste
dans le grand livre, marquée annulée, et cesse de compter dans le solde du client. Un
reçu annulé peut être remis — le rétablissement s'écrit sur la même ligne, donc le reçu
montre les deux mouvements.

> Annulez un paiement quand il a été enregistré par erreur. Ne le « corrigez » pas en
> enregistrant un second paiement négatif — cela laisse deux lignes fausses au lieu
> d'une.

## Erreurs fréquentes

- Lire cette liste comme des « ventes ». Un règlement solde un solde **ancien** ; la
  vente à laquelle il se rapporte a été enregistrée quand le client a acheté.
- Attendre qu'un avoir utilisé à la caisse apparaisse ici. Payer *avec* un avoir
  déplace l'argent à l'intérieur du compte du client — ce n'est pas un règlement.

## Voir aussi

- [Recevoir un paiement](help/receive-payment)
- [Relevé client](help/customer-statement)
- [Rapport des ventes](help/sales-report)
