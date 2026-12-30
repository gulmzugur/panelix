#!/bin/bash

# shellcheck source=scripts/os/apt.sh
source "${BASH_SOURCE[0]%/*}/apt.sh"

platform() {
    REPOSITORY=ppa:ondrej/php
    VERSIONS=(8.2 8.3 8.4 8.5 8.6)
    case "$1" in
        22.04 | 24.04) ;;
        26.04)
            REPOSITORY=''
            VERSIONS=(8.5)
            ;;
        *)
            printf 'Unsupported Ubuntu version: %s\n' "$1" >&2
            exit 1
            ;;
    esac
    PHP=${VERSIONS[-1]}
    export DEBIAN_FRONTEND=noninteractive
}
