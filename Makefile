check: pretty static test

test:
	./vendor/bin/phpunit

pretty:
	vendor/bin/php-cs-fixer fix --diff --dry-run --allow-risky=yes --allow-unsupported-php-version=yes

pretty-fix:
	vendor/bin/php-cs-fixer fix --allow-risky=yes --allow-unsupported-php-version=yes

static:
	vendor/bin/psalm --no-cache
