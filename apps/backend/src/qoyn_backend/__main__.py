"""`python -m qoyn_backend` - start the API with Uvicorn (QOYN_API_HOST / QOYN_API_PORT)."""
import os

import uvicorn


def main() -> None:
    uvicorn.run("qoyn_backend.app:app", host=os.environ.get("QOYN_API_HOST", "127.0.0.1"),
                port=int(os.environ.get("QOYN_API_PORT", "8000")))


if __name__ == "__main__":
    main()
