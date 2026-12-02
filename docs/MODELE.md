# Modèle de données — Réseau de médiathèques

## 1. Les principales entités

- **LibrarySite** : représente une médiathèque physique du réseau.
- **Work** : représente le contenu intellectuel d'une œuvre.
- **Edition** : représente une publication précise d'une œuvre, avec son ISBN, son éditeur, son année et sa langue.
- **Copy** : représente un exemplaire physique d'une édition.
- **Contributor** : représente un auteur, traducteur ou illustrateur.
- **WorkContributor** : associe un contributeur à une œuvre avec son rôle.
- **EditionContributor** : associe un contributeur à une édition avec son rôle.
- **User** : représente un compte utilisateur et ses rôles.
- **Member** : représente un adhérent du réseau.
- **SubscriptionPlan** : définit les paramètres d'une formule (nombre maximal de prêts, durée, renouvellements et pénalité journalière).
- **Subscription** : rattache un adhérent à une formule pendant une période donnée.
- **Loan** : représente un emprunt.
- **Reservation** : représente une réservation.
- **Fine** : représente une pénalité.
- **InterSiteTransfer** : représente un transfert entre médiathèques.

## 2. Les relations entre les entités

- Une **Work** peut posséder plusieurs **Edition**. Une édition appartient à une seule œuvre.
- Une **Edition** peut posséder plusieurs **Copy**. Chaque exemplaire appartient à une seule édition.
- Une **LibrarySite** conserve plusieurs **Copy**.
- Une **Work** peut être associée à plusieurs **Contributor** via **WorkContributor**.
- Une **Edition** peut être associée à plusieurs **Contributor** via **EditionContributor**.
- Un **Member** peut effectuer plusieurs **Loan**. Chaque emprunt concerne un seul exemplaire.
- Un exemplaire peut avoir plusieurs emprunts au cours du temps, mais un seul emprunt actif à la fois.
- Un **Member** peut effectuer plusieurs **Reservation**. Chaque réservation concerne une édition et possède un site de retrait.
- Un **Loan** peut générer une **Fine**.
- Un **Copy** peut faire l'objet de plusieurs **InterSiteTransfer**.
- Un **Member** peut avoir plusieurs **Subscription** au cours du temps.
- Un **SubscriptionPlan** peut être associé à plusieurs **Subscription** ; chaque abonnement utilise une seule formule.
- Un **User** peut être associé à un **Member**. Les comptes du personnel peuvent exister sans adhérent associé.

## 3. Diagramme des relations

```mermaid
erDiagram
    LIBRARY_SITE ||--o{ COPY : conserve
    WORK ||--o{ EDITION : possede
    EDITION ||--o{ COPY : comprend
    WORK ||--o{ WORK_CONTRIBUTOR : associe
    CONTRIBUTOR ||--o{ WORK_CONTRIBUTOR : participe
    EDITION ||--o{ EDITION_CONTRIBUTOR : associe
    CONTRIBUTOR ||--o{ EDITION_CONTRIBUTOR : contribue
    MEMBER ||--o{ LOAN : effectue
    COPY ||--o{ LOAN : concerne
    MEMBER ||--o{ RESERVATION : effectue
    EDITION ||--o{ RESERVATION : concerne
    LIBRARY_SITE ||--o{ RESERVATION : retrait
    MEMBER ||--o{ SUBSCRIPTION : possede
    SUBSCRIPTION_PLAN ||--o{ SUBSCRIPTION : definit
    LOAN ||--o| FINE : genere
    COPY ||--o{ INTER_SITE_TRANSFER : transporte
    LIBRARY_SITE ||--o{ INTER_SITE_TRANSFER : origine
    LIBRARY_SITE ||--o{ INTER_SITE_TRANSFER : destination
    USER o|--o| MEMBER : compte
```
