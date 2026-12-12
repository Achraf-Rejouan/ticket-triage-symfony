#!/usr/bin/env bash
#
# End-to-end run through the production path with the real local model.
#
# It starts app/worker/db with LLM_TIMEOUT=30, clears the local tables, POSTs the
# 120 evaluation tickets at a modest rate, waits for the queue to drain, and
# reports the final status counts. It is a correctness check on a single CPU,
# not a throughput benchmark.
#
# Usage: scripts/e2e-real-llm.sh
# Output: docs/evidence/e2e-real-llm.txt and e2e-real-llm-worker.log

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

API_URL="${API_URL:-http://localhost:8080}"
API_KEY="${API_KEY:-local-dev-key}"
RUN_ID="${RUN_ID:-$(date -u +%Y%m%dT%H%M%SZ)}"
POST_DELAY_SECONDS="${POST_DELAY_SECONDS:-0.2}"
DRAIN_POLL_SECONDS="${DRAIN_POLL_SECONDS:-5}"
DRAIN_TIMEOUT_SECONDS="${DRAIN_TIMEOUT_SECONDS:-3600}"
EVIDENCE="${EVIDENCE:-docs/evidence/e2e-real-llm.txt}"
WORKER_LOG="${WORKER_LOG:-docs/evidence/e2e-real-llm-worker.log}"
DATASET="data/eval/tickets.jsonl"

mkdir -p docs/evidence
: > "$WORKER_LOG"

# Keep every line in the evidence file and on the terminal.
exec > >(tee "$EVIDENCE") 2>&1

psql_query() {
    docker compose exec -T db psql -U app -d app -Atc "$1"
}

wait_for_api() {
    local deadline=$((SECONDS + 120))

    while (( SECONDS < deadline )); do
        if curl -fsS "$API_URL/health" >/dev/null 2>&1; then
            return 0
        fi

        sleep 2
    done

    echo "The API did not become healthy at $API_URL." >&2
    return 1
}

echo "E2E real LLM run"
echo "================"
echo "Date (UTC): $(date -u +%Y-%m-%dT%H:%M:%SZ)"
echo "Run id: $RUN_ID"
echo "Dataset: $DATASET"
echo "Dataset sha256: $(sha256sum "$DATASET" | awk '{print $1}')"
echo "Git commit: $(git rev-parse HEAD)"
echo "Host: $(uname -srm)"
echo "Docker: $(docker version --format '{{.Server.Version}}')"
echo "Compose: $(docker compose version --short 2>/dev/null || docker compose version)"
echo "POST delay: ${POST_DELAY_SECONDS}s between requests"
echo "Drain poll: ${DRAIN_POLL_SECONDS}s, timeout: ${DRAIN_TIMEOUT_SECONDS}s"
echo

echo "Starting app, worker and db with LLM_TIMEOUT=30 ..."
LLM_TIMEOUT=30 docker compose up -d --build app worker db
wait_for_api

echo
echo "Container configuration"
echo "-----------------------"
docker compose exec -T worker printenv LLM_BASE_URL LLM_MODEL LLM_TIMEOUT | sed 's/^/worker /'
docker compose exec -T app printenv LLM_BASE_URL LLM_MODEL LLM_TIMEOUT | sed 's/^/app    /'
docker compose exec -T worker php -r '
    $url = rtrim((string) getenv("LLM_BASE_URL"), "/") . "/models";
    $body = @file_get_contents($url, false, stream_context_create(["http" => ["timeout" => 5]]));
    echo $body === false ? "model endpoint: unreachable\n" : "model endpoint: reachable\n";
'
docker compose exec -T worker php bin/console about --only=version 2>/dev/null | grep -E "Symfony|PHP" || true

echo
echo "Clearing local tickets, classifications and Messenger queues ..."
psql_query "TRUNCATE classifications, tickets, messenger_messages CASCADE;" >/dev/null
echo "Rows after truncate: tickets=$(psql_query "SELECT count(*) FROM tickets;") messenger=$(psql_query "SELECT count(*) FROM messenger_messages;")"
echo

START_ISO="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
START_TS="$(date +%s.%N)"
POSTED=0
HTTP_FAILURES=0

echo "Posting 120 tickets ..."

while IFS= read -r row; do
    ticket_id="$(jq -r '.id' <<<"$row")"
    payload="$(jq -c '{subject, body}' <<<"$row")"
    idempotency_key="e2e-${RUN_ID}-${ticket_id}"
    tmp_body="$(mktemp)"

    code="$(curl -sS -o "$tmp_body" -w '%{http_code}' \
        -X POST "$API_URL/api/tickets" \
        -H 'Content-Type: application/json' \
        -H "X-API-Key: $API_KEY" \
        -H "Idempotency-Key: $idempotency_key" \
        -d "$payload")"

    if [[ "$code" != "202" ]]; then
        echo "  $ticket_id returned HTTP $code: $(cat "$tmp_body")"
        HTTP_FAILURES=$((HTTP_FAILURES + 1))
    fi

    rm -f "$tmp_body"
    POSTED=$((POSTED + 1))

    if (( POSTED % 20 == 0 )); then
        echo "  posted $POSTED/120"
    fi

    sleep "$POST_DELAY_SECONDS"
done < <(jq -c '.' "$DATASET")

echo "Posted $POSTED tickets, non-202 responses: $HTTP_FAILURES"
echo

echo "Waiting for the queue to drain ..."
DEADLINE=$((SECONDS + DRAIN_TIMEOUT_SECONDS))
DRAINED=0
LAST_REPORT=0

while (( SECONDS < DEADLINE )); do
    pending="$(psql_query "SELECT count(*) FROM tickets WHERE status = 'PENDING';")"
    queued="$(psql_query "SELECT count(*) FROM messenger_messages WHERE queue_name = 'async';")"
    failed_queue="$(psql_query "SELECT count(*) FROM messenger_messages WHERE queue_name = 'failed';")"
    elapsed=$(( SECONDS - (DEADLINE - DRAIN_TIMEOUT_SECONDS) ))

    if (( elapsed - LAST_REPORT >= 30 )); then
        echo "  ${elapsed}s: pending=$pending async_queue=$queued failed_queue=$failed_queue"
        LAST_REPORT=$elapsed
    fi

    if [[ "$pending" == "0" && "$queued" == "0" ]]; then
        DRAINED=1
        break
    fi

    sleep "$DRAIN_POLL_SECONDS"
done

END_TS="$(date +%s.%N)"
DRAIN_SECONDS="$(awk -v start="$START_TS" -v end="$END_TS" 'BEGIN { printf "%.1f", end - start }')"

echo
if (( DRAINED == 1 )); then
    echo "Queue drained in ${DRAIN_SECONDS}s (from the first POST until pending=0 and async=0)."
else
    echo "Queue did NOT drain within ${DRAIN_TIMEOUT_SECONDS}s."
fi

echo
echo "Final ticket status counts"
echo "--------------------------"
docker compose exec -T db psql -U app -d app -c \
    "SELECT status, count(*) AS tickets FROM tickets GROUP BY status ORDER BY status;"

echo "Total tickets: $(psql_query "SELECT count(*) FROM tickets;")"
echo "Settled (CLASSIFIED + FALLBACK): $(psql_query "SELECT count(*) FROM tickets WHERE status IN ('CLASSIFIED','FALLBACK');")"
echo "Pending: $(psql_query "SELECT count(*) FROM tickets WHERE status = 'PENDING';")"
echo "FAILED: $(psql_query "SELECT count(*) FROM tickets WHERE status = 'FAILED';")"
echo "Messenger async rows: $(psql_query "SELECT count(*) FROM messenger_messages WHERE queue_name = 'async';")"
echo "Messenger failed rows: $(psql_query "SELECT count(*) FROM messenger_messages WHERE queue_name = 'failed';")"
echo

echo "Classification methods"
echo "----------------------"
docker compose exec -T db psql -U app -d app -c \
    "SELECT method, count(*) AS classifications FROM classifications GROUP BY method ORDER BY method;"
docker compose exec -T db psql -U app -d app -c \
    "SELECT attempts, count(*) AS classifications FROM classifications GROUP BY attempts ORDER BY attempts;"
docker compose exec -T db psql -U app -d app -c \
    "SELECT provider, model, count(*) AS classifications FROM classifications GROUP BY provider, model ORDER BY provider, model;"
echo

echo "Messenger retries and failures from the worker log"
echo "--------------------------------------------------"
docker compose logs --no-color --since "$START_ISO" worker > "$WORKER_LOG" 2>&1 || true

RETRY_EVENTS="$(grep -c 'Sending for retry' "$WORKER_LOG" || true)"
FAILED_EVENTS="$(grep -c 'Removing from transport after' "$WORKER_LOG" || true)"
RECEIVED_EVENTS="$(grep -c 'Received message App\\Application\\Message\\ClassifyTicket' "$WORKER_LOG" || true)"
HANDLED_EVENTS="$(grep -c 'was handled successfully' "$WORKER_LOG" || true)"

echo "Received deliveries: $RECEIVED_EVENTS"
echo "Handled acknowledgements: $HANDLED_EVENTS"
echo "Messenger retry warnings: $RETRY_EVENTS"
echo "Messages removed after exhausting retries: $FAILED_EVENTS"
echo "Worker log: $WORKER_LOG"
if (( RETRY_EVENTS > 0 )); then
    echo
    echo "Retry warnings (the line does not carry the ticket id; the count is deliveries sent for retry):"
    grep 'Sending for retry' "$WORKER_LOG" | sed 's/^/  /'
fi

echo
echo "Verdict"
echo "-------"
if [[ "$POSTED" == "120" && "$HTTP_FAILURES" == "0" && "$DRAINED" == "1" ]]; then
    total="$(psql_query "SELECT count(*) FROM tickets;")"
    settled="$(psql_query "SELECT count(*) FROM tickets WHERE status IN ('CLASSIFIED','FALLBACK');")"

    if [[ "$total" == "120" && "$settled" == "120" ]]; then
        echo "PASS: 120 posted, 120 present, 120 settled, no ticket lost."
    else
        echo "FAIL: posted=120 but total=$total settled=$settled."
    fi
else
    echo "FAIL: posted=$POSTED, non-202=$HTTP_FAILURES, drained=$DRAINED."
fi

echo
echo "This is a single-CPU local qwen2.5:7b run, not a throughput benchmark."
