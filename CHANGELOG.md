# Changelog

All notable changes to `dgtlss/atlas` will be documented in this file.

## 2.0.0 candidate (unreleased)

- Support Laravel 12 and 13, with a PHP 8.3 minimum on Laravel 12 and PHP 8.4 on Laravel 13.
- Correct GET and HEAD negotiation, Vary handling, canonical URLs, list merging and body-specific headers. Isolate cached representations by source, context and optional presenter revision.
- Share an immutable document, scoped extraction and renderer registry across HTTP, CLI and publishing. Keep the v1 presenter and transformer contracts.
- Add route listing, configuration diagnostics, byte-accurate previews and bounded opt-in discovery snapshots with drift checks.
- Include the planned 2.1 features in this branch. These cover plain text, JSON Lines, optional model counters, a protected local comparison view, Columbus integration, incremental reuse and queued builds with per-page retries.
- See the [upgrade guide](docs/upgrade.md) for behaviour changes, compatibility and rollback.

## 1.0.0 - 2026-03-15

- Added the initial `Atlas` release for exposing opted-in Laravel routes as Markdown and JSON.
- Added the `Route::atlas(array $options = [])` macro and `atlas` middleware alias.
- Added generic HTML-to-Markdown and HTML-to-JSON transformers plus presenter-based overrides.
- Added configurable negotiation, metadata, response headers, and optional transformed-response caching.
- Added package tests, compatibility guidance, and CI/release hardening for the v1 contract.
