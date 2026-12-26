---
title: Modifier une vente et journal des modifications
route: pos/edit_sale, pos/sale_edits, sales/sale_edits_list, pos/updatesale
permission: sales.edit
summary: Le propriétaire peut corriger une vente terminée, et chaque correction est enregistrée dans le journal des ventes modifiées.
---

# Modifier une vente et journal des modifications

Une vente terminée ne peut être corrigée que par le **propriétaire**. L'écran s'ouvre
depuis le bouton **Modifier la vente** du reçu (`/pos/edit_sale?id=<sale>`). La
modification n'est pas effacée — chaque modification écrit une ligne dans le **Journal des
ventes modifiées**.

## Corriger une vente

1. Ouvrez le reçu de la vente et appuyez sur **Modifier la vente**.
2. Changez les quantités avec **− / +** ou tapez dans la case de quantité. Retirez une
   ligne avec **×**. Ajoutez un produit avec la recherche **Ajouter un produit**.
3. Lisez l'**Impact sur le solde** avant d'enregistrer :

| Chiffre | Signification |
|---|---|
| Ancien total | Ce que la vente valait avant la modification |
| Déjà payé | L'argent déjà enregistré sur la vente |
| Nouveau total | Le total modifié (la remise d'origine de la vente est conservée) |
| Différence | Nouveau total moins ancien total |

4. Choisissez comment régler la différence d'une vente payée :

| Différence | Choix | Résultat |
|---|---|---|
| Plus élevée | **Encaisser la différence maintenant au comptoir** | Enregistre un paiement dans le mode choisi et garde la vente entièrement payée |
| Plus élevée | **Ajouter la différence au solde du client** | La vente devient partiellement impayée ; encaissez-la plus tard avec Recevoir un paiement |
| Plus basse | **La garder comme avoir client** | Le montant payé reste tel qu'encaissé |
| Plus basse | **Rembourser la différence en espèces** | Le montant enregistré comme payé est réduit au nouveau total |

Une vente impayée (à crédit) n'a besoin d'aucun choix : le solde dû du client se déplace
simplement de la différence entre l'ancien et le nouveau total.

5. Appuyez sur **Enregistrer les modifications**. Le reçu se rouvre avec les nouveaux
   chiffres.

## Journal des ventes modifiées

**Ventes → Journal des ventes modifiées** (`/pos/sale_edits`) liste chaque modification,
la plus récente en premier : la vente, le client, le point de vente, qui l'a modifiée,
l'ancien et le nouveau total, la différence, et un bloc **Voir** montrant les articles
avant et après la modification ainsi que la façon dont la différence a été réglée.

> Le stock est corrigé avec la vente : les anciennes lignes sont remises en rayon et les
> lignes modifiées en sont ressorties, dans la même transaction.

## Qui peut faire quoi

| Action | Permission |
|---|---|
| Modifier une vente et ouvrir le journal | Super administrateur (rôle 1) |

## Voir aussi

- [Caisse](help/pos)
- [Liste des ventes](help/sales-list)
- Recevoir un paiement (l'argent contre le solde d'un client)
