#!/usr/bin/env bash
##
# Measure sanitizing a loaded database.
#
# Usage: measure-sanitize.sh <size-in-gb> <scenario>...
# Scenarios: site, all-rows, in-place.
#
# Needs 'drevops/sanitizer' with its dependencies in $SANITIZER_DIR.
#

set -eu
set -o pipefail

SIZE="${1}"
shift

ROOT="$(cd "$(dirname "${0}")/../.." && pwd)"
SANITIZER_DIR="${SANITIZER_DIR:-${ROOT}/.artifacts/tmp/sanitizer}"
WORK_DIR="${ROOT}/.artifacts/tmp/measure-sanitize-$$"
NAME="measure-sanitize-$$"
CLI_IMAGE="uselagoon/php-8.4-cli-drupal:26.12.3"

mkdir -p "${WORK_DIR}"

cleanup() {
  docker rm --force --volumes "${NAME}-cli" "${NAME}-db" >/dev/null 2>&1 || true
  docker network rm "${NAME}" >/dev/null 2>&1 || true
  docker image rm "${NAME}-db" >/dev/null 2>&1 || true
  rm -rf "${WORK_DIR}"
}
trap cleanup EXIT

in_cli() {
  docker exec "${NAME}-cli" bash -o pipefail -c "${1}"
}

sql() {
  in_cli "mariadb --batch --skip-column-names --execute=\"${1}\""
}

# Print the seconds that a command takes.
measure() {
  local label="${1}" start end
  shift
  start="$(date +%s)"
  "${@}" >"${WORK_DIR}/step.log" 2>&1 || {
    cat "${WORK_DIR}/step.log"
    return 1
  }
  end="$(date +%s)"
  echo "RESULT | ${scenario} | ${label} | $((end - start)) s"
}

load() {
  in_cli "mariadb --sandbox drupal < /work/${1}"
}

export_db() {
  in_cli "php -d memory_limit=-1 /sanitizer/bin/sanitizer export db --config=/work/${1} --profile=${2} /work/sanitized.sql"
}

drop() {
  local tables
  tables="$(sql "SELECT GROUP_CONCAT(CONCAT('\\\`', table_name, '\\\`')) FROM information_schema.tables WHERE table_schema = 'drupal'")"
  if [ "${tables}" != "NULL" ]; then
    in_cli "mariadb drupal --execute='SET FOREIGN_KEY_CHECKS = 0; DROP TABLE ${tables};'"
  fi
}

sanitize_in_place() {
  in_cli "mariadb drupal < /work/in-place.sql"
}

# Binary logs of the finished steps would fill the disk of a CI runner.
purge_logs() {
  docker exec "${NAME}-db" mysql -uroot -pLag00n --execute="FLUSH BINARY LOGS; PURGE BINARY LOGS BEFORE NOW() + INTERVAL 1 DAY; SET GLOBAL information_schema_stats_expiry = 0;" 2>/dev/null
}

report() {
  purge_logs
  sql "SELECT CONCAT('SIZE | ${scenario} | ${1} | ', ROUND(SUM(data_length + index_length) / 1e9, 2), ' GB, ', COUNT(*), ' tables') FROM information_schema.tables WHERE table_schema = 'drupal'"
  sql "SELECT CONCAT('CHECK | ${scenario} | ${1} | node__body ', (SELECT COUNT(*) FROM drupal.node__body), ', watchdog ', (SELECT COUNT(*) FROM drupal.watchdog), ', real emails ', (SELECT COUNT(*) FROM drupal.users_field_data WHERE mail LIKE '%@mail.example'))"
}

cp "${ROOT}/sanitizer.yml" "${WORK_DIR}/site.yml"
cp "${SANITIZER_DIR}/tests/benchmark/sanitizer.yml" "${WORK_DIR}/benchmark.yml"
cat >"${WORK_DIR}/in-place.sql" <<'EOF'
TRUNCATE cache_render;
TRUNCATE cache_dynamic_page_cache;
TRUNCATE sessions;
TRUNCATE watchdog;
TRUNCATE search_index;
TRUNCATE webform_submission_data;
UPDATE users_field_data SET name = CONCAT('user', uid), mail = CONCAT('user', uid, '@localhost.localdomain'), init = mail, pass = SHA2(RAND(), 256) WHERE uid > 0;
UPDATE comment_field_data SET mail = CONCAT('comment', cid, '@localhost.localdomain'), name = CONCAT('comment', cid), homepage = NULL, hostname = '127.0.0.1';
EOF

docker build --quiet --file "${ROOT}/.docker/database.dockerfile" --tag "${NAME}-db" "${ROOT}" >/dev/null
docker network create "${NAME}" >/dev/null
docker run --detach --name "${NAME}-db" --network "${NAME}" --network-alias database "${NAME}-db" >/dev/null
docker run --detach --name "${NAME}-cli" --network "${NAME}" --volume "${WORK_DIR}:/work" --volume "${SANITIZER_DIR}:/sanitizer:ro" \
  --env SANITIZER_DB_HOST=database --env SANITIZER_DB_USER=drupal --env SANITIZER_DB_PASSWORD=drupal --env SANITIZER_DB_DATABASE=drupal \
  "${CLI_IMAGE}" sleep infinity >/dev/null
in_cli "printf '[client]\nhost=database\nuser=drupal\npassword=drupal\nskip-ssl\n' > ~/.my.cnf"

echo "Waiting for the database."
sleep 2
in_cli "mariadb --version"
attempt=0
until sql "USE drupal" >/dev/null 2>&1; do
  attempt=$((attempt + 1))
  if [ "${attempt}" -ge 40 ]; then
    sql "USE drupal"
    exit 1
  fi
  sleep 1
done

echo "HOST | $(uname -sm) | $(uptime)"
sql "SELECT CONCAT('SERVER | ', VERSION(), ' | buffer pool ', @@innodb_buffer_pool_size / 1048576, ' MB | flush ', @@innodb_flush_log_at_trx_commit, ' | binary log ', @@log_bin)"
in_cli "echo \"CONTAINER | \$(nproc) CPUs | \$(free -g | awk '/Mem/ {print \$2}') GB\""

scenario="setup"
measure "fill" in_cli "php -d memory_limit=-1 /sanitizer/tests/benchmark/benchmark.php fill --size=${SIZE}"
report "filled"
measure "raw dump" in_cli "mariadb-dump --single-transaction --no-tablespaces --hex-blob --default-character-set=utf8mb4 drupal > /work/raw.sql"

for scenario in "${@}"; do
  drop
  measure "1. load the raw copy" load raw.sql
  report "raw"

  if [ "${scenario}" = "in-place" ]; then
    measure "2. sanitize in place" sanitize_in_place
  else
    if [ "${scenario}" = "site" ]; then
      measure "2. export" export_db site.yml site
    else
      measure "2. export" export_db benchmark.yml replace
    fi
    in_cli "ls -l /work/raw.sql /work/sanitized.sql | awk '{printf \"FILE | %s | %.2f GB\n\", \$NF, \$5 / 1e9}'"
    measure "3. drop" drop
    measure "4. load the sanitized copy" load sanitized.sql
    rm -f "${WORK_DIR}/sanitized.sql"
  fi
  report "sanitized"
done

echo "HOST | $(uptime)"
