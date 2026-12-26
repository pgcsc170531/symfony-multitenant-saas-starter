---
title: Factures ouvertes (paniers en attente)
route: sales/opened_bill
permission: sales.opened_bill
reviewed: 2026-11-29 15:08
summary: Les factures mises en attente — pas des ventes, rien de dû, rien de sorti du stock.
---

# Factures ouvertes

Des paniers enregistrés pour plus tard avec **Mettre en attente** sur la caisse.
Une facture en attente n'est **pas une vente**.

## Ce qu'une attente n'est pas

- Elle ne réduit pas le stock.
- Elle n'apparaît ni dans les ventes, ni dans le rapport des ventes, ni dans le
  solde du client.
- Elle n'est pas payée, même si un avoir y figure.

Le moment où elle compte, c'est quand vous la terminez comme une vente.

## Utiliser cet écran

| Action | Résultat |
|---|---|
| Ouvrir une facture | Revient à la caisse avec le panier restauré exactement comme il était. |
| La terminer | Encaissez comme d'habitude — l'attente se clôt d'elle-même. |
| Supprimer | Retire une attente périmée. Ne touche ni au stock ni à l'argent. |

Les factures en attente sont par point de vente : une caisse d'une branche ne peut
pas tirer dans son comptoir la facture en attente d'une autre branche, mais le
siège peut les voir toutes.

## Quand mettre en attente, et quand non

| Situation | À faire |
|---|---|
| Le client est retourné chercher quelque chose | **Mettre en attente** |
| Le client veut un papier pour réfléchir | **Mettre en attente**, imprimer le bon d'attente |
| Le client a payé et repassera plus tard | **Vendez maintenant**, puis gardez les marchandises physiquement — une attente n'est pas un reçu |
| Une table mange encore (restaurant) | **Mettre en attente** |

## Erreurs fréquentes

- Remettre le bon d'attente à un client comme preuve de paiement. Le papier dit
  *Bon de commande*, pas *Reçu de paiement*.
- Laisser des attentes ouvertes des semaines — elles encombrent la liste et les
  prix ont pu changer. Terminez-les ou supprimez-les.
- Mettre en attente alors que la caisse est hors ligne : le logiciel le refuse,
  parce que les factures en attente vivent sur le serveur. Terminez la vente, ou
  écrivez-la sur papier.

## Voir aussi

- [Caisse](help/pos)
- [Liste des ventes](help/sales-list)
