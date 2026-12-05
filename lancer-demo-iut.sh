#!/usr/bin/env bash
set -euo pipefail
umask 077
export PATH="$PATH:/usr/sbin:/sbin"

fail() {
    printf '%s\n' "$1" >&2
    exit 1
}

[[ $EUID -ne 0 ]] || fail "Lance la démonstration avec le compte SSH du groupe."
app=$(cd -- "$(dirname -- "$0")" && pwd -P)
[[ -f "$app/public/index.php" && -d "$app/documents-demo" ]] ||
    fail "Extrais d'abord l'archive complète de démonstration."
for outil in php mariadb mariadbd mariadb-install-db curl; do
    command -v "$outil" >/dev/null || fail "Outil manquant sur la VM : $outil"
done

runtime=$(mktemp -d /tmp/xplab-demo-XXXXXX)
web_pid=
db_pid=
net=127.0.0.1:8766

cleanup() {
    local status=$?
    if [[ -n "$web_pid" ]]; then
        kill "$web_pid" 2>/dev/null || true
        wait "$web_pid" 2>/dev/null || true
    fi
    if [[ -n "$db_pid" ]]; then
        kill "$db_pid" 2>/dev/null || true
        wait "$db_pid" 2>/dev/null || true
    fi
    if [[ $status -ne 0 && $status -ne 130 ]]; then
        for journal in "$runtime/bootstrap.log" "$runtime/db.log" "$runtime/migrations.log" "$runtime/web.log"; do
            if [[ -s "$journal" ]]; then
                tail -n 12 "$journal" >&2
            fi
        done
    fi
    rm -rf -- "$runtime"
}
trap cleanup EXIT
trap 'exit 130' INT HUP TERM

if curl --noproxy '*' --silent --output /dev/null --connect-timeout 1 --max-time 2 "http://$net/"; then
    fail "Le port 8766 est déjà utilisé sur la VM. Arrête la précédente démonstration avec Ctrl+C."
fi

printf '%s\n' "Préparation de la base temporaire de démonstration..."
db_user=$(id -un)
mkdir "$runtime/documents" "$runtime/sessions" "$runtime/uploads"
cp -R -- "$app/documents-demo/." "$runtime/documents/"
mariadb-install-db --no-defaults --datadir="$runtime/data" --skip-test-db \
    --auth-root-authentication-method=socket --auth-root-socket-user="$db_user" \
    > "$runtime/bootstrap.log" 2>&1

mariadbd --no-defaults --datadir="$runtime/data" --socket="$runtime/db.sock" \
    --pid-file="$runtime/db.pid" --skip-networking --tmpdir="$runtime" \
    --innodb-buffer-pool-size=64M --key-buffer-size=8M --aria-pagecache-buffer-size=8M \
    --max-connections=15 --log-error="$runtime/db.log" >> "$runtime/bootstrap.log" 2>&1 &
db_pid=$!
db=(mariadb --no-defaults --protocol=socket --socket="$runtime/db.sock"
    --user="$db_user" --default-character-set=utf8mb4 --connect-timeout=2)

db_ready=false
for _ in {1..60}; do
    if "${db[@]}" --execute='SELECT 1' >/dev/null 2>&1; then
        db_ready=true
        break
    fi
    kill -0 "$db_pid" 2>/dev/null || fail "Le serveur de démonstration s'est arrêté au démarrage."
    sleep .2
done
"$db_ready" || fail "La base temporaire ne répond pas sur son socket."

for script in 1_creation.sql 2_insertion.sql 3_exploitation.sql; do
    "${db[@]}" < "$app/bdd/rendu/$script" >/dev/null
done

export XPLAB_CONFIG="$runtime/config.php"
export XPLAB_DEMO_INSTANCE="${runtime##*/}"
demo_key=$(php -r 'echo bin2hex(random_bytes(32));')
cat > "$XPLAB_CONFIG" <<PHP
<?php
return [
    'dsn' => 'mysql:unix_socket=$runtime/db.sock;dbname=XPLab_SAE3;charset=utf8mb4',
    'db_user' => '$db_user',
    'db_password' => '',
    'documents' => '$runtime/documents',
    'settings_file' => '$runtime/parametres.json',
    'demo_profile_key' => '$demo_key',
    'dev' => true,
];
PHP
php "$app/scripts/migrer.php" > "$runtime/migrations.log" ||
    fail "Les migrations de la démonstration ont échoué."
"${db[@]}" < "$app/bdd/donnees_demo.sql" >/dev/null
php -d "session.save_path=$runtime/sessions" -d "upload_tmp_dir=$runtime/uploads" \
    -d upload_max_filesize=8M -d post_max_size=10M -S "$net" -t "$app/public" \
    > "$runtime/web.log" 2>&1 &
web_pid=$!

portail_pret=false
for _ in {1..40}; do
    if curl --noproxy '*' --silent --fail --connect-timeout 1 --max-time 2 \
        -D "$runtime/en-tetes" -o "$runtime/portail.html" "http://$net/index.php"; then
        grep -Fiq "X-XPLab-Demo: $XPLAB_DEMO_INSTANCE" "$runtime/en-tetes" &&
            grep -Fq 'value="demo"' "$runtime/portail.html" &&
            portail_pret=true
        if "$portail_pret"; then
            break
        fi
    fi
    kill -0 "$web_pid" 2>/dev/null || fail "Le serveur web de démonstration s'est arrêté."
    sleep .2
done
"$portail_pret" || fail "Le portail de démonstration ne répond pas."

if [[ -f "$app/public/version-xplab.txt" ]]; then
    printf 'Version Git XPLab %s\n' "$(<"$app/public/version-xplab.txt")"
fi
printf '%s\n' "Démonstration prête. Ouvre http://127.0.0.1:8766/ dans le navigateur de ce poste."
printf '%s\n' "Garde cette fenêtre ouverte. Ctrl+C termine la démonstration."
wait "$web_pid"
