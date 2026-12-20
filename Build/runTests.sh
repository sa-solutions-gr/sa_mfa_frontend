#!/usr/bin/env bash
#
# Runs the unit and functional tests of sa_mfa_frontend in the TYPO3 core-testing
# Docker images (no PHP or database needed on the host, only Docker).
#
# The TYPO3 version (12 or 13) is read from ext_emconf.php of the checked-out branch.
# A small Composer project with TYPO3 and the testing framework is installed once in
# .Build/t3-<version>/ (ignored by Git); the extension itself is linked, so every run
# tests the current working tree.
#
#   Build/runTests.sh                 all suites, all supported PHP versions
#   Build/runTests.sh -s unit         unit tests only
#   Build/runTests.sh -p 8.2          one PHP version
#   Build/runTests.sh -u              update the Composer project first
#   Build/runTests.sh -h              help

set -euo pipefail

EXT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SUITE="all"
PHP_VERSIONS=""
UPDATE=0

usage() { sed -n '3,15p' "$0" | sed 's/^# \{0,1\}//'; }

while getopts "s:p:uh" opt; do
    case "$opt" in
        s) SUITE="$OPTARG" ;;
        p) PHP_VERSIONS="$OPTARG" ;;
        u) UPDATE=1 ;;
        h) usage; exit 0 ;;
        *) usage; exit 1 ;;
    esac
done

case "$SUITE" in unit|functional|all) ;; *) echo "Unknown suite: $SUITE (unit, functional, all)"; exit 1 ;; esac
command -v docker >/dev/null || { echo "Docker is required"; exit 1; }

TYPO3_MAJOR="$(grep -oE "'typo3' => '[0-9]+" "$EXT_DIR/ext_emconf.php" | grep -oE '[0-9]+$')"
case "$TYPO3_MAJOR" in
    12) DEFAULT_PHP="8.1 8.2 8.3 8.4"; FRAMEWORK="^8.2"; PHPUNIT="^10.5" ;;
    13) DEFAULT_PHP="8.2 8.3 8.4";     FRAMEWORK="^9.0"; PHPUNIT="^11.0" ;;
    *) echo "Unsupported TYPO3 version in ext_emconf.php: $TYPO3_MAJOR"; exit 1 ;;
esac
PHP_VERSIONS="${PHP_VERSIONS:-$DEFAULT_PHP}"
LOWEST_PHP="$(echo "$DEFAULT_PHP" | cut -d' ' -f1)"

HARNESS="$EXT_DIR/.Build/t3-$TYPO3_MAJOR"
mkdir -p "$HARNESS"

image() { echo "ghcr.io/typo3/core-testing-php${1/./}:latest"; }

# The extension is mounted at /ext/sa_mfa_frontend and linked into vendor/ by Composer
run() {
    local php="$1"; shift
    docker run --rm -u "$(id -u):$(id -g)" \
        -e COMPOSER_HOME=/app/.composer -e typo3DatabaseDriver=pdo_sqlite \
        -v "$HARNESS:/app" -v "$EXT_DIR:/ext/sa_mfa_frontend:ro" -w /app \
        "$(image "$php")" "$@"
}

if [ ! -f "$HARNESS/vendor/autoload.php" ] || [ "$UPDATE" = 1 ]; then
    echo "== Installing TYPO3 $TYPO3_MAJOR.4 test project in $HARNESS"
    # TYPO3 12.4 is ELTS-only: all public releases carry security advisories, which
    # Composer blocks by default. This test project is never deployed.
    cat > "$HARNESS/composer.json" <<EOF
{
    "name": "local/sa-mfa-frontend-tests",
    "type": "project",
    "repositories": [{"type": "path", "url": "/ext/sa_mfa_frontend", "options": {"symlink": true}}],
    "require": {
        "sasolutions/sa-mfa-frontend": "@dev",
        "typo3/cms-core": "^$TYPO3_MAJOR.4",
        "typo3/cms-felogin": "^$TYPO3_MAJOR.4"
    },
    "require-dev": {
        "typo3/testing-framework": "$FRAMEWORK",
        "phpunit/phpunit": "$PHPUNIT"
    },
    "config": {
        "platform": {"php": "$LOWEST_PHP.0"},
        "audit": {"block-insecure": false},
        "allow-plugins": {"typo3/class-alias-loader": true, "typo3/cms-composer-installers": true},
        "sort-packages": true
    },
    "autoload-dev": {"psr-4": {"SASolutions\\\\SaMfaFrontend\\\\Tests\\\\": "vendor/sasolutions/sa-mfa-frontend/Tests/"}}
}
EOF
    rm -f "$HARNESS/composer.lock"
    run "$LOWEST_PHP" composer update --no-progress --no-interaction -q
fi

FAILED=0
for php in $PHP_VERSIONS; do
    for suite in unit functional; do
        [ "$SUITE" = all ] || [ "$SUITE" = "$suite" ] || continue
        if [ "$suite" = unit ]; then config=UnitTests.xml; dir=Unit; else config=FunctionalTests.xml; dir=Functional; fi
        echo "== TYPO3 $TYPO3_MAJOR, PHP $php, $suite"
        if ! run "$php" php vendor/bin/phpunit \
            -c "vendor/typo3/testing-framework/Resources/Core/Build/$config" \
            "vendor/sasolutions/sa-mfa-frontend/Tests/$dir"; then
            FAILED=1
            echo "!! FAILED: TYPO3 $TYPO3_MAJOR, PHP $php, $suite"
        fi
    done
done

[ "$FAILED" = 0 ] && echo "== All tests passed" || { echo "== Some tests failed"; exit 1; }
