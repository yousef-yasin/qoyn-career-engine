"""Regenerate the OpenAPI contract consumed by frontend developers.

    python apps/backend/scripts/export_openapi.py   -> packages/shared/schemas/openapi.json

Does not load the AI engine (the app builds it lazily on the first request).
"""
import json
from pathlib import Path

from qoyn_backend.app import create_app

OUT = Path(__file__).resolve().parents[3] / "packages" / "shared" / "schemas" / "openapi.json"


def main() -> None:
    OUT.parent.mkdir(parents=True, exist_ok=True)
    OUT.write_text(json.dumps(create_app().openapi(), indent=2, sort_keys=True, ensure_ascii=False) + "\n", "utf-8")
    print("->", OUT)


if __name__ == "__main__":
    main()
