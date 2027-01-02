#!/bin/bash
# Runs the PHP tests on the test site: all of them, or those named (e.g. "php.sh logic").
# Suites that write nothing to the site run side by side, at most three of them; the others
# share the mail queue, rate counters, settings, entries or the list of forms and take turns
# in one more process. Results are printed in the order of the names.
set -euo pipefail
cd "$(dirname "$0")"
# One run at a time on a site, the browser tests included: see lock.js.
if [ "${LIBERONDA_FORMS_LOCKED:-}" != "${COMPOSE_PROJECT_NAME:-liberonda-forms-test}" ]; then
	exec node lock.js bash php.sh "$@"
fi
if [ "$#" -eq 0 ]; then
	set -- $(ls ../php | sed -n 's/-test\.php$//p')
fi
# A new suite takes turns until somebody has read it and added it here.
side=' address countries i18n letters logic schema '
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

# $1 place on the command line, $2 suite.
suite() {
	local out status start time
	start="$(date +%s%N)"
	out="$(docker compose exec -T cli wp eval-file "wp-content/plugins/liberonda-forms/tests/php/$2-test.php" </dev/null 2>&1)" && status=0 || status=$?
	time="$(( ($(date +%s%N) - start) / 100000000 ))"
	time="$(( time / 10 )).$(( time % 10 )) s"
	if [ "$status" -ne 0 ] || ! tail -n 1 <<< "$out" | grep -q '^[1-9][0-9]* passed, 0 failed$'; then
		: > "$tmp/failed"
		{ sed "s/^/$2: /" <<< "$out"; echo "$2: FAILED ($time)"; } > "$tmp/$1"
	else
		echo "$2: $(tail -n 1 <<< "$out") ($time)" > "$tmp/$1"
	fi
}

place=0
running=0
turns=()
for name in "$@"; do
	place=$(( place + 1 ))
	if [[ "$side" != *" $name "* ]]; then
		turns+=( "$place $name" )
		continue
	fi
	if [ "$running" -eq 3 ]; then
		wait -n || true
		running=2
	fi
	suite "$place" "$name" &
	running=$(( running + 1 ))
done
# Started last, so that "wait -n" above only ever waits for the suites side by side.
for turn in ${turns[@]+"${turns[@]}"}; do
	suite $turn
done
wait

for (( i = 1; i <= place; i++ )); do
	if [ -f "$tmp/$i" ]; then
		cat "$tmp/$i"
	else
		echo "suite $i: no result"
		: > "$tmp/failed"
	fi
done
[ ! -e "$tmp/failed" ]
