---
title: Boutique en ligne — Commandes
route: shopadmin/orders, shopadmin/order_detail
permission: shop_orders
summary: Les commandes passées sur la boutique côté clients, de la nouvelle à la livrée.
---

# Boutique en ligne — Commandes

Les commandes que les clients ont passées sur le site de la boutique. Elles arrivent
ici, pas dans la Caisse : une commande en ligne est une demande jusqu'à ce que vous
l'acceptiez.

> Cette section n'existe que lorsque la boutique en ligne est activée dans le profil de
> l'entreprise.

## Les états d'une commande

| État | Signification | Étape suivante |
|---|---|---|
| **Nouvelle / en attente** | Passée, pas encore regardée. | Confirmer, ou mettre en attente si le stock manque. |
| **Confirmée** | Vous l'avez acceptée. | Préparer et remettre à la livraison. |
| **Prête / disponible seulement** | Une partie de la commande a pu être servie. | Dire au client ce qui manque. |
| **Expédiée** | Remise au livreur. | Marquer livrée quand elle arrive. |
| **Livrée / retirée** | Terminée. | Rien. |
| **Annulée** | N'aura pas lieu. | Le stock n'est pas touché. |

## Traiter une commande

1. Ouvrez **Commandes** et lisez le client, les articles, les frais de livraison et la
   preuve de paiement.
2. **Confirmer** quand le stock existe — la vente est écrite dans les ventes de la
   boutique, au point de vente défini dans le profil de l'entreprise.
3. Passez à **Livraison** et affectez le livreur.
4. **Marquer expédiée**, puis **Marquer livrée** quand le client l'a.

## Paiements

Les paiements en ligne arrivent dans **Paiements** pour confirmation. Ne confirmez que
quand l'argent est réellement visible sur votre compte ou que la preuve envoyée est
authentique — un paiement confirmé est enregistré comme de l'argent reçu.

## Erreurs fréquentes

- Traiter « commande passée » comme une vente : tant que vous ne confirmez pas, aucun
  stock n'a bougé.
- Confirmer du stock que vous n'avez pas — le client a alors droit à des excuses et à un
  remboursement.
- Expédier sans marquer expédiée : le client n'a jamais son état de suivi, et le rapport
  de livraison a des trous.

## Voir aussi

- [Boutique en ligne — Livraison](help/online-store-shipping)
- [Boutique en ligne — Paiements](help/online-store-payments)
- [Livrer une commande](help/deliver-an-order)
