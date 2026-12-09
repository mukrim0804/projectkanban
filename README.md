# Engineering Kanban Workbench

[![CI](https://github.com/mukrim0804/projectkanban/actions/workflows/ci.yml/badge.svg)](https://github.com/mukrim0804/projectkanban/actions/workflows/ci.yml)

**Live Zero-Auth Demo:** [https://kanban.mukrim.my.id/?lang=en](https://kanban.mukrim.my.id/?lang=en)

A full-stack Kanban workbench built with **Laravel 13, Inertia.js, Vue 3, TypeScript, and Pinia** that solves three practical frontend/backend synchronization challenges: eliminating initial loading spinners via server-hydrated Inertia props, providing instant drag-and-drop with automatic snapshot rollback on API failure, and maintaining arbitrary card ordering with O(1) single-row database updates using `DECIMAL(20, 10)` fractional indexing.

---

## Architecture Overview

```mermaid
flowchart LR
    A["GET / (Initial Load)"] --> B["BoardController@index"]
    B -->|"Inertia Props (initialColumns, members)"| C["Kanban/Index.vue (TypeScript)"]
    C -->|"hydrate(props) · 0 extra fetch"| D["Pinia useKanbanStore"]
    D -->|"Drag Card (Optimistic UI)"| E["Deep Snapshot + Instant DOM Update"]
    E -->|"PATCH /kanban/issues/{id}/move"| F["MoveIssueController + IssuePositionService"]
    F -->|"200 OK (1 UPDATE or TX Rebalance)"| G["Commit Authoritative Position + Telemetry"]
    F -->|"500 / 422 (Simulate API Failure)"| H["Restore Deep Snapshot + Rollback Toast"]
```

---

## Architecture & Trade-offs

**Inertia Hydration vs. Decoupled SPA:** Delivering initial columns, members, and sprint issues via server-rendered Inertia props eliminates the client-side boot waterfall and loading spinner while keeping routing, session sandboxes, and validation in one Laravel codebase. The trade-off is tighter coupling between controller payloads and Vue page contracts than an independent REST or GraphQL API.

**Fractional Indexing (`DECIMAL(20,10)`) vs. Integer Re-indexing:** Computing midpoints with `Brick\Math\BigDecimal` turns normal card drops into O(1) single-row `UPDATE` queries instead of rewriting every sibling row. The trade-off is gradual precision exhaustion after repeated bisections in the same gap; when spacing narrows below `0.00001`, `IssuePositionService` runs a transactional rebalance (`1000, 2000, 3000, ...`) guarded by `lockForUpdate()`, exchanging brief column-scoped lock contention for unbounded reordering.

**Optimistic Pinia State vs. Pessimistic Persistence:** Capturing a deep pre-drag snapshot before `vuedraggable` mutates arrays provides 0ms drag feedback and deterministic rollback when Laravel returns HTTP `500` (verifiable via the fault-injection toggle). The trade-off is eventual consistency across tabs—server responses reconcile authoritative positions rather than streaming real-time CRDT merges over WebSockets.

**Stateless Readiness Probe (`/api/health`):** Separate from session-backed Inertia routes, `GET /api/health` runs on the stateless API middleware stack, executes a live `SELECT 1` database latency check, and returns JSON (`200` `ok` or `503` `degraded`) for container orchestrators and uptime monitors.

```mermaid
sequenceDiagram
    autonumber
    actor User
    participant Pinia as Pinia Store (useKanbanStore)
    participant API as Laravel (MoveIssueController)
    participant DB as IssuePositionService & DB

    User->>Pinia: Drag & drop card to target slot
    Pinia->>Pinia: capturePreDragSnapshot() + 0ms optimistic DOM update
    Pinia->>API: PATCH /kanban/issues/{id}/move (prev/next pos, simulate_failure)

    alt Fault Injection Active (simulate_failure = true)
        API-->>Pinia: HTTP 500 ROLLBACK_TRIGGERED
        Pinia->>Pinia: Restore preDragSnapshot + rollback flash & toast
    else Normal Persistence (Fractional Indexing DECIMAL(20,10))
        API->>DB: calculatePosition() via BigDecimal(scale=10)
        alt Gap >= 0.00001 (Common Path)
            DB->>DB: Single-row O(1) UPDATE (column_id, position)
            DB-->>API: Updated issue (queries_executed = 1)
        else Gap < 0.00001 (Precision Exhausted)
            DB->>DB: DB::transaction() + lockForUpdate() rebalance (1000, 2000, ...)
            DB-->>API: Rebalanced positions map
        end
        API-->>Pinia: HTTP 200 OK (authoritative position + telemetry)
        Pinia->>Pinia: Commit server position + synced flash
    end
```

---

## Technical Highlights

- **Zero-Spinner Initial Hydration (Inertia.js):** Initial columns, team members, and seeded sprint issues (`DEV-101`–`DEV-110`) are delivered directly in the initial HTML Inertia payload without a secondary client-side boot fetch.
- **Optimistic UI & Automatic Rollback (Pinia):** Before `vuedraggable` mutates column arrays, the store captures a deep snapshot. Toggling **Simulate API Failure** forces real HTTP `500` responses from Laravel so reviewers can observe immediate state restoration and telemetry logging.
- **Fractional Indexing & Transactional Auto-Rebalancing:** Managed in [`app/Services/IssuePositionService.php`](app/Services/IssuePositionService.php) using `Brick\Math\BigDecimal` at 10-decimal precision (`DECIMAL(20, 10)`). Inserting a card between two neighbors executes a single `UPDATE` query; if the gap narrows below `0.00001`, the target column is rebalanced (`1000, 2000, 3000, ...`) inside a single `DB::transaction()` using `lockForUpdate()`.
- **Strict TypeScript Frontend:** The Vue 3 SFCs, Pinia store, Inertia entry point, and i18n modules are strictly typed (`"strict": true`) and verified in CI with `vue-tsc --noEmit`.
- **PostgreSQL 16 & MySQL 8 / SQLite Compatibility:** Migrations, composite indexes (`(sandbox_token, column_id, position)`), and aggregate sandbox pruning queries are tested against real PostgreSQL 16 in CI, alongside `php artisan kanban:explain-board` for inspecting `EXPLAIN (ANALYZE, BUFFERS)` query plans.
- **Cross-Subdomain Bilingual Sync (EN / ID):** Supports `?lang=en|id`, `/lang/{locale}`, session storage, and an unencrypted shared cookie (`mukrim_lang`) scoped to the root domain when hosted on subdomains.
- **Zero-Auth Isolated Sandbox & Abuse Protection:** Each visitor receives an isolated `sandbox_token` with IP-scoped rate limiters, per-sandbox issue quotas, reset cooldown (`429`), and `php artisan kanban:prune-sandboxes`.
- **Multi-Stage Non-Root Docker & Static Hosting Compatibility:** Runs in containers via a 3-stage `Dockerfile` (`composer:2` → `node:22-alpine` → non-root `php:8.3-fpm-alpine` UID `1000`) with Nginx 1.27 and PostgreSQL 16, while still compiling static Vite assets (`public/build/`) for PHP-only shared hosting without Node.js/SSR.

---

## Quick Start with Docker (PostgreSQL 16)

Run the full stack (PHP 8.3-FPM + Nginx + PostgreSQL 16) with a single command:

```bash
cp .env.docker.example .env && docker compose up --build
```

The app will be available at **http://localhost:8080** (migrations and metadata seeding run automatically on startup). Verify database readiness at any time via `GET /api/health` (`200` when healthy, `503` when degraded).

To run with the optional **MySQL 8.4** service profile instead, update `DB_CONNECTION=mysql`, `DB_HOST=mysql`, and `DB_PORT=3306` in `.env`, then run:

```bash
docker compose --profile mysql up --build
```

---

## Local Development (Without Docker)

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed
npm run dev
php artisan serve
```

### Verification Commands

```bash
# TypeScript strict type-checking (Vue SFCs + Pinia + i18n)
npm run typecheck

# Production frontend bundle (Vite 8 + Tailwind CSS v4)
npm run build

# PHPUnit feature & unit test suite
php artisan test

# Inspect query plan for the core board hydration query
php artisan kanban:explain-board --seed-noise=200
```

---

## Tech Stack

- **Backend:** PHP 8.3, Laravel 13, `inertiajs/inertia-laravel`, `brick/math`, PostgreSQL 16 / MySQL 8 / SQLite
- **Frontend:** Vue 3 (`<script setup lang="ts">`), TypeScript (`strict: true`), `@inertiajs/vue3`, Pinia, Tailwind CSS v4, `vuedraggable`, Lucide Icons
- **Infrastructure & Quality:** Multi-stage Docker (non-root PHP-FPM + Nginx), Vite 8, `vue-tsc`, PHPUnit 12, GitHub Actions CI
