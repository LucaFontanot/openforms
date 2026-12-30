#!/bin/bash
# The template is current, every language is complete and correct, its built files are up to
# date, and WordPress finds them for the scripts that are really loaded. Writes nothing.
set -euo pipefail
cd "$(dirname "$0")/../.."
node tools/i18n.mjs check
exec tests/env/php.sh i18n
