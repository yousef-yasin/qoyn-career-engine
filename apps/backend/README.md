# Backend API (`apps/backend`)

`qoyn_backend` is a FastAPI service that exposes the AI engine over HTTP. It is a thin layer:
- `src/qoyn_backend/app.py`: routes, validation, error mapping, CORS
- `src/qoyn_backend/service.py`: `EngineService`, the only code that calls the engine
- contracts come from `packages/shared` (`qoyn_shared`)

```bash
# from the repo root, once (all three local packages in one command):
pip install -e "packages/ai-engine[dev]" -e "packages/shared[dev]" -e "apps/backend[dev]"

python -m qoyn_backend            # http://127.0.0.1:8000, docs at /docs
cd apps/backend && python -m pytest
```
Settings (environment): `QOYN_API_HOST`, `QOYN_API_PORT`, `QOYN_CORS_ORIGINS`, `QOYN_ENGINE_PRELOAD`;
engine settings are listed in the root `.env.example`. Endpoints: [docs/API_CONTRACTS.md](../../docs/API_CONTRACTS.md).

The engine is built on the first request (ESCO data + embedding model; can take a minute and
needs ~3.1 GiB free RAM for e5-base, otherwise it falls back and `/health` reports the linker used).
