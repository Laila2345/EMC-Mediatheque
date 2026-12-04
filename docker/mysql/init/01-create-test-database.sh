#!/bin/bash
# Exécuté par l'image MySQL au premier démarrage (volume vide).
# Crée la base de test utilisée par les tests d'intégration (suffixe _test
# ajouté par config/packages/doctrine.yaml en environnement test) et donne
# les droits à l'utilisateur de l'application.
set -e

mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${MYSQL_DATABASE}_test\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${MYSQL_DATABASE}_test\`.* TO '${MYSQL_USER}'@'%';
FLUSH PRIVILEGES;
SQL
