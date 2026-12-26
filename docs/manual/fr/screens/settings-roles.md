---
title: Paramètres — Rôles et autorisations
route: setting/roles
permission: settings.roles
summary: Ce que chaque rôle peut voir et faire — la matrice des autorisations.
---

# Paramètres — Rôles et autorisations

Un rôle est un ensemble nommé d'autorisations. Les utilisateurs reçoivent un rôle ; le
rôle décide de ce que le logiciel les laisse faire.

## La matrice

Chaque ligne est un module ; chaque colonne est une action (**Voir**, **Ajouter**,
**Modifier**, **Supprimer**, ou une action **Spéciale** comme *Recevoir un paiement* ou
*Appliquer une remise*).

Cochez ce dont le rôle a besoin. Le système revérifie la même autorisation sur le
serveur pour chaque écriture : masquer un bouton n'est donc jamais la seule protection.

## Rôles par défaut

| Rôle | Usage typique |
|---|---|
| **Super administrateur** | Tout, y compris modifier/supprimer une vente terminée et annuler un reçu. |
| **Administrateur** | Fait tourner la boutique : prix, stock, achats, paramètres (sauf les actions réservées au propriétaire). |
| **Responsable** | Ventes, inventaire physique, rapports, réception des paiements — pas l'édition des rôles. |
| **Personnel** | La caisse seulement. |
| **Livreur** | Les livraisons de la boutique en ligne. |

## Des autorisations qui méritent réflexion

| Autorisation | À donner à | Pourquoi |
|---|---|---|
| `pos.discount` | Des caissiers de confiance | La remise est le moyen le plus simple de perdre de la marge. |
| `pos.price_adjust` | Des superviseurs | Changer le prix d'une ligne est une remise déguisée. |
| `sales.edit` | Personne par défaut | Modifier une vente réécrit l'historique. |
| `debit.receive_payment` | Qui manie l'argent | Cela change les soldes des clients. |
| `settings.roles` | Super administrateur seulement | Un rôle peut s'accorder n'importe quoi. |

## Modifier un rôle sans risque

1. Regardez d'abord les **Utilisateurs** sur ce rôle — cela montre combien de personnes
   vous changez.
2. Changez un module à la fois.
3. Demandez à l'utilisateur concerné de recharger ; les autorisations s'appliquent au
   prochain chargement de page.

## Supprimer un rôle

- Les cinq rôles intégrés (Super administrateur, Administrateur, Responsable, Personnel,
  Livreur) n'ont pas de bouton **Supprimer** : le logiciel lui-même s'appuie dessus.
- Un rôle qui a encore des utilisateurs ne peut pas être supprimé non plus — l'écran le
  refuse et dit combien de comptes y sont. Déplacez ces utilisateurs vers un autre rôle
  d'abord, puis supprimez-le. Supprimer un rôle encore utilisé les laisserait sans aucune
  autorisation.
- Quand vous supprimez un rôle inutilisé, ses autorisations cochées partent avec lui.

## Erreurs fréquentes

- Donner au **Personnel** l'autorisation `receive_payment` pour qu'il « aide au
  comptoir » — maintenant n'importe qui peut changer les soldes.
- Créer un rôle avec Voir mais sans Ajouter, puis se demander pourquoi le bouton manque.
- Supprimer un rôle que des utilisateurs ont encore.

## Voir aussi

- [Paramètres — Utilisateurs](help/settings-users)
- [Caisse](help/pos)
