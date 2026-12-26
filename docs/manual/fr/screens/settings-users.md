---
title: Paramètres — Utilisateurs
route: setting/users, setting/adduser, setting/edituser, setting/changepassword
permission: settings.users
summary: Les comptes du personnel, leur rôle, leur point de vente, et la réinitialisation d'un mot de passe.
---

# Paramètres — Utilisateurs

Chaque personne qui se connecte. La vente, la remise et l'erreur portent toutes le
nom du compte : les comptes sont donc personnels — jamais partagés.

## Ajouter un utilisateur

1. **Ajouter un utilisateur** → nom complet, e-mail (c'est l'identifiant de
   connexion), portable.
2. Choisissez le **rôle** — il décide de ce qu'il peut voir et faire.
3. Choisissez le **point de vente** pour le personnel et les responsables : leurs
   rapports et leur stock sont cette branche.
4. Définissez un mot de passe et remettez-le-lui en main propre.

## Modifier

| Changement | Effet |
|---|---|
| Nom | Change ce qui apparaît sur les nouveaux reçus et rapports. L'historique garde l'ancien nom. |
| Rôle | Prend effet au prochain chargement de page de l'intéressé. |
| Point de vente | Change la branche à laquelle appartiennent ses écrans et ses ventes. |
| Mot de passe | Utilisez **Changer le mot de passe** ; l'ancien cesse de fonctionner immédiatement. |

## Suspendre quelqu'un qui est parti

Changez son rôle pour un rôle sans aucune permission, ou supprimez le compte s'il n'a
jamais rien enregistré. **Ne supprimez pas un compte qui a fait des ventes** —
l'historique perdrait son « qui l'a fait ».

## Erreurs fréquentes

- Une seule connexion partagée pour le comptoir : un écart de tiroir ne peut plus
  jamais être tracé.
- Donner les droits d'administration pour éviter de configurer un rôle correctement.
- Changer le point de vente d'un utilisateur en pleine journée : sa caisse ouverte
  peut écrire dans la mauvaise branche.
- Créer un utilisateur sans point de vente — les responsables ne voient alors rien.

## Voir aussi

- [Paramètres — Rôles](help/settings-roles)
- [Paramètres — Points de vente](help/settings-outlets)
