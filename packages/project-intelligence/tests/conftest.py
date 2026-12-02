import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).parent))
from pi_testkit import make_toy_engine  # noqa: E402


@pytest.fixture
def toy_engine():
    return make_toy_engine()
