#!/bin/bash
#
# soffice-unoconv-wrapper.sh
#
# Drop-in replacement for unoconv, to be used as "Path to the unoconv
# executable" in the "Local Universal Office Converter (unoconv)" renderer.
# It calls LibreOffice directly (soffice --headless --convert-to) instead of
# unoconv, which is deprecated and broken with recent LibreOffice versions
# (e.g. "AttributeError: module 'unohelper' has no attribute 'absolutize'").
#
# Supported unoconv options: -f/--format, -o/--output (file or directory),
# --version. Other unoconv options are accepted and ignored.
#
# Requirements: LibreOffice (e.g. Debian package libreoffice-writer).
# No Python, python3-uno or unoconv is needed.
#
# Optional environment variables:
#   SOFFICE_BINARY       path to soffice (default: soffice/libreoffice in PATH)
#   UNOCONV_WRAPPER_LOG  file to append a log of every call to (default: none)
#

SOFFICE="${SOFFICE_BINARY:-$(command -v soffice || command -v libreoffice)}"
export PATH="${PATH:+$PATH:}/usr/local/bin:/usr/bin:/bin"

log() {
  if [ -n "$UNOCONV_WRAPPER_LOG" ]; then
    echo "$(date '+%F %T') [$$] $*" >> "$UNOCONV_WRAPPER_LOG"
  fi
}

error() {
  echo "soffice-unoconv-wrapper: $*" >&2
  log "ERROR: $*"
}

log "call: $0 $*"

FORMAT=pdf
OUTPUT=""
INPUTS=()

while [ $# -gt 0 ]; do
  case "$1" in
    --version|-V)
      # CiviOffice checks the output against /^unoconv (\d+)\.(\d+)/
      echo "unoconv 0.9.0 (soffice-unoconv-wrapper)"
      [ -n "$SOFFICE" ] && "$SOFFICE" --version
      exit 0 ;;
    -f|--format)     FORMAT="$2"; shift 2; continue ;;
    --format=*)      FORMAT="${1#*=}" ;;
    -f*)             FORMAT="${1#-f}" ;;
    -o|--output)     OUTPUT="$2"; shift 2; continue ;;
    --output=*)      OUTPUT="${1#*=}" ;;
    -o*)             OUTPUT="${1#-o}" ;;
    -d|--doctype|-e|--export|-i|--import|-T|--timeout|-p|--port|-s|--server|-c|--connection|-P|--pipe|-t|--template)
                     shift 2; continue ;;
    --*=*|-v|-vv|-vvv|--verbose|-n|--no-launch|--listener|-l|--preserve|--stdout|--show)
                     ;;
    -*)              log "ignored option: $1" ;;
    *)               INPUTS+=("$1") ;;
  esac
  shift
done

if [ -z "$SOFFICE" ]; then
  error "soffice not found, please install LibreOffice or set SOFFICE_BINARY"
  exit 1
fi
if [ ${#INPUTS[@]} -eq 0 ]; then
  error "no input file"
  exit 1
fi

# LibreOffice needs a writable user profile. CiviOffice sets HOME to a
# temporary directory; fall back to a temporary directory otherwise
# (the web server user often has no writable home directory).
if [ -z "$HOME" ] || [ ! -w "$HOME" ]; then
  HOME=$(mktemp -d /tmp/soffice-home.XXXXXX)
  export HOME
  CLEANUP_HOME=1
fi
PROFILE="file://$HOME/.soffice-unoconv-wrapper-profile"

# -o may be an output file or a directory
OUTFILE=""
OUTDIR=""
if [ -n "$OUTPUT" ]; then
  if [ -d "$OUTPUT" ] || [[ "$OUTPUT" == */ ]]; then
    OUTDIR="${OUTPUT%/}"
    mkdir -p "$OUTDIR"
  else
    OUTFILE="$OUTPUT"
  fi
fi

RC=0
for IN in "${INPUTS[@]}"; do
  if [ ! -f "$IN" ]; then
    error "input file not found: $IN"
    RC=1
    continue
  fi
  BASE=$(basename "${IN%.*}")
  WORK=$(mktemp -d /tmp/soffice-convert.XXXXXX)
  log "converting $IN -> $FORMAT"
  "$SOFFICE" -env:UserInstallation="$PROFILE" --headless --norestore --nolockcheck \
    --convert-to "$FORMAT" --outdir "$WORK" "$IN" 2>&1
  RESULT=$(ls "$WORK"/"$BASE".* 2>/dev/null | head -1)
  # soffice may exit with 0 even if the conversion failed, so check the result
  if [ -z "$RESULT" ] || [ ! -s "$RESULT" ]; then
    error "no output produced for $IN"
    RC=1
  else
    if [ -n "$OUTFILE" ]; then
      DEST="$OUTFILE"
    elif [ -n "$OUTDIR" ]; then
      DEST="$OUTDIR/$(basename "$RESULT")"
    else
      DEST="$(dirname "$IN")/$(basename "$RESULT")"
    fi
    if mv -f "$RESULT" "$DEST"; then
      log "OK: $DEST"
    else
      error "could not write $DEST"
      RC=1
    fi
  fi
  rm -rf "$WORK"
done

[ -n "$CLEANUP_HOME" ] && rm -rf "$HOME"
exit $RC
