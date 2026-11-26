#!/bin/sh
# Runs once, on the first start of an empty mysql_data volume.
# Creates the database the Pest suite uses (see backend/phpunit.xml)
# and gives the app user access to it.
set -e

mysql --protocol=socket -uroot -p"$MYSQL_ROOT_PASSWORD" <<SQL
CREATE DATABASE IF NOT EXISTS drop_testing;
GRANT ALL PRIVILEGES ON drop_testing.* TO '$MYSQL_USER'@'%';
SQL
