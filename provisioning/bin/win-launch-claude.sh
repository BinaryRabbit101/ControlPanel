#!/usr/bin/env bash
# Runs as www-data (no sudo). Asks Windows to start a `claude --remote-control`
# session in a VSCode project on the interactive desktop, with an optional model,
# or to RESUME one of the project's earlier sessions.
#
#   $1 = project token  -> a Windows Scheduled Task LaunchClaudeSession_<project>
#   $2 = model id        -> one of config('control_panel.models')[].id (e.g.
#                           opus-4-8 / sonnet-5 / fable-5 / default)
#        OR a session id  (lowercase UUID) -> resume that session, default model
#   $3 = session id       -> resume that session with the model in $2
#   $2 = "gerald-<N>"   -> a fresh launch, default model, opened from Gerald:
#                               N (1-999999999, digits only) goes to Windows as
#                               -GeraldMessage N and becomes the session's fixed
#                               first prompt. Never with a resume. (added 2026-12-30)
#   $2 = "waiting-<key>"  -> the same for an item on Gerald's "Waiting on you"
#                               list: its key (2-80 of a-z 0-9 -) goes to Windows
#                               as -GeraldWaiting <key>. (added 2027-01-01)
#
# Every token is guarded here (defense-in-depth on top of the Laravel
# allowlist). The model is handed to Windows by name only; claude-session.ps1
# maps the id to the real model string (the second allowlist). A session id must
# be exactly a UUID, and Windows re-checks it is one of THIS project's sessions
# and not already running before it fires the per-project Scheduled Task.
set -euo pipefail
# Byte order, so [a-z] below means exactly those 26 letters in every locale.
LC_ALL=C

# shellcheck source=/dev/null
source /opt/controlpanel/bin/config.env

UUID_RE='^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$'

PROJECT="${1:-}"
MODEL="${2:-default}"
RESUME="${3:-}"
[ -z "$MODEL" ] && MODEL="default"
# A UUID in the model slot is a resume with the default model.
if [ -z "$RESUME" ] && [[ "$MODEL" =~ $UUID_RE ]]; then
    RESUME="$MODEL"
    MODEL="default"
fi

# A Gerald message number in the model slot: a fresh launch with the default
# model. Digits only, checked here and again on Windows; nothing else from the
# message ever travels.
GERALD_ARG=""
if [[ "$MODEL" =~ ^gerald-([1-9][0-9]{0,8})$ ]]; then
    if [ -n "$RESUME" ]; then
        echo "A Gerald message opens a fresh session only" >&2; exit 2
    fi
    GERALD_ARG=" -GeraldMessage ${BASH_REMATCH[1]}"
    MODEL="default"
elif [[ "$MODEL" == gerald-* ]]; then
    echo "Invalid Gerald message number" >&2; exit 2
elif [[ "$MODEL" =~ ^waiting-([a-z0-9][a-z0-9-]{1,79})$ ]]; then
    # An item on Gerald's "Waiting on you" list, by its key: the same rules.
    if [ -n "$RESUME" ]; then
        echo "A waiting item opens a fresh session only" >&2; exit 2
    fi
    GERALD_ARG=" -GeraldWaiting ${BASH_REMATCH[1]}"
    MODEL="default"
elif [[ "$MODEL" == waiting-* ]]; then
    echo "Invalid waiting item key" >&2; exit 2
fi

case "$PROJECT" in
    "") echo "Missing project token" >&2; exit 2 ;;
    *[!A-Za-z0-9_-]*) echo "Invalid project token: '${PROJECT}'" >&2; exit 2 ;;
esac
case "$MODEL" in
    *[!A-Za-z0-9_-]*) echo "Invalid model token: '${MODEL}'" >&2; exit 2 ;;
esac
RESUME_ARG=""
if [ -n "$RESUME" ]; then
    if ! [[ "$RESUME" =~ $UUID_RE ]]; then
        echo "Invalid session id" >&2; exit 2
    fi
    RESUME_ARG=" -Resume ${RESUME}"
fi

# Named params only; tokens are guarded so no shell metacharacters can reach the
# remote command. prep-launch writes the model (and resume) sentinels and fires
# the LaunchClaudeSession_<project> task on the interactive desktop.
#
# WarnWeakCrypto=no: Windows' bundled OpenSSH has no post-quantum key exchange
# yet, so a modern client prints a three-line "store now, decrypt later" warning
# to stderr on every connection. Harmless on a LAN, but the dashboard surfaces
# stderr, which made a successful launch look like a failure.
exec ssh -i "$WIN_SSH_KEY" \
    -o BatchMode=yes \
    -o StrictHostKeyChecking=accept-new \
    -o WarnWeakCrypto=no \
    -o UserKnownHostsFile=/opt/controlpanel/ssh/known_hosts \
    -o ConnectTimeout=10 \
    "${WIN_USER}@${WIN_HOST}" \
    "powershell -NoProfile -ExecutionPolicy Bypass -File C:\ProgramData\ControlPanel\bin\claude-session.ps1 -Action prep-launch -Project ${PROJECT} -Model ${MODEL}${RESUME_ARG}${GERALD_ARG}"
