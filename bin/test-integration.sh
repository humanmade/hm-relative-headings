#!/usr/bin/env bash
# Runs the integration tests against a throwaway MySQL container.
# Needs Docker and PHP on PATH (run it through `devbox run`).
set -euo pipefail

cd "$(dirname "$0")/.."

container=$(docker run -d --rm \
	-e MYSQL_ROOT_PASSWORD=root \
	-e MYSQL_DATABASE=wordpress_test \
	-p 127.0.0.1::3306 \
	mysql:8.4)
trap 'docker stop "$container" >/dev/null' EXIT

# Docker picks a free host port, so the run cannot clash with another service.
port=$(docker port "$container" 3306/tcp | sed -n '1s/.*://p')

echo "Waiting for MySQL on port $port..."
ready=
for _ in $(seq 1 60); do
	if docker exec "$container" mysqladmin ping -h 127.0.0.1 -uroot -proot --silent >/dev/null 2>&1; then
		ready=1
		break
	fi
	sleep 1
done
[ -n "$ready" ] || { echo "MySQL did not start within 60 seconds." >&2; exit 1; }

WP_TESTS_DB_HOST="127.0.0.1:$port" vendor/bin/phpunit -c phpunit-integration.xml.dist "$@"
