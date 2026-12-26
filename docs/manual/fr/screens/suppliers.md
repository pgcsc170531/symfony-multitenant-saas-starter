---
title: Fournisseurs
route: setting/suppliers, setting/supplier_ledger, setting/addsupplier, setting/editsupplier
permission: settings.suppliers
summary: À qui vous achetez, ce que vous leur devez, et comment les payer.
---

# Fournisseurs

Le registre des personnes et entreprises à qui vous achetez du stock, avec un grand
livre par fournisseur.

## La liste

- Cherchez un fournisseur par nom ou téléphone.
- **À payer** est ce que vous lui devez en ce moment.
- **Soldé** veut dire que rien n'est en attente.
- **Ajouter** et **Modifier** utilisent la même permission que la lecture de la liste.

## Le grand livre d'un fournisseur

Ouvrez un fournisseur pour voir :

| Colonne | Signification |
|---|---|
| Date | Quand la marchandise ou le paiement a été enregistré. |
| Achat | Stock acheté (augmente ce que vous devez). |
| Paiement | Argent versé (diminue ce que vous devez). |
| Solde | Total courant. |

**Enregistrer un paiement** demande le montant, le **mode**, et la **date à laquelle
l'argent a quitté la boutique** — pas toujours aujourd'hui, et c'est cette date que
les rapports de caisse utilisent.

**Imprimer le reçu** produit un reçu de paiement fournisseur pour leurs dossiers.

## Paiements partiels

Normaux et attendus. Payez la moitié maintenant, le grand livre garde le reste dû, et
le chiffre « Dû au fournisseur » du tableau de bord suit.

## Erreurs fréquentes

- Enregistrer un paiement le jour où vous avez *décidé* de payer au lieu du jour où
  l'argent est parti. Les rapports de caisse ne concordent alors plus avec la banque.
- Payer un fournisseur deux fois parce que la première écriture n'apparaissait pas
  dans la liste — vérifiez le grand livre avant de payer de nouveau.
- Supprimer un fournisseur qui a un historique. L'historique est ce qui prouve le
  solde ; le système le garde.

## Voir aussi

- [Bons de commande](help/purchase-order)
- [Lire les chiffres](help/read-the-numbers)
