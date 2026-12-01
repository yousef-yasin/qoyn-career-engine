# Frontend (`apps/frontend`)

TypeScript + Vite web client for the QOYN Career Engine API. No UI framework; plain DOM.

```
src/api/schema.d.ts   GENERATED from packages/shared/schemas/openapi.json (npm run gen:api) - do not edit
src/api/client.ts     ApiClient: the only code that calls the backend; typed requests/responses, ApiError
src/ui/render.ts      rendering of API responses (textContent only, never innerHTML with API data)
src/main.ts           developer console page: profile text -> skills / occupations / readiness
src/styles.css        styles
tests/                Vitest + jsdom tests for the client and rendering
vite.config.ts        dev server (port 5173) and the /v1, /health proxy to the backend
```
The current page is a developer console that exercises every endpoint end to end; product
screens are built on `ApiClient` and the generated types.

```bash
npm install
npm run dev          # http://localhost:5173; start the backend too: python -m qoyn_backend
npm test             # unit/UI tests
npm run typecheck
npm run build        # -> dist/
npm run gen:api      # after packages/shared changes; commit src/api/schema.d.ts
```
Configuration: `QOYN_API_URL` (dev proxy target, default `http://127.0.0.1:8000`) and
`VITE_API_BASE_URL` (build-time API origin; empty = same origin). API reference:
[docs/API_CONTRACTS.md](../../docs/API_CONTRACTS.md).
