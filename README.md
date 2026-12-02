# EMC-Mediatheque

Application web de gestion d'un réseau de deux médiathèques de quartier, développée dans le cadre du challenge Education Media Company.

**Technologies :** Symfony 7.4, PHP 8.4, MySQL 8, Doctrine ORM, EasyAdmin, Docker et Docker Compose.

## 1. Présentation du projet

EMC-Mediatheque est une application destinée aux bibliothécaires et aux adhérents. Elle permet de centraliser la gestion du catalogue, des exemplaires répartis entre deux sites, des adhérents, des abonnements et des opérations de circulation des documents.

Le projet répond aux cinq niveaux du challenge : modélisation, règles métier, fonctionnalités applicatives, intégration d'une API externe et livraison.

## 2. Réalisation des cinq niveaux

### Niveau 1 — Modéliser

- Modélisation du domaine métier et des relations entre les entités.
- Création des migrations Doctrine.
- Mise en place de données de démonstration.
- Gestion des œuvres, éditions et exemplaires.
- Gestion des adhérents, abonnements et médiathèques.
- Back-office d'administration avec EasyAdmin pour gérer les principaux objets.

### Niveau 2 — Faire respecter les règles

- Application des limites de prêts simultanés selon la formule d'abonnement.
- Gestion des durées de prêt.
- Gestion des réservations et de leur ordre de priorité.
- Prolongation des prêts sous condition d'absence de réservation en attente.
- Gestion des retards et des pénalités.
- Prise en compte des exemplaires perdus ou abîmés.
- Tests automatisés des règles métier.

### Niveau 3 — En faire un produit

- Authentification et gestion des rôles : adhérent, bibliothécaire et administrateur.
- Catalogue public avec recherche.
- Espaces et fonctionnalités adaptés aux différents profils.
- Consultation et suivi des prêts et des réservations.
- Historique des opérations.
- Statistiques de circulation : taux de rotation, documents les plus empruntés et documents jamais empruntés.

### Niveau 4 — S'ouvrir au monde

- Intégration de l'API Open Library.
- Recherche d'informations bibliographiques à partir d'un ISBN.
- Récupération des métadonnées disponibles, notamment le titre, les auteurs, l'éditeur et la couverture.
- Intégration des informations récupérées dans le catalogue.

### Niveau 5 — Livrer

- Environnement conteneurisé avec Docker et Docker Compose.
- Configuration de l'application et de la base de données MySQL.
- Fichier `.env.example` pour préparer la configuration locale.
- Guide d'installation et de démarrage dans `INSTALL.md`.
- Documentation du modèle de données et des choix de conception.
- Dépôt GitHub public permettant de récupérer le projet.

## 3. Questions de conception

Les décisions concernant les choix métier et techniques sont documentées dans :

- `docs/DECISIONS.md`

Les sujets abordés comprennent notamment :
- La distinction entre œuvre et édition.
- Les réservations entre les deux médiathèques.
- La durée de mise de côté d'un document réservé.
- La représentation des auteurs, traducteurs et illustrateurs.
- La gestion des données incomplètes ou différentes provenant d'Open Library.

## 4. Architecture du projet

- `src/` : code source Symfony.
- `templates/` : interfaces Twig.
- `config/` : configuration de l'application.
- `migrations/` : migrations de la base de données.
- `tests/` : tests automatisés.
- `docker/` : configuration Docker.
- `docs/` : documentation fonctionnelle et technique.

## 5. Installation

### Prérequis

- Git
- Docker Desktop
- Docker Compose

### Récupération du projet

```bash
git clone https://github.com/Laila2345/EMC-Mediatheque.git
cd EMC-Mediatheque
```

### Configuration

```powershell
Copy-Item .env.example .env
```

Configurer les variables d'environnement dans `.env`, notamment les identifiants de la base de données et les mots de passe des comptes de démonstration.

### Démarrage des conteneurs

```bash
docker compose up -d --build
```

### Installation des dépendances

```bash
docker compose exec app composer install
```

### Exécution des migrations

```bash
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
```

Pour le chargement des données de démonstration et la création des comptes, suivre les instructions détaillées de `INSTALL.md`.

### Accès à l'application

- Application : http://localhost:8000/login
- Back-office : accessible selon le rôle de l'utilisateur connecté.

## 6. Documentation

- `INSTALL.md` : guide d'installation.
- `docs/MODELE.md` : modèle de données.
- `docs/DECISIONS.md` : décisions de conception.
- `docs/NOTE_CONCEPTUELLE.pdf` : note conceptuelle.
- `docs/Traces_IA_EMC_Mediatheque.zip` : traces liées à l'utilisation de l'IA.

## 7. Dépôt GitHub

[Consulter le dépôt EMC-Mediatheque](https://github.com/Laila2345/EMC-Mediatheque)
