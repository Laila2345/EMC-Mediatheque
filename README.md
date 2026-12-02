\# EMC-Mediatheque



Application web de gestion d'un réseau de médiathèques développée avec Symfony 7.4, PHP 8.4, Doctrine ORM et MySQL 8.



\## Fonctionnalités



\- Gestion des œuvres, éditions et exemplaires.

\- Gestion des adhérents et abonnements.

\- Gestion des emprunts et réservations.

\- Gestion des bibliothèques et transferts inter-sites.

\- Gestion des contributeurs et des amendes.

\- Back-office d'administration avec EasyAdmin.

\- Authentification et gestion des rôles.



\## Architecture



Le projet utilise une architecture Symfony organisée autour des entités Doctrine, de leurs repositories, des contrôleurs et des fixtures.



Le modèle de données est documenté dans `docs/MODELE.md`.

Les décisions de conception sont documentées dans `docs/DECISIONS.md`.



\## Installation



Prérequis :

\- Docker Desktop

\- Docker Compose



Démarrer les services :



```bash

docker compose up -d --build

```



Installer les dépendances :



```bash

docker compose exec app composer install

```



Appliquer les migrations :



```bash

docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction

```



L'application est accessible sur http://localhost:8000.



Le back-office est accessible sur http://localhost:8000/index.php/admin.



\## Données de démonstration



Deux médiathèques, 100 œuvres, des éditions et exemplaires, 100 adhérents, des abonnements, des emprunts, des réservations, des amendes et des transferts.



\## État du projet



Le niveau 1 couvre le modèle métier, les migrations, les données de démonstration et le back-office CRUD.

