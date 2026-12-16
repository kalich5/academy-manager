#!/usr/bin/env bash
# Installs WordPress core (release ZIP) and the WordPress PHPUnit test library for integration tests.
# Usage: bin/install-wp-tests.sh <db-name> <db-user> <db-pass> <db-host> [wp-version|latest]
# Then run: WP_TESTS_DIR=$WP_DEVELOP_DIR/tests/phpunit vendor/bin/phpunit
set -euo pipefail

DB_NAME=$1
DB_USER=$2
DB_PASS=$3
DB_HOST=$4
WP_VERSION=${5:-latest}
TMP=${TMPDIR:-/tmp}
WP_CORE_DIR=${WP_CORE_DIR:-$TMP/wordpress}
WP_DEVELOP_DIR=${WP_DEVELOP_DIR:-$TMP/wordpress-develop}

if [ "$WP_VERSION" = latest ]; then
	WP_VERSION=$(curl -fsSL https://api.wordpress.org/core/version-check/1.7/ \
		| php -r 'echo json_decode(stream_get_contents(STDIN), true)["offers"][0]["version"];')
fi
echo "WordPress $WP_VERSION"

rm -rf "$WP_CORE_DIR" "$TMP/wp-unzip"
curl -fsSL "https://wordpress.org/wordpress-$WP_VERSION.zip" -o "$TMP/wordpress.zip"
unzip -q "$TMP/wordpress.zip" -d "$TMP/wp-unzip"
mv "$TMP/wp-unzip/wordpress" "$WP_CORE_DIR"

rm -rf "$WP_DEVELOP_DIR"
git clone --quiet --depth 1 --branch "$WP_VERSION" --filter=blob:none --sparse \
	https://github.com/WordPress/wordpress-develop.git "$WP_DEVELOP_DIR"
git -C "$WP_DEVELOP_DIR" sparse-checkout set tests/phpunit/includes tests/phpunit/data

sed -e "s:dirname( __FILE__ ) . '/src/':'$WP_CORE_DIR/':" \
	-e "s:__DIR__ . '/src/':'$WP_CORE_DIR/':" \
	-e "s/youremptytestdbnamehere/$DB_NAME/" \
	-e "s/yourusernamehere/$DB_USER/" \
	-e "s/yourpasswordhere/$DB_PASS/" \
	-e "s|localhost|$DB_HOST|" \
	"$WP_DEVELOP_DIR/wp-tests-config-sample.php" > "$WP_DEVELOP_DIR/wp-tests-config.php"

mysql --host="$DB_HOST" --user="$DB_USER" --password="$DB_PASS" --protocol=tcp \
	-e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\`"

echo "WP_TESTS_DIR=$WP_DEVELOP_DIR/tests/phpunit"
