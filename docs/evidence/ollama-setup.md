# Ollama setup verification

- Date: 2026-12-12T20:13:26Z
- Measured commit: 39db00c (39db00c: compose `extra_hosts`, `.env`/`.env.example`, README section)
- Host: Arch Linux, kernel 7.3.8-arch1-1, PHP 8.5.13
- Docker 29.10.1, Docker Compose 5.8.1
- Ollama 0.40.21, model `qwen2.5:7b`, digest `845dbda0ea48ed749caafd9e6037047aa19acfcfd82e704d7ca97d631a0b697e`
- App/worker image: PHP 8.3, Symfony 7.4.26
- ANSI color sequences were removed for readability. The sudo authentication check was
  removed for publication; no measured value changed.

## Access check

The setup commands were run with sudo. The authentication method and any password are not recorded
here. No package was installed, no firewall rule was changed and no other unit was touched.

## 1. docker0 address

```text
$ ip -4 addr show docker0
4: docker0: <NO-CARRIER,BROADCAST,MULTICAST,UP> mtu 1500 qdisc noqueue state DOWN group default qlen 0
    inet 172.17.0.1/16 brd 172.17.255.255 scope global docker0
       valid_lft forever preferred_lft forever
```

The address is `172.17.0.1`. The compose network is a different bridge:

```text
$ docker network inspect symfony_default --format '{{range .IPAM.Config}}{{.Gateway}}{{end}}'
172.19.0.1
$ docker network inspect bridge --format '{{range .IPAM.Config}}{{.Gateway}}{{end}}'
172.17.0.1
```

That is why `docker-compose.yml` maps `host.docker.internal` to `172.17.0.1` explicitly for `app`
and `worker` instead of using `host-gateway`.

## 2. systemd override

Before the change, the drop-in directory did not exist:

```text
$ ls -la /etc/systemd/system/ollama.service.d/
ls: cannot access '/etc/systemd/system/ollama.service.d/': No such file or directory
```

Created with:

```bash
sudo mkdir -p /etc/systemd/system/ollama.service.d
sudo tee /etc/systemd/system/ollama.service.d/override.conf >/dev/null <<'EOF'
[Unit]
After=docker.service
Wants=docker.service

[Service]
Environment="OLLAMA_HOST=172.17.0.1:11434"
EOF
```

Contents and permissions:

```text
$ cat /etc/systemd/system/ollama.service.d/override.conf
[Unit]
After=docker.service
Wants=docker.service

[Service]
Environment="OLLAMA_HOST=172.17.0.1:11434"

$ ls -la /etc/systemd/system/ollama.service.d/
total 8
drwxr-xr-x  2 root root   27 Dec 12 21:11 .
drwxr-xr-x 10 root root 4096 Dec 12 21:11 ..
-rw-r--r--  1 root root  103 Dec 12 21:11 override.conf
```

## 3. Reload, restart and listener check

```text
$ sudo systemctl daemon-reload && sudo systemctl restart ollama
restart_exit=0

$ sleep 5; systemctl is-active ollama
active

$ ss -ltn | grep 11434
LISTEN 0      4096      172.17.0.1:11434      0.0.0.0:*

$ systemctl show ollama -p Environment --no-pager
Environment=HOME=/var/lib/ollama OLLAMA_MODELS=/var/lib/ollama OLLAMA_HOST=172.17.0.1:11434
```

The listener is on `172.17.0.1:11434`; it is not on `0.0.0.0`. The service did not fail, so no
`journalctl` output was needed.

## 4. Host check

```text
$ OLLAMA_HOST=172.17.0.1:11434 ollama list
NAME          ID              SIZE      MODIFIED    
qwen2.5:7b    845dbda0ea48    4.7 GB    7 hours ago    
```

## 5. Container checks

From the default bridge, using the already present `php:8.3-cli` image (nothing was pulled):

```text
$ docker run --rm --add-host=host.docker.internal:host-gateway php:8.3-cli curl -s --max-time 10 http://host.docker.internal:11434/api/tags
{"models":[{"name":"qwen2.5:7b","model":"qwen2.5:7b","modified_at":"2026-12-12T14:32:55.864314396+01:00","size":4683087332,"digest":"845dbda0ea48ed749caafd9e6037047aa19acfcfd82e704d7ca97d631a0b697e","details":{"parent_model":"","format":"gguf","family":"qwen2","families":["qwen2"],"parameter_size":"7.6B","quantization_level":"Q4_K_M","context_length":32768,"embedding_length":3584,"runner":"ggml"},"capabilities":["completion","tools"]}]}
```

From the compose `app` service after recreating it with `extra_hosts`:

```text
$ docker compose up -d app worker
 Container symfony-db-1 Waiting 
 Container symfony-db-1 Healthy 
 Container symfony-app-1 Starting 
 Container symfony-app-1 Started 
 Container symfony-app-1 Waiting 
 Container symfony-app-1 Healthy 
 Container symfony-worker-1 Starting 
 Container symfony-worker-1 Started 

$ docker compose exec -T app getent hosts host.docker.internal
172.17.0.1      host.docker.internal

$ docker compose exec -T app curl -s --max-time 10 http://host.docker.internal:11434/api/tags
{"models":[{"name":"qwen2.5:7b","model":"qwen2.5:7b","modified_at":"2026-12-12T14:32:55.864314396+01:00","size":4683087332,"digest":"845dbda0ea48ed749caafd9e6037047aa19acfcfd82e704d7ca97d631a0b697e","details":{"parent_model":"","format":"gguf","family":"qwen2","families":["qwen2"],"parameter_size":"7.6B","quantization_level":"Q4_K_M","context_length":32768,"embedding_length":3584,"runner":"ggml"},"capabilities":["completion","tools"]}]}
```

Both returned HTTP 200 (`exit=0`) and listed `qwen2.5:7b`. No firewall rule was changed and no
`nft` diagnosis was necessary.

## 6. Real call through the OpenAI-compatible endpoint

The request body was built inside the app container from the real `PromptBuilder` (the same system
and user messages the adapter sends), with `temperature: 0` and `response_format: {"type":"json_object"}`.
It was sent to `/v1/chat/completions`, which is `LLM_BASE_URL` plus `/chat/completions`.

```text
$ docker compose exec -T app php -r '... (new PromptBuilder())->build(...); echo json_encode([...])' > /tmp/ollama-request.json
request bytes: 1803

$ docker compose exec -T app curl -sS --max-time 300 \
    -H 'Content-Type: application/json' \
    -w '\n__META__ http_code=%{http_code} time_total=%{time_total}s\n' \
    --data-binary @- http://host.docker.internal:11434/v1/chat/completions \
    < /tmp/ollama-request.json
{"id":"chatcmpl-3JVFK7KBHBMHPFC3J7BVKAY6RC","object":"chat.completion","created":1797106387,"model":"qwen2.5:7b","system_fingerprint":"fp_ollama","choices":[{"index":0,"message":{"role":"assistant","content":"{\"category\":\"billing\",\"priority\":\"high\",\"language\":\"fr\",\"summary\":\"Facture en double pour la même commande.\"}"},"finish_reason":"stop"}],"usage":{"prompt_tokens":360,"prompt_tokens_details":{"cached_tokens":0},"completion_tokens":26,"total_tokens":386}}

__META__ http_code=200 time_total=27.386159s
curl_exit=0
```

The content is a bare JSON object, **not** wrapped in a Markdown code fence.

The same request with `response_format` removed:

```text
{"id":"chatcmpl-AXPLEQDSU47M4B27GHKPUWA327","object":"chat.completion","created":1797106398,"model":"qwen2.5:7b","system_fingerprint":"fp_ollama","choices":[{"index":0,"message":{"role":"assistant","content":"{\"category\":\"billing\",\"priority\":\"high\",\"language\":\"fr\",\"summary\":\"Facture en double pour la même commande.\"}"},"finish_reason":"stop"}],"usage":{"prompt_tokens":360,"prompt_tokens_details":{"cached_tokens":359},"completion_tokens":26,"total_tokens":386}}

__META__ http_code=200 time_total=3.339742s
curl_exit=0
```

It is also bare JSON. For this ticket, `response_format` was accepted and did not change the
content. The second call was faster because Ollama reported 359 cached prompt tokens; these two
timings are connectivity and protocol checks, not a latency benchmark. The evaluation run measures
p50/p95 over 120 distinct tickets.

## 7. Model details

```text
$ OLLAMA_HOST=172.17.0.1:11434 ollama show qwen2.5:7b
  Model
    architecture        qwen2          
    parameters          7.6B           
    context length      32768          
    embedding length    3584           
    quantization        Q4_K_M         

  Capabilities
    completion    
    tools         
```

Recorded for the evaluation report: tag `qwen2.5:7b`, parameters `7.6B`, quantization `Q4_K_M`,
digest `845dbda0ea48ed749caafd9e6037047aa19acfcfd82e704d7ca97d631a0b697e`.

## Not done

- Ollama is not bound to `0.0.0.0`, and the firewall was not modified.
- No model performance was measured here. The 27.4 s and 3.3 s values are two probe calls on one
  ticket, not accuracy or latency statistics.
