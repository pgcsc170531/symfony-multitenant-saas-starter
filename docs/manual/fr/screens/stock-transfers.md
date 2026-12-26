---
title: Transferts de stock
route: stock_transfers
permission: stock.transfer.view
summary: Déplacer du stock entre un siège et ses succursales — l'expéditeur envoie, le destinataire confirme.
---

# Transferts de stock

Un **transfert** déplace de la marchandise entre un siège et ses propres succursales
(liens de succursale). Ce n'est ni une vente ni un achat. Les entreprises indépendantes
utilisent l'approvisionnement par la Caisse, pas les transferts :

- aucune vente n'est enregistrée chez l'un ou l'autre,
- aucun bon de commande, grand livre fournisseur ou grand livre client n'est créé,
- la valeur de la ligne n'est affichée que pour l'évaluation (`quantité × coût
  unitaire`).

Le stock quitte l'expéditeur quand le transfert est **expédié** et n'entre chez le
destinataire que lorsque celui-ci le **confirme**.

## Créer un transfert

Appuyez sur **Nouveau transfert** et choisissez :

| Champ | Signification |
|---|---|
| Entreprise liée | Le siège ou la succursale qui recevra la marchandise. |
| Point de vente | Le point de vente d'où le stock sort. |
| Note | Référence facultative pour les personnes qui manipulent la marchandise. |
| Produits | Une ligne par produit : produit, quantité envoyée et coût unitaire. Le coût prend par défaut le prix d'achat du produit et peut être changé. |

**Enregistrer le brouillon** stocke le transfert. Il ne bouge aucun stock tant qu'il n'est
pas expédié.

## Expédition et réception

1. **Expédier** (expéditeur) retire les quantités du point de vente choisi et écrit le
   journal des mouvements. L'expédition est refusée si le point de vente n'a pas assez de
   stock. Le statut devient *Expédié*.
2. L'entreprise destinataire tire le transfert lors de sa vérification planifiée suivante
   (`branch:pull`). Il apparaît dans sa liste comme un transfert **Entrant** en attente de
   réception.
3. **Confirmer la réception** (destinataire) choisit le point de vente de réception et la
   quantité reçue sur chaque ligne. Saisir moins que la quantité envoyée enregistre un
   **manquant** ; c'est la quantité reçue qui entre en stock.
4. La vérification de statut suivante de l'expéditeur (`branch:poll-status`) marque le
   transfert *Reçu*.

Un transfert expédié et non reçu peut être **annulé** par l'expéditeur : les quantités
envoyées reviennent à son point de vente et le destinataire voit l'annulation lors de son
prochain tirage. Un transfert reçu ne peut pas être annulé.

## Voir aussi

- [Branches et liens d'approvisionnement](help/branches)
- [Inventaire](help/inventory)
- [Mouvement des produits](help/product-movement)
