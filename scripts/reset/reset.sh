#!/bin/bash
set -euo pipefail
umask 077
export PATH=/usr/sbin:/usr/bin:/sbin:/bin LC_ALL=C
readonly root=/opt/panelix
readonly directory=$root/scripts/reset
readonly log=/opt/panelix/system-logs/reset.log

fail() {
    printf 'ERROR %s\n' "$*" >&2
    exit 1
}

health() {
    local unit code
    for unit in panelix-fpm panelix-terminal nginx; do
        systemctl is-active --quiet "$unit" || fail "$unit inactive"
        echo "OK $unit"
    done
    [[ -n $(ss -H -ltn 'sport = :8443') ]] || fail 'Port 8443 is not listening'
    code=$(curl -qksS --noproxy '*' --max-time 8 --retry 2 --retry-connrefused \
        -o /dev/null -w '%{http_code}' https://127.0.0.1:8443/login)
    [[ $code == 200 ]] || fail "Panel login HTTP $code"
    echo "OK panel login HTTPS 8443 ($code)"
}

finish() {
    local status=$?
    printf '%s exit=%d\n' "$(date -Is)" "$status"
}

main() {
    ((EUID == 0)) || fail 'Run as root'
    [[ $# == 1 ]] || fail 'Usage: reset.sh --dry-run | --apply'
    case "$1" in
        --dry-run) ;;
        --apply)
            [[ -t 0 && -t 1 && -n ${SSH_CONNECTION:-} ]] || fail 'An interactive SSH terminal is required'
            ;;
        *) fail 'Unknown option' ;;
    esac
    cd "$directory"
    # The installed entry point is also the lock inode. Preview creates no file.
    exec 9< reset.sh
    flock -n 9 || fail 'Another reset is active'
    if [[ $1 == --apply ]]; then
        [[ ! -L $log && (! -e $log || (-f $log && $(stat -c %u:%a:%h "$log") == 0:600:1)) ]] || fail 'Unsafe log file'
        exec 8>> /run/panelix-reset.lock
        flock -n 8 || fail 'Reset lock is busy'
        touch "$log"
        exec > >(tee -a "$log") 2>&1
        trap finish EXIT
        set -E
        trap 'printf "ERROR step failed at line %d\n" "$LINENO"' ERR
    fi

    printf '%s host=%s mode=%s\n' "$(date -Is)" "$(hostname)" "$1"
    for file in "$root" "$root/scripts" "$directory" reset.sh workspace.py manifest; do
        [[ ! -L $file && $(stat -c %u "$file") == 0 ]] || fail "Untrusted $file"
        (((8#$(stat -c %a "$file") & 022) == 0)) || fail "Writable $file"
    done
    for tool in python3 systemctl nginx ss curl runuser php; do
        command -v "$tool" > /dev/null || fail "Missing $tool"
    done
    python3 -IBu workspace.py "$1"
    if [[ $1 == --apply ]]; then
        health
    fi
}

main "$@"
