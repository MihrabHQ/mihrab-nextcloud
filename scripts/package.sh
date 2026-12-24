#!/bin/sh
# The app as Nextcloud installs it: build/mihrab.tar.gz, with one folder, `mihrab`, in it.
set -eu
cd "$(dirname "$0")/.."
rm -rf build && mkdir -p build/mihrab
cp -R appinfo css img js l10n lib templates CHANGELOG.md LICENSE README.md build/mihrab/
# In the app store an app is signed (docs/store.md): the command that does it, to which the folder is added.
[ -z "${SIGN:-}" ] || $SIGN --path="$PWD/build/mihrab"
tar -C build -czf build/mihrab.tar.gz mihrab
rm -rf build/mihrab
echo "build/mihrab.tar.gz"
