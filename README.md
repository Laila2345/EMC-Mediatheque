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

```bash
git clone https://github.com/Laila2345/EMC-Mediatheque.git
cd EMC-Mediatheque
cp .env.example .env          # PowerShell : Copy-Item .env.example .env
docker compose up -d --build
```

Au premier démarrage, le conteneur installe les dépendances, applique les migrations et charge les données de démonstration (base vide uniquement). Détails, comptes de démonstration et dépannage : `INSTALL.md`.

- Application : http://localhost:8000
- Connexion : http://localhost:8000/login

## 6. Ce qui fonctionne

| Rôle | Fonctionnalités |
|---|---|
| Visiteur | Catalogue public avec recherche (titre, sous-titre, description, type, auteur), fiche d'ouvrage avec éditions et disponibilités |
| Adhérent | Espace personnel (emprunts en cours, historique, réservations, abonnements), réservation d'une édition avec choix du site de retrait, annulation d'une réservation |
| Bibliothécaire | Emprunt au comptoir (n° d'adhérent + code d'exemplaire), retour avec calcul automatique de l'amende, prolongation, exemplaire déclaré perdu ou abîmé, suivi des retards et des réservations, import Open Library par ISBN (à l'unité ou par lot de 20) |
| Administrateur | Back-office EasyAdmin (catalogue, adhérents, abonnements), statistiques (taux de rotation, plus empruntés, jamais empruntés), emprunts et réservations en consultation |

Toutes les opérations de circulation passent par `App\Service\LoanManager`, qui applique les règles du niveau 2 :

- nombre de prêts simultanés et durée de prêt selon la formule d'abonnement ;
- verrou sur l'exemplaire pendant l'emprunt : deux prêts simultanés du même exemplaire sont impossibles ;
- file d'attente : au retour, le premier réservant est notifié et l'exemplaire lui est réservé 48 h ; personne d'autre ne peut l'emprunter pendant ce délai ;
- prolongation refusée si quelqu'un attend le document ;
- amende de retard selon la formule, exemplaire perdu ou abîmé retiré de la circulation.

Dans le back-office, les emprunts et réservations sont en lecture seule, pour qu'aucune saisie ne contourne ces règles.

## 7. Tests

```bash
docker compose exec app php bin/phpunit
```

- `tests/Service/LoanManagerTest.php` : tests unitaires des règles de prêt, retour, prolongation, réservation et pénalités.
- `tests/Integration/ConcurrentLoanTest.php` : deux connexions MySQL tentent d'emprunter le même exemplaire en même temps ; un seul prêt est accepté.
- `tests/Integration/ReservationQueueTest.php` : le premier réservant est servi au retour du document, et une mise de côté expirée ne bloque plus les autres adhérents.

## 8. Ce qui reste à faire

- Interface des transferts entre sites : le modèle `InterSiteTransfer` et les données de démonstration existent, mais il n'y a pas encore d'écran pour créer et suivre un transfert.
- Paiement des amendes : les amendes sont créées et listées, mais leur règlement n'est pas encore saisissable dans l'interface.
- Tâches planifiées : le passage automatique en retard et l'expiration des mises de côté sont aujourd'hui évalués au moment des opérations (emprunt, retour) plutôt que par une tâche planifiée.
- Notifications par e-mail des réservations disponibles (aujourd'hui visibles dans l'espace adhérent).
- Tests fonctionnels des écrans (les règles sont testées au niveau du service).

## 9. Documentation

- `INSTALL.md` : guide d'installation.
- `docs/MODELE.md` : modèle de données.
- `docs/DECISIONS.md` : décisions de conception.
- `docs/NOTE_CONCEPTUELLE.pdf` : note conceptuelle.
- `docs/Traces_IA_EMC_Mediatheque.zip` : traces liées à l'utilisation de l'IA.

## 10. Dépôt GitHub

[Consulter le dépôt EMC-Mediatheque](https://github.com/Laila2345/EMC-Mediatheque)
