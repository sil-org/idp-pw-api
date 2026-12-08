start: api

test: testlocal testintegration

testlocal: testunit testapi

testunit: composer broker
	docker compose run --rm unittest

testapi:
	# Start from a fresh database so the broker's test-data migration runs again
	docker compose rm --force --stop --volumes broker broker-db
	docker compose up -d broker
	docker compose run --rm apitest

testintegration:
	docker compose run --rm integrationtest

api: broker composer adminer
	docker compose up -d api zxcvbn

adminer:
	docker compose up -d adminer

composer:
	docker compose run --rm cli composer install

composershow:
	docker compose run --rm cli bash -c 'composer show --format=json --no-dev --no-ansi --locked | jq "[.locked[] | { \"name\": .name, \"version\": .version }]" > dependencies.json'

composerupdate:
	docker compose run --rm cli bash -c "composer update --no-scripts --no-interaction"
	make composershow

broker:
	docker compose up -d broker

bounce:
	docker compose up -d api

clean:
	docker compose kill
	docker compose rm -f

psr2:
	docker compose run --rm cli bash -c "vendor/bin/php-cs-fixer fix ."
