#!/usr/bin/env bash
# Controlla e ricarica via FTPS i due .htaccess del sito (radice e storage/).
#
# FTP-Deploy-Action carica solo i file cambiati nel repository rispetto al suo file di stato:
# se sul server un .htaccess sparisce o viene sostituito, nessun deploy lo rimette. Senza
# .htaccess /crea, /privacy, /en/... e /api/counter rispondono 404 e storage/ diventa leggibile.
#
# Uso:  bash scripts/htaccess-ftp.sh status   mostra com'è il server prima del caricamento
#       bash scripts/htaccess-ftp.sh upload   ricarica sempre i due file
# Variabili: FTP_SERVER, FTP_USERNAME, FTP_PASSWORD, FTP_PORT (21),
#            FTP_SECURITY (strict | loose), FTP_SERVER_DIR (./cites/)
set -euo pipefail

: "${FTP_SERVER:?manca FTP_SERVER}" "${FTP_USERNAME:?manca FTP_USERNAME}" "${FTP_PASSWORD:?manca FTP_PASSWORD}"

dir="${FTP_SERVER_DIR:-./cites/}"
dir="${dir#./}"
base="ftp://${FTP_SERVER}:${FTP_PORT:-21}/${dir}"
files=(.htaccess storage/.htaccess)

curl_ftp() {
  local extra=()
  [ "${FTP_SECURITY:-strict}" = "loose" ] && extra+=(--insecure)
  curl --silent --show-error --ssl-reqd --connect-timeout 20 --max-time 90 \
    --user "${FTP_USERNAME}:${FTP_PASSWORD}" "${extra[@]}" "$@"
}

status() {
  local file info size date copy
  if ! curl_ftp --list-only "${base}" >/dev/null 2>&1; then
    echo "::warning title=Server FTP non raggiungibile::impossibile leggere ${dir} sul server"
    return 0
  fi
  for file in "${files[@]}" .ftp-deploy-sync-state.json; do
    if info=$(curl_ftp --head "${base}${file}" 2>/dev/null | tr -d '\r'); then
      size=$(sed -n 's/^Content-Length: //p' <<<"$info")
      date=$(sed -n 's/^Last-Modified: //p' <<<"$info")
      echo "${dir}${file}: ${size:-?} byte, modificato ${date:-?}"
    else
      echo "::warning title=File mancante sul server::${dir}${file} non c'è"
    fi
  done
  for file in "${files[@]}"; do
    copy=$(mktemp)
    if curl_ftp --output "$copy" "${base}${file}" 2>/dev/null; then
      if cmp -s "$copy" "public/${file}"; then
        echo "${dir}${file}: uguale a quello del repository"
      else
        echo "::warning title=.htaccess cambiato sul server::${dir}${file} non è quello del repository"
        diff -u "public/${file}" "$copy" || true
      fi
    fi
    rm -f "$copy"
  done
}

upload() {
  local file
  for file in "${files[@]}"; do
    curl_ftp --retry 2 --ftp-create-dirs --upload-file "public/${file}" "${base}${file}"
    echo "${dir}${file}: caricato"
  done
}

case "${1:-}" in
  status) status ;;
  upload) upload ;;
  *) echo "Uso: $0 status|upload" >&2; exit 2 ;;
esac
