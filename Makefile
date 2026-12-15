# Quality gates. Run `make check` before every commit.
# Tool paths can be overridden, for example: make check PHPUNIT=/path/to/phpunit
PHP       ?= php
PHPUNIT   ?= vendor/bin/phpunit
PHPSTAN   ?= vendor/bin/phpstan
CSFIXER   ?= vendor/bin/php-cs-fixer
DEPTRAC   ?= vendor/bin/deptrac
STANCONF  ?= -c phpstan.neon

.PHONY: check cs cs-fix stan deptrac test test-unit web-check perf

check: cs stan deptrac test web-check

cs:
	$(PHP) $(CSFIXER) fix --dry-run --diff --using-cache=no

cs-fix:
	$(PHP) $(CSFIXER) fix --using-cache=no

stan:
	$(PHP) $(PHPSTAN) analyse --memory-limit=1G --no-progress $(STANCONF)

deptrac:
	$(PHP) $(DEPTRAC) analyse --no-progress --config-file=deptrac.yaml

test:
	$(PHP) $(PHPUNIT)

test-unit:
	$(PHP) $(PHPUNIT) --testsuite unit

web-check:
	cd web && npm run check

# 200,000 rows with memory_limit=128M (about 1 minute).
perf:
	$(PHP) $(PHPUNIT) --group performance
