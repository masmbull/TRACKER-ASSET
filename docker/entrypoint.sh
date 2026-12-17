#!/bin/sh
#
# Container start-up for the Docker Compose stack.
#
# The compose file brings up php-fpm behind nginx, but nothing in it ever runs
# the migrations or the seeders: a fresh `docker compose up -d --build` left an
# empty database with no users, so every login failed with "credentials do not
# match" and nothing said why. The README tells an operator to run migrate and
# db:seed by hand afterwards, and that step is what gets missed.
#
# This script closes that gap. It runs the same two commands the README asks
# for, in the right order, every time the container starts - so the stack is
# usable the moment it is up.
#
# It is opt-in through RUN_MIGRATIONS. The prod compose file sets it; a stack
# that migrates by hand leaves it unset and this file changes nothing. That
# default matters: the image's CMD is php-fpm, and a stack with several web
# replicas must not have every one of them racing the same migration.

set -e

cd /var/www/html

# The image already creates these, but a volume mounted over storage/ would hide
# them - the same class of failure the storage volume seeding exists to
# prevent. Idempotent and cheap, so it runs unconditionally.
mkdir -p \
    storage/logs \
    storage/app/public \
    storage/app/agent \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    bootstrap/cache

# The built agent is split into <100 MB parts because GitHub rejects files
# larger than 100 MB. The parts live outside public/ so nginx can never serve
# or directory-list them. Reassemble into the persistent storage path on boot
# so the agent download route works on a fresh deployment without an operator
# running agent:pull by hand. Idempotent: skip when already assembled.
if [ -f resources/agent-build/TrackerAgent.exe.part00 ]; then
    TARGET="storage/app/agent/TrackerAgent.exe"
    EXPECTED=$(cat resources/agent-build/TrackerAgent.exe.part* | sha256sum | cut -d' ' -f1)
    ACTUAL=$(sha256sum "$TARGET" 2>/dev/null | cut -d' ' -f1 || true)
    # Compare content, not just size: a stale 160 MB exe from an older image
    # has the right size and was never replaced, so agents kept installing it.
    if [ "$EXPECTED" != "$ACTUAL" ]; then
        echo "[entrypoint] assembling TrackerAgent.exe from shipped parts..." >&2
        cat resources/agent-build/TrackerAgent.exe.part* > "$TARGET.tmp"
        mv "$TARGET.tmp" "$TARGET"
    fi
fi

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    # Wait for the database rather than dying on the first refused connection.
    # Compose starts app and postgres together, and postgres is routinely not
    # accepting connections yet for the first few seconds.
    attempt=1
    max_attempts="${DB_WAIT_ATTEMPTS:-30}"

    until php artisan migrate --force; do
        if [ "$attempt" -ge "$max_attempts" ]; then
            echo "[entrypoint] database did not accept migrations after ${max_attempts} attempts - giving up" >&2
            exit 1
        fi

        echo "[entrypoint] database not ready (attempt ${attempt}/${max_attempts}); retrying in ${DB_WAIT_SECONDS:-2}s" >&2
        attempt=$((attempt + 1))
        sleep "${DB_WAIT_SECONDS:-2}"
    done

    echo "[entrypoint] migrations applied"

    # Seeding is what actually makes a login possible: it is the only thing that
    # creates the admin account. Every seeder uses firstOrCreate/updateOrCreate,
    # so running it on every boot is safe and never duplicates rows.
    #
    # A failure here is reported but not fatal - a demo-data seeder that chokes
    # on a missing spreadsheet must not stop the web server from coming up.
    if [ "${RUN_SEED:-true}" = "true" ]; then
        if php artisan db:seed --force; then
            echo "[entrypoint] database seeded"
        else
            echo "[entrypoint] seeding failed; continuing - the app is up but may have no users" >&2
        fi
    fi
fi

# Keep the Releases page in step with the agent this image actually serves.
# Idempotent, and a failure here (database not migrated yet, for instance)
# must not keep the web server from starting.
if php artisan agent:sync-release; then
    :
else
    echo "[entrypoint] agent:sync-release failed; the Releases page may name an older agent" >&2
fi

# Compile the framework caches once per container start.
#
# Without this every request re-reads and re-parses the config, the 500-line
# route file, the event map and (on a miss) each Blade view. `optimize` writes
# all of them to bootstrap/cache and storage/framework/views, which is the
# single biggest per-request win in production. A failure is not fatal: the app
# still runs uncached, and stopping the web server over it would be worse.
#
# Skipped when APP_ENV=local: the local compose stack bind-mounts the source, and
# a cached config would hide .env edits until the container restarted.
if [ "${RUN_OPTIMIZE:-true}" = "true" ] && [ "${APP_ENV:-production}" != "local" ]; then
    if php artisan optimize; then
        echo "[entrypoint] config, routes, views and events cached"
    else
        php artisan optimize:clear || true
        echo "[entrypoint] optimize failed; continuing without framework caches" >&2
    fi
fi

# Hand off to the real process. `exec` so php-fpm (or `php artisan schedule:work`
# for the scheduler service) becomes PID 1 and receives signals directly.
exec "$@"