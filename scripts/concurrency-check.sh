#!/usr/bin/env bash
#
# Fires many parallel POST /api/tickets requests that share one
# Idempotency-Key, then reports the HTTP statuses, the distinct ticket ids
# returned and the number of rows actually stored for that key.
#
# Requires: curl, docker compose and the stack started with
# `docker compose up -d --build`.
set -euo pipefail

cd "$(dirname "$0")/.."

BASE_URL="${BASE_URL:-http://localhost:8080}"
API_KEY="${API_KEY:-local-dev-key}"
REQUESTS="${REQUESTS:-50}"
IDEMPOTENCY_KEY="concurrency-$(date +%s%N)"

work_dir="$(mktemp -d)"
trap 'rm -rf "$work_dir"' EXIT

echo "Target: ${BASE_URL}/api/tickets"
echo "Idempotency-Key: ${IDEMPOTENCY_KEY}"
echo "Parallel requests: ${REQUESTS}"
echo

for i in $(seq 1 "$REQUESTS"); do
    (
        code=$(curl -sS -o "${work_dir}/body-${i}.json" -w '%{http_code}' \
            -X POST "${BASE_URL}/api/tickets" \
            -H 'Content-Type: application/json' \
            -H "X-API-Key: ${API_KEY}" \
            -H "Idempotency-Key: ${IDEMPOTENCY_KEY}" \
            --data '{"subject":"Concurrency check","body":"Sent by scripts/concurrency-check.sh"}')
        printf '%s\n' "$code" > "${work_dir}/code-${i}"
    ) &
done
wait

echo "HTTP status counts:"
cat "${work_dir}"/code-* | sort | uniq -c
echo

echo "Distinct ticket ids returned:"
ids=$(grep -ho '"id":"[^"]*"' "${work_dir}"/body-*.json | sed 's/"id":"//; s/"$//' | sort -u)
echo "${ids}"
echo

distinct=$(printf '%s\n' "${ids}" | grep -c . || true)
echo "Distinct ticket id count: ${distinct}"
echo

rows=$(docker compose exec -T db psql -U app -d app -tAc \
    "SELECT COUNT(*) FROM tickets WHERE idempotency_key = '${IDEMPOTENCY_KEY}'" | tr -d '[:space:]')
echo "Ticket rows in the database for this key: ${rows}"
