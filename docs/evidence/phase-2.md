# Phase 2 verification

- Date: 2026-12-12T06:09:00Z
- Measured code commit: a7b52bb (a7b52bb210be65f30ef9aca848ffc147b28473bd)
- Host: Arch Linux, kernel 7.3.8-arch1-1, PHP 8.5.13, Composer 2.11.4
- Docker 29.10.1, Docker Compose 5.8.1
- Containers: PHP 8.3.37, Symfony v7.4.26, PostgreSQL 16.16
- ANSI color sequences were removed for readability. The absolute project path was
  replaced with `<project>` for publication; no measured value changed.
- The evidence commit follows the measured code commit and changes documentation only.

## composer lint

```text
$ composer lint
You are running PHP CS Fixer on PHP 8.5.13, but the minimum PHP version supported by your project in composer.json is PHP 8.2. Executing PHP CS Fixer on newer PHP versions may introduce syntax or features not yet available in PHP 8.2, which could cause issues under that version. It is recommended to run PHP CS Fixer on PHP 8.2, to fit your project specifics.
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.33 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "<project>/.php-cs-fixer.dist.php".
Running analysis on 11 cores with 10 files per process.
Using cache file ".php-cs-fixer.cache".
  0/63 [░░░░░░░░░░░░░░░░░░░░░░░░░░░░]   0%
 63/63 [▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓] 100%


Found 0 of 63 files that can be fixed in 0.334 seconds, 20.00 MB memory used
EXIT:0
```

## composer analyse

```text
$ composer analyse
Note: Using configuration file <project>/phpstan.neon.

 [OK] No errors                                                                 

EXIT:0
```

## Tests

The database is not published on the host, so the suite runs in the app container. It uses the
real PostgreSQL database, the real Doctrine Messenger transport and a real Messenger `Worker`.
Only the external LLM is replaced, by `FakeLlmClient`; no result in this run is model performance.

```text
$ docker compose run --rm app composer test
 Container symfony-db-1 Running 
 Container symfony-db-1 Waiting 
 Container symfony-db-1 Healthy 
 Container symfony-app-run-2e8742af5b75 Creating 
 Container symfony-app-run-2e8742af5b75 Created 
PHPUnit 12.5.48 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.3.37
Configuration: /app/phpunit.dist.xml

...................[error] Uncaught PHP Exception Symfony\Component\HttpKernel\Exception\NotFoundHttpException: "No route found for "GET http://localhost/api/tickets/not-a-uuid"" at RouterListener.php line 192
................................               51 / 51 (100%)

Time: 00:14.664, Memory: 52.50 MB

OK (51 tests, 226 assertions)
EXIT:0
```

The `[error]` line is Symfony logging the 404 produced by the malformed-ticket-id test; the test
asserts that 404 and passes.

## Stack smoke test with no provider configured

NFR5 says `docker compose up` must work without an API key. `LLM_BASE_URL` is empty in this run, so
the adapter raises a permanent error and the worker falls back to the rules classifier. The ticket
was posted, the async message was consumed, and the follow-up read shows the stored result.

```text
$ docker compose up -d --build
 Image symfony-app Building 
 Image symfony-worker Building 
#1 [internal] load local bake definitions
#1 reading from stdin 993B done
#1 DONE 0.0s

#2 [worker internal] load build definition from Dockerfile
#2 transferring dockerfile: 1.07kB done
#2 DONE 0.0s

#3 [app] resolve image config for docker-image://docker.io/docker/dockerfile:1
#3 DONE 1.0s

#4 [worker] docker-image://docker.io/docker/dockerfile:1@sha256:572cebbc2b15e6f84c077742952674889cb63cd5e9b80abdffcbe587b6f19183
#4 resolve docker.io/docker/dockerfile:1@sha256:572cebbc2b15e6f84c077742952674889cb63cd5e9b80abdffcbe587b6f19183 0.0s done
#4 CACHED

#5 [app internal] load metadata for docker.io/library/composer:2
#5 ...

#6 [worker internal] load metadata for docker.io/library/php:8.3-cli
#6 DONE 0.7s

#5 [worker internal] load metadata for docker.io/library/composer:2
#5 DONE 0.9s

#7 [app internal] load .dockerignore
#7 transferring context: 152B done
#7 DONE 0.0s

#8 [app] FROM docker.io/library/composer:2@sha256:7300b1d7254fa3d1db0d6b30f006f7898fc768f28db6720607cb66e59566032f
#8 resolve docker.io/library/composer:2@sha256:7300b1d7254fa3d1db0d6b30f006f7898fc768f28db6720607cb66e59566032f 0.0s done
#8 DONE 0.0s

#9 [app stage-0 1/8] FROM docker.io/library/php:8.3-cli@sha256:a59cecda6bd7ba9b117d3f1047963fdd6e04f8a87012401831ef3caf44324f9a
#9 resolve docker.io/library/php:8.3-cli@sha256:a59cecda6bd7ba9b117d3f1047963fdd6e04f8a87012401831ef3caf44324f9a 0.0s done
#9 DONE 0.0s

#10 [app internal] load build context
#10 transferring context: 27.81kB done
#10 DONE 0.0s

#11 [app stage-0 2/8] RUN apt-get update     && apt-get install -y --no-install-recommends         libicu-dev         libpq-dev         libzip-dev         unzip     && docker-php-ext-install intl opcache pdo_pgsql zip     && rm -rf /var/lib/apt/lists/*
#11 CACHED

#12 [app stage-0 5/8] COPY composer.json composer.lock symfony.lock ./
#12 CACHED

#13 [app stage-0 3/8] COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
#13 CACHED

#14 [app stage-0 4/8] WORKDIR /app
#14 CACHED

#15 [app stage-0 6/8] RUN composer install --no-interaction --prefer-dist --no-scripts --no-progress
#15 CACHED

#14 [worker stage-0 4/8] WORKDIR /app
#14 CACHED

#12 [worker stage-0 5/8] COPY composer.json composer.lock symfony.lock ./
#12 CACHED

#11 [worker stage-0 2/8] RUN apt-get update     && apt-get install -y --no-install-recommends         libicu-dev         libpq-dev         libzip-dev         unzip     && docker-php-ext-install intl opcache pdo_pgsql zip     && rm -rf /var/lib/apt/lists/*
#11 CACHED

#13 [worker stage-0 3/8] COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
#13 CACHED

#16 [app stage-0 7/8] COPY . .
#16 DONE 0.1s

#17 [worker stage-0 8/8] RUN cp .env.example .env     && composer dump-autoload --optimize --no-interaction
#17 0.750 Generating optimized autoload files
#17 2.781 Generated optimized autoload files containing 5601 classes
#17 DONE 2.8s

#18 [worker] exporting to image
#18 exporting layers 0.1s done
#18 exporting manifest sha256:d400fc5deeeee92d8e2da8f4f6f52bca137d22f68df81f42163c3f2bfc52fc72 0.0s done
#18 exporting config sha256:7ac5e6dbc0586dd5abbe2a5f9d7c58afc3cbbf73510972803a153bd7cc4d9201 0.0s done
#18 exporting attestation manifest sha256:d1c94105a211aef93882cae06ff33e91203a7932b2dd33c7fb6936dcd71a1cfa 0.0s done
#18 exporting manifest list sha256:f17eac17cdfe47aa0c087806e8ad19f280972ef7fd2ae9a5b849c8c15112e420 0.0s done
#18 naming to docker.io/library/symfony-worker:latest done
#18 unpacking to docker.io/library/symfony-worker:latest
#18 unpacking to docker.io/library/symfony-worker:latest 0.1s done
#18 DONE 0.3s

#19 [app] exporting to image
#19 exporting layers 0.1s done
#19 exporting manifest sha256:f3a0f925937b00150830ef1182ccaa28beba1c3bcc64207ccbc9a53c1839de72 0.0s done
#19 exporting config sha256:837bddae589ec967becc4c1c875ff4d24119715f2656a25bf427441c54788aed 0.0s done
#19 exporting attestation manifest sha256:63de8f1b68d2d9c20f9a4e2aa56bd582b1036315296906bbe5d2d72b22e19dce 0.0s done
#19 exporting manifest list sha256:2a014e89da1819ada8683840ca27644819f830ba81ccdbf600d8faa5259904cf 0.0s done
#19 naming to docker.io/library/symfony-app:latest done
#19 unpacking to docker.io/library/symfony-app:latest 0.1s done
#19 DONE 0.3s

#20 [app] resolving provenance for metadata file
#20 DONE 0.0s

#21 [worker] resolving provenance for metadata file
#21 DONE 0.0s
 Image symfony-app Built 
 Image symfony-worker Built 
 Container symfony-db-1 Running 
 Container symfony-app-1 Recreate 
 Container symfony-app-1 Recreated 
 Container symfony-worker-1 Recreate 
 Container symfony-worker-1 Recreated 
 Container symfony-db-1 Waiting 
 Container symfony-db-1 Healthy 
 Container symfony-app-1 Starting 
 Container symfony-app-1 Started 
 Container symfony-app-1 Waiting 
 Container symfony-app-1 Healthy 
 Container symfony-worker-1 Starting 
 Container symfony-worker-1 Started 
EXIT:0

$ docker compose ps --format '{{.Service}} {{.Status}}'
app Up 12 seconds (healthy)
db Up 22 minutes (healthy)
worker Up 6 seconds

$ KEY=phase2-evidence-1797055758
$ curl -sS -X POST http://localhost:8080/api/tickets ...
{"id":"3bb13848-e232-4bf1-877b-70eb7c3b655e","status":"PENDING"}

$ curl -sS -H 'X-API-Key: local-dev-key' http://localhost:8080/api/tickets/3bb13848-e232-4bf1-877b-70eb7c3b655e
{"id":"3bb13848-e232-4bf1-877b-70eb7c3b655e","subject":"Facture en double","body":"J ai ete preleve deux fois pour la meme commande.","status":"FALLBACK","created_at":"2026-12-12T06:09:18+00:00","updated_at":"2026-12-12T06:09:19+00:00","classification":{"category":"billing","priority":"medium","language":"fr","summary":"Facture en double","method":"rules","provider":null,"model":null,"attempts":1,"latency_ms":0,"prompt_tokens":null,"completion_tokens":null,"created_at":"2026-12-12T06:09:19+00:00"}}

$ docker compose exec -T db psql -U app -d app -c 'SELECT COUNT(*) FROM messenger_messages'
 remaining_messages 
--------------------
                  0
(1 row)
```

The zero message count shows the message was acknowledged, not left in the queue. The wall-clock
values in this section are not pipeline latency measurements: the shell command sleeps 4 s before
the read, and `latency_ms` in the payload measures time inside failed LLM calls, not the HTTP
request.

## Not run

- No real LLM provider (hosted or Ollama) was called, so there is no model accuracy, model latency
  or token measurement. `FakeLlmClient` output is not model performance.
- The evaluation command (`app:eval`) does not exist yet; it arrives in Phase 4.
- The k6 load test arrives in Phase 5.
- The GitHub Actions workflow has not been executed on GitHub.
