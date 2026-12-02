# Guide d'installation — EMC-Mediatheque



## 1. Présentation



EMC-Mediatheque est une application web de gestion d'un réseau de médiathèques.



**Technologies :**

- Symfony 7.4

- PHP 8.4

- MySQL 8

- Doctrine ORM

- EasyAdmin

- Docker et Docker Compose



## 2. Prérequis



- Windows, Linux ou macOS

- Docker Desktop (ou Docker Engine)

- Docker Compose

- Git



## 3. Récupération du projet



```bash

git clone URL\_DU\_DEPOT

cd EMC-Mediatheque

```



Remplacer `URL\_DU\_DEPOT` par l'adresse du dépôt GitHub.



## 4. Configuration



Créer le fichier `.env` à partir du modèle :



```powershell

Copy-Item .env.example .env

```



Configurer les variables `APP\_SECRET`, `MYSQL\_DATABASE`, `MYSQL\_USER`, `MYSQL\_PASSWORD` et `MYSQL\_ROOT\_PASSWORD`.



Ne jamais publier le fichier `.env` sur GitHub.



## 5. Démarrage



```bash

docker compose up -d --build

docker compose ps

```



## 6. Dépendances



```bash

docker compose exec app composer install

```



## 7. Migrations



```bash

docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction

```



## 8. Données de démonstration



Sur une base neuve uniquement :



```bash

docker compose exec app php bin/console doctrine:fixtures:load --no-interaction

```



**Attention :** cette commande peut supprimer les données existantes. Ne pas l'exécuter sur une base contenant des données à conserver.



## 9. Accès à l'application



- Application : http://localhost:8000

- Catalogue : http://localhost:8000/index.php/catalogue

- Connexion : http://localhost:8000/index.php/login

- Administration : http://localhost:8000/index.php/admin

- Espace adhérent : http://localhost:8000/index.php/mon-espace

- Espace bibliothécaire : http://localhost:8000/index.php/bibliothecaire



## 10. Comptes de démonstration



Après chargement des fixtures :



| Profil | Identifiant | Mot de passe |

|---|---|---|

| Administrateur | admin@example.com | Admin2026!ChangeMe |

| Bibliothécaire | bibliothecaire@example.com | Biblio2026!ChangeMe |

| Adhérent | membre001@example.com | Password123! |



Ces identifiants sont destinés à la démonstration locale.



## 11. Importation Open Library



L'application permet d'importer des ouvrages à partir d'un ISBN via l'API Open Library. Une connexion Internet est nécessaire.



## 12. Commandes utiles



```bash

docker compose logs -f

docker compose ps

docker compose exec app php bin/console doctrine:schema:validate

docker compose exec app php bin/phpunit

docker compose down

```



Ne pas utiliser `docker compose down -v` si les données MySQL doivent être conservées.



## 13. Architecture



- `src/Entity` : entités métier.

- `src/Repository` : accès aux données.

- `src/Controller` : contrôleurs.

- `src/Service` : logique métier.

- `src/DataFixtures` : données de démonstration.

- `migrations` : migrations de base de données.

- `templates` : vues Twig.

- `tests` : tests automatisés.

- `docker` : configuration Docker.

- `docs` : documentation technique.

