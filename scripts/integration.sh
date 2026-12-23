#!/bin/sh
# In an installed Nextcloud with the app enabled: both ways of reaching a real
# mihrab-cli. scripts/integration.sh <nextcloud root> <mihrab program> <mihrab server's address>
set -eu
root=$1 program=$2 server=$3
occ() { php "$root/occ" "$@"; }
says() { echo "$2" | grep -qF "$1" || { echo "expected \"$1\" in: $2"; exit 1; }; }

says 'Connected to the server' "$(occ mihrab:connect "$server")"
occ config:system:set mihrab_program --value "$program" >/dev/null
says 'Connected to the program' "$(occ mihrab:connect --program)"
if out=$(occ mihrab:connect http://127.0.0.1:9); then echo 'it connected to nothing'; exit 1; fi
says 'does not answer' "$out"
says 'Connected to the program' "$(occ mihrab:status)" # a failed address leaves what worked

php "$(dirname "$0")/same.php" "$root" "$server"
echo ok
