# Shared API contracts (`packages/shared`)

`qoyn_shared` defines the JSON exchanged between the backend (`apps/backend`) and any frontend:
request/response models in `src/qoyn_shared/contracts.py` (pydantic) and the generated
`schemas/openapi.json`. It depends only on pydantic and contains no business logic.

```bash
pip install -e "packages/shared[dev]"     # from the repo root
cd packages/shared && python -m pytest
python apps/backend/scripts/export_openapi.py   # (repo root) regenerate schemas/openapi.json
```
Human-readable description and change rules: [docs/API_CONTRACTS.md](../../docs/API_CONTRACTS.md).
