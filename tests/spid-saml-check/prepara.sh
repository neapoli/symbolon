#!/usr/bin/env bash
# Copia dal contenitore spid-saml-check (DDEV) modelli, casi e chiavi di
# prova del validatore. Sono file di AgID (licenza EUPL): restano fuori da Git.
set -e
cd "$(dirname "$0")"
C="${1:-ddev-sviluppo-spid-saml-check}"
rm -rf test
docker cp "$C:/spid-saml-check/src/test" ./test
docker cp "$C:/spid-saml-check/src/config/test.json" ./test.json
docker cp "$C:/spid-saml-check/src/config/idp.json" ./idp.json
echo "Pronto: $(ls test | wc -l | tr -d ' ') modelli."
