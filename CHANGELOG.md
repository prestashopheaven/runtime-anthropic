# Changelog

The version is the one of the monorepo `mono-runtime-integration`.

## 1.2.1

- `CurlTransport` checks that the curl extension is there before any `curl_*` call (PrestaShop validator rule) and
  fails with a NETWORK error otherwise.

## 1.2.0

- First version: `ClaudeClient` (Messages API over curl, API version 2026-10-21), `MessageRequest` (system prompt with
  cache breakpoint, structured outputs, effort, server-side refusal fallback), `ResponseParser`/`MessageResponse`
  (refusal and max_tokens as failures, usage), `ClaudeApiException` (error classes, retry-after, isRetryable),
  `SecretMasker`, `CurlTransport`. Replaces the own Anthropic client of heavencategorysuggestions at its next change.
