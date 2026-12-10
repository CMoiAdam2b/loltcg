# Documentation du projet LoLTCG

## Stack technique

Ce projet est basé sur Symfony 6.4 avec les technologies suivantes :
- PHP 8.2+
- Symfony Framework (6.4)
- Doctrine ORM avec PostgreSQL
- Twig pour le rendu des vues
- Bootstrap pour le design frontend

## Base de données

La base de données utilise PostgreSQL et est configurée via Doctrine ORM.

### Entités principales

Les entités suivantes ont été identifiées dans le projet :

1. **User** - Représente les utilisateurs du jeu
2. **Card** - Cartes du jeu avec leurs caractéristiques (attaque, PV, mana, etc.)
3. **BattleMatch** - Enregistre les combats effectués par les utilisateurs
4. **Deck** - Jeux de cartes créés par les utilisateurs
5. **Booster** - Paquets de cartes à acheter
6. **Potion** - Objets utilisables pendant les combats
7. **UserCard** - Cartes possédées par les utilisateurs
8. **UserPotion** - Potions possédées par les utilisateurs
9. **BotDeck** - Jeux de cartes des bots adverses

### Moteur de combat

Le moteur de combat est implémenté dans le service `BattleService` :

#### Fonctionnalités principales

1. **Création d'une partie 4v4**
   - Le joueur sélectionne un deck de 4 champions
   - Un bot adverse est généré aléatoirement ou selon une région spécifique
   - Les champions sont mis en équipe avec leurs statistiques calculées

2. **Système de combat tour par tour**
   - Chaque tour, le joueur peut choisir entre :
     - Attaquer (attaque basique)
     - Utiliser une compétence (skill)
     - Utiliser une ultimate
     - Utiliser une potion
     - Changer de champion

3. **Système de synergies**
   - Si un joueur a plusieurs champions d'une même région, une synergie est activée
   - Cela augmente les dégâts de 10% par défaut

4. **Système de mana et de compétences**
   - Chaque champion possède des compétences basiques et une ultimate
   - Les compétences consomment du mana
   - L'ultimate a un cooldown (3 tours par défaut)

5. **Système de boucliers**
   - Les champions peuvent recevoir des boucliers qui absorbent les dégâts
   - Les boucliers sont perdus avant les PV

6. **Système de potions**
   - Différents types de potions :
     - Soins (PV)
     - Récupération de mana
     - Bouclier
     - Dégâts directs sur l'adversaire

7. **IA du bot**
   - Le bot choisit aléatoirement entre attaquer, utiliser une compétence ou une ultimate
   - La probabilité d'utilisation des compétences et ultimates est configurable

8. **Gestion des récompenses**
   - Le service `BattleRewardService` gère les gains de pièces selon le résultat du combat
   - Différents niveaux de difficulté (Facile, Normal, Boss)

#### Mécaniques spécifiques

- **Critiques** : 12% de chance d'infliger 1.35x les dégâts
- **Variance de dégâts** : ±8% par rapport à la valeur de base
- **Régénération de mana** : 10% du mana maximum par tour
- **Récompenses pour élimination** : +2 mana par adversaire éliminé

#### Services principaux

1. **BattleService** - Gère toute la logique de combat
2. **BattleRewardService** - Gère les récompenses de combat

#### Contrôleurs

- **BattleController** - Gère les requêtes liées aux combats
- **CardController** - Gère les requêtes liées aux cartes
- **DeckController** - Gère les requêtes liées aux decks

## Configuration

Le projet utilise le fichier `.env` pour la configuration de base, avec :
- URL de base de données PostgreSQL
- Paramètres de sécurité
- Paramètres de l'application

## Architecture

L'architecture suit les bonnes pratiques Symfony :
- Contrôleurs légers qui déléguent aux services
- Services spécifiques pour chaque fonctionnalité
- Entités Doctrine pour la persistance
- Utilisation des attributs Symfony pour les annotations