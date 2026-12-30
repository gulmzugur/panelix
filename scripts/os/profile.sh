#!/bin/bash
set -euo pipefail
# Load only distribution files shipped beside this entry point.
source /etc/os-release
case ${ID:-} in
    ubuntu | debian | almalinux) ;;
    *)
        printf 'Unsupported distribution: %s\n' "${ID:-unknown}" >&2
        exit 1
        ;;
esac
# shellcheck source=scripts/os/common.sh
source "${BASH_SOURCE[0]%/*}/common.sh"
# ShellCheck follows the Ubuntu implementation of the distribution functions.
# shellcheck source=scripts/os/ubuntu.sh
source "${BASH_SOURCE[0]%/*}/$ID.sh"
platform "${VERSION_ID:-}"

if [[ ${BASH_SOURCE[0]} == "$0" ]]; then
    case ${1:-} in
        inventory) inventory ;;
        pending) pending ;;
        *) exit 64 ;;
    esac
fi
