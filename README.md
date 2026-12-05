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
| Visiteur | Catalogue public avec recherche (titre, sous-titre, description, type, auteur), fiche d'ouvrage avec éditions et disponibilité par médiathèque |
| Adhérent | Espace personnel (emprunts, amendes à régler, réservations, formule d'abonnement), réservation d'une édition avec choix du site de retrait, annulation, email quand un exemplaire est mis de côté |
| Bibliothécaire | Comptoir : emprunt (n° d'adhérent + code d'exemplaire), retour avec calcul de l'amende, prolongation, exemplaire perdu ou abîmé, file de réservations ; encaissement des amendes ; transferts entre sites (demande, expédition, réception, avec propositions pour les réservations à acheminer) ; import Open Library par ISBN |
| Administrateur | Back-office EasyAdmin (catalogue, adhérents, abonnements), statistiques (taux de rotation, plus empruntés, jamais empruntés), emprunts et réservations en consultation, accès au comptoir |

Les opérations passent par deux services métier :

- `App\Service\LoanManager` : emprunts, retours, prolongations, réservations, amendes ;
- `App\Service\TransferManager` : transferts entre médiathèques (DEMANDE → EN_TRANSIT → RECU, annulation possible avant expédition ; un exemplaire en transit ne peut pas être prêté).

Règles appliquées :

- nombre de prêts simultanés, durée de prêt et nombre de prolongations selon la formule d'abonnement ;
- verrou sur l'exemplaire pendant l'emprunt : deux prêts simultanés du même exemplaire sont impossibles ;
- file d'attente : chaque exemplaire disponible est mis de côté 48 h pour le réservant suivant, dans l'ordre d'arrivée ; personne d'autre ne peut l'emprunter pendant ce délai ; l'adhérent est prévenu par email ;
- prolongation refusée si quelqu'un attend le document ;
- amende de retard selon la formule ; exemplaire perdu ou abîmé retiré de la circulation.

**Tâche planifiée** : la commande `app:circulation:update` passe en retard les emprunts échus, fait expirer les mises de côté dépassées et sert la file d'attente. Le service `scheduler` de `compose.yaml` la lance toutes les heures ; elle peut aussi être lancée à la main :

```bash
docker compose exec app php bin/console app:circulation:update
```

**Emails** : en développement, ils sont capturés par Mailpit, consultable sur http://localhost:8025. En production, il suffit de renseigner `MAILER_DSN`.

Dans le back-office, les emprunts et réservations sont en lecture seule, pour qu'aucune saisie ne contourne ces règles.

## 7. Tests

```bash
docker compose exec app php bin/phpunit --testdox
```

- `tests/Service/LoanManagerTest.php` et `tests/Service/TransferManagerTest.php` : tests unitaires des règles (prêt, retour, prolongation, réservation, amendes, retards, transferts).
- `tests/Integration/ConcurrentLoanTest.php` : deux connexions MySQL tentent d'emprunter le même exemplaire en même temps ; un seul prêt est accepté.
- `tests/Integration/ReservationQueueTest.php` : file d'attente sur une vraie base (premier réservant servi, mise de côté expirée, plusieurs exemplaires, email envoyé).
- `tests/Functional/CirculationPagesTest.php` : parcours dans le navigateur de test (réservation et annulation par un adhérent, emprunt au comptoir, encaissement d'une amende, transfert complet, droits d'accès).

## 8. Ce qui reste à faire

- Paiement en ligne des amendes : le règlement est aujourd'hui saisi au comptoir.
- Envoi asynchrone des emails (Symfony Messenger) : l'envoi est synchrone ; un échec est journalisé sans bloquer la circulation.
- Rappels automatiques avant la date de retour (seule la mise à disposition d'une réservation est notifiée).
- Statistiques par médiathèque et export des données du back-office.
- Tests de bout en bout dans un vrai navigateur (les tests fonctionnels utilisent le client HTTP de Symfony, sans JavaScript).

## 9. Documentation

- `INSTALL.md` : guide d'installation.
- `docs/MODELE.md` : modèle de données.
- `docs/DECISIONS.md` : décisions de conception.
- `docs/NOTE_CONCEPTUELLE.pdf` : note conceptuelle.
- `docs/Traces_IA_EMC_Mediatheque.zip` : traces d'utilisation de l'IA pour le premier rendu (2 décembre 2026).
- `docs/Traces_IA_EMC_Mediatheque_v2.zip` : traces de la reprise après le retour (4 et 5 décembre 2026) : déroulé, erreurs corrigées, résultats des tests et captures. Contient aussi la première archive.

## 10. Dépôt GitHub

[Consulter le dépôt EMC-Mediatheque](https://github.com/Laila2345/EMC-Mediatheque)
