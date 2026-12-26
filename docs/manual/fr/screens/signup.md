---
title: Ouvrir une boutique (inscription)
route: signup, signup/received, signup/submit, signup/status
summary: Le formulaire public qui ouvre un nouveau business — quelques champs, un bouton, et une boutique prête avant que la page se recharge.
---

# Ouvrir une boutique

`/signup` est la page publique où un nouveau business est créé. Personne n'a besoin d'un
compte pour y arriver : le formulaire **est** le compte.

Elle ne vit que sur l'adresse de la plateforme. L'adresse web d'une boutique ne la sert
jamais — vos clients ne peuvent pas tomber sur un formulaire d'inscription depuis votre
vitrine.

## Ce que le formulaire demande

| Champ | Ce que ça devient |
|---|---|
| Nom de l'entreprise | le nom sur le reçu, dans la barre latérale et sur l'accueil de la boutique |
| Adresse de la boutique | l'adresse web de la boutique : `<adresse>.<plateforme>` |
| Votre nom | le nom de l'administrateur (la personne qui répond au téléphone) |
| Téléphone | le numéro de contact du business, imprimé sur les reçus |
| E-mail | le **nom de connexion** du premier administrateur |
| Que vendez-vous ? | le type de boutique — il décide seulement quels écrans s'ouvrent d'abord |
| Mot de passe | le mot de passe du premier administrateur (six caractères ou plus) |

L'adresse de la boutique est suggérée à partir du nom de l'entreprise pendant que vous
tapez. Dès que vous la modifiez vous-même, la suggestion s'arrête et l'adresse est la
vôtre.

Lettres minuscules, chiffres et tirets seulement. `app`, `www`, `admin`, `mail`,
`signup`, `shop`, `billing` et les autres mots de la plateforme sont réservés.

## Ce qui se passe quand vous appuyez sur Créer

1. **La tâche est mise en file** — un enregistrement disant qu'une boutique est due existe
   avant tout le reste, donc rien n'est perdu si la seconde suivante tourne mal.
2. **La boutique est construite immédiatement** — base de données, tables, paramètres, un
   point de vente, le compte administrateur et une catégorie de produits. La réponse
   habituelle est *Votre boutique est prête* avant que la page ait fini de se recharger.
3. **Vous arrivez sur la page d'attente** (`/signup/received?key=<adresse>`). Elle montre
   l'adresse de la boutique et un bouton **Se connecter à ma boutique**.

Si l'étape 2 est lente ou échoue, la page d'attente reste en place et revérifie toutes les
quelques secondes jusqu'à ce que le worker termine la même tâche. Le mot de passe que vous
avez choisi est gardé avec la tâche, donc quand la boutique apparaît, votre propre mot de
passe fonctionne toujours.

## Refus que vous pouvez voir

| Message | Pourquoi |
|---|---|
| *Saisissez le nom de votre entreprise.* | le nom était vide ou d'un caractère |
| *Saisissez une adresse e-mail valide* | l'e-mail est le nom de connexion, il est donc vérifié d'abord |
| *Saisissez un numéro de téléphone joignable* | chiffres, espaces, `+`, `-` ou parenthèses, 7 à 20 caractères |
| *Choisissez un mot de passe d'au moins 6 caractères.* | trop court |
| *Les deux mots de passe ne correspondent pas.* | le champ de répétition diffère |
| *L'adresse de la boutique doit faire 2 à 30 caractères…* | une majuscule, une espace ou un symbole |
| *Cette adresse est réservée.* | c'est un mot de la plateforme (voir ci-dessus) |
| *Cette adresse de boutique est déjà prise.* | un autre business répond déjà à cette adresse |
| *Une boutique est déjà inscrite avec cet e-mail.* | une boutique par nom de connexion ; connectez-vous, ou contactez l'assistance |

## Une fois la boutique prête

- Vous êtes le **super administrateur** du nouveau business, pas un opérateur de la
  plateforme. Rien n'est à configurer d'abord — la boutique est déjà utilisable.
- L'essai démarre le jour où la boutique est créée. À la fin, une formule payante la garde
  en activité ; voir [Abonnement et facturation](help/subscription).
- La boutique est vide à dessein : une catégorie, aucun produit. Ajoutez des produits
  depuis **Produits** ; voir [Produits](help/products).
