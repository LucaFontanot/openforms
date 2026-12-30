#!/bin/bash
# Reads every PHP file of the plugin without running it, with PHP 7.4, the oldest supported,
# or with another version: PHP=8.5 tests/env/syntax.sh
set -euo pipefail
cd "$(dirname "$0")/../.."
docker run --rm -v "$PWD:/plugin:ro" -w /plugin "php:${PHP:-7.4}-cli" sh -c '
	find . -name "*.php" ! -path "./node_modules/*" ! -path "./research/*" > /tmp/files
	# Four files at a time; what one file says is printed in one piece.
	failed=0
	xargs -d "\n" -n 1 -P 4 sh -c "
		out=\$(php -d error_reporting=-1 -d display_errors=1 -l \"\$1\" 2>&1); status=\$?
		# A deprecated construct is not an error for PHP.
		if [ \$status -eq 0 ] && [ \"\$out\" = \"No syntax errors detected in \$1\" ]; then exit 0; fi
		printf \"%s\\n\" \"\$out\"
		exit 1
	" sh < /tmp/files || failed=1
	echo "$(wc -l < /tmp/files) files read with PHP $(php -r "echo PHP_VERSION;")"
	exit "$failed"
'
