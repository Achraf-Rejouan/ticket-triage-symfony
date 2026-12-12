# ADR 0002: A narrow `LlmClient` port instead of a vendor SDK

- Status: accepted
- Date: 2026-12-12
- Phase: 2

## Context

PRD FR5 requires the worker to call an `LlmClient` port. The provider is an OpenAI-compatible
chat-completions endpoint, with Ollama as the local option. The external call is the least reliable
part of the system: it can time out, return HTTP 429 or 5xx, return text that is not JSON, or
return JSON that does not match the PRD §4 schema. Tests must run deterministically without a
network call.

The Application layer must not depend on an HTTP client or a vendor SDK, and the validation rules
must be the same whichever provider answered.

## Decision

`LlmClient` is a one-method port in `Application/Classification`:

```php
classify(TicketContent $content, ?string $validationError = null): RawLlmOutput
```

- The adapter owns the wire protocol: URL, headers, key, timeout, the request body and error
  classification. It returns `RawLlmOutput`, which carries the raw assistant text plus the
  provider name, model name and token counts when the provider reports them.
- The adapter does **not** validate the answer against the schema. Parsing and validation live in
  `OutputValidator`, inside the Application layer, so every adapter is held to the same rules.
- The second parameter is the validation error of the previous answer. It lets the pipeline ask
  for a corrected answer without the adapter knowing anything about the schema.
- `TransientLlmError` means "retrying may succeed" (timeout, 429, 5xx, malformed provider
  envelope). `PermanentLlmError` means retrying cannot help (missing base URL, 4xx other than
  429).
- `FakeLlmClient` implements the same port and is bound only in the `test` environment.

## Alternatives considered

- **A vendor SDK (for example an OpenAI PHP client).** Rejected: another dependency for one POST
  request, less control over timeouts and error mapping, and no benefit for Ollama.
- **Returning a typed `ClassificationResult` from the adapter.** Rejected: it would put the
  PRD §4 schema rules inside the HTTP adapter, so a second provider would either duplicate or
  bypass them. The pipeline would also lose the raw text needed for the re-prompt error message.
- **A generic `HttpClient` injected directly into the pipeline.** Rejected: the pipeline would
  know about HTTP, and tests would have to intercept the network instead of swapping one class.
- **One port per provider.** Rejected: the providers share the OpenAI protocol; only the base URL,
  model and key differ, and those are configuration.

## Consequences

- Tests bind the fake and never touch the network; the same pipeline code is exercised.
- Adding a provider that speaks the same protocol is a configuration change, not a code change.
- Error classification is the adapter's responsibility, so the retry policy stays in one place
  (`ClassificationPipeline`) and does not leak into HTTP code.
- Token counts are optional and stored as `null` when the provider omits them; the pipeline never
  invents a number.

## Addendum: code fences and `response_format` (Phase 4)

### Context

The local provider (`qwen2.5:7b` through Ollama) is asked in the prompt not to use Markdown. The
OpenAI-compatible protocol exposes a `response_format: {"type":"json_object"}` option, but a
provider may ignore it or may still return a fenced answer. Phase 4 measures the real model, so the
evaluation and the production pipeline must agree on what counts as valid JSON.

### Decision

- `OutputValidator` strips one surrounding Markdown code fence before JSON decoding. A fenced but
  otherwise valid object is valid output. Text before or after the fence is not removed.
- `OpenAiCompatibleLlmClient` sends `response_format: {"type":"json_object"}` with every request.
  The response is still validated, so an endpoint that ignores the option is not trusted.
- The evaluation counts every response that needed stripping and every response that stayed
  invalid after the fence was removed.

### Consequences

- A cosmetic fence no longer forces a fallback to the rules classifier.
- The evaluation can report fence frequency separately from invalid-output frequency; they are
  different failures.
- `response_format` is part of the wire protocol, so a provider that rejects the field with a 400
  would be a permanent error. Ollama 0.40.21 accepted it in the Step 0 probe; the evaluation report
  states which provider and model were used.
