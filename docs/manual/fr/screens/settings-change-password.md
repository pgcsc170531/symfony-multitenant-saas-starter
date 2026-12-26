---
title: Changer le mot de passe
route: setting/changepassword
summary: Changer votre propre mot de passe, ou réinitialiser celui d'un autre si vous gérez les utilisateurs.
---

# Changer le mot de passe

L'écran a trois cases quand vous changez **votre propre** mot de passe, et deux quand
vous réinitialisez celui de **quelqu'un d'autre**.

## Changer votre propre mot de passe

1. Ouvrez-le depuis le menu sous votre nom (en haut à droite), ou depuis **Utilisateurs
   → Changer le mot de passe** sur votre propre ligne.
2. Tapez votre **mot de passe actuel**. Sans lui rien n'est enregistré — c'est ce qui
   empêche quelqu'un d'utiliser votre caisse laissée sans surveillance pour vous
   verrouiller dehors.
3. Tapez le nouveau mot de passe deux fois.
4. Appuyez sur **Mettre à jour**. Vous restez connecté ; le nouveau mot de passe est
   celui que vous utiliserez la prochaine fois.

Aucune règle n'impose une longueur minimale, mais les mots de passe qui survivent à un
comptoir chargé sont longs et ne sont ni un prénom ni une date. Notez-le quelque part
de sûr avant de le changer — personne dans le logiciel ne peut vous le relire.

## Réinitialiser le mot de passe d'un autre

Un responsable ou un administrateur peut réinitialiser le mot de passe d'un caissier
sans connaître l'ancien (le formulaire n'a alors pas de case *Mot de passe actuel*).
Qui vous pouvez réinitialiser suit la même règle que l'écran Utilisateurs :

| Votre rôle | Vous pouvez réinitialiser |
|---|---|
| Super administrateur | n'importe qui |
| Administrateur (rôle 2) | les utilisateurs de votre propre point de vente, jamais un super administrateur |
| Personnel | vous-même seulement |

Après une réinitialisation, dites le nouveau mot de passe à la personne en face d'elle
et faites-la le changer de nouveau. Toute autre tentative d'ouvrir l'écran d'un autre
compte est refusée, quoi qu'on tape dans la barre d'adresse.

## Erreurs fréquentes

- Verr Maj activée : les mots de passe distinguent les majuscules.
- Les deux nouvelles cases ne correspondent pas : l'écran le dit et rien n'est
  enregistré.
- Réinitialiser le mot de passe du propriétaire en tant qu'administrateur : ce compte
  est hors de portée à dessein — demandez à un super administrateur.

## Voir aussi

- [Paramètres — Utilisateurs](help/settings-users)
- [Se connecter](help/login)
