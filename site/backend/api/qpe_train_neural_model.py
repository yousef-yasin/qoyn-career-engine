"""
QOYN Potential Engine - optional deep learning trainer.

This script trains a small PyTorch MLP from qpe_snapshots.features_json.
The live PHP endpoint already contains an embedded lightweight MLP inference,
so the website works without running this file. Run this later when you have
many students/snapshots and want to learn better weights from real outcomes.

Install when needed:
  pip install torch pymysql numpy

Run:
  python qpe_train_deep_model.py
"""
from __future__ import annotations
import json
from pathlib import Path
from typing import List, Tuple

import numpy as np

try:
    import torch
    import torch.nn as nn
except Exception as exc:
    raise SystemExit("PyTorch is not installed. Run: pip install torch") from exc

try:
    import pymysql
except Exception as exc:
    raise SystemExit("pymysql is not installed. Run: pip install pymysql") from exc

# Shared, fail-closed settings (ai-service/services/db_config.py): the
# backend .env credentials, never a hardcoded root/empty/utbn_db login.
import sys as _sys
from pathlib import Path as _Path
_sys.path.insert(0, str(_Path(__file__).resolve().parents[1] / "ai-service"))
from services.db_config import mysql_config

DB_CONFIG = {
    **mysql_config(),
    "charset": "utf8mb4",
    "cursorclass": pymysql.cursors.DictCursor,
}

FEATURE_KEYS = [
    "projects", "skills", "velocity", "consistency", "problem_solving",
    "interview", "market", "data_projects", "data_learning", "job_volume", "active_days"
]

class QPEDeepNet(nn.Module):
    def __init__(self, input_dim: int = 11):
        super().__init__()
        self.net = nn.Sequential(
            nn.Linear(input_dim, 16),
            nn.ReLU(),
            nn.Dropout(0.08),
            nn.Linear(16, 8),
            nn.Tanh(),
            nn.Linear(8, 1),
            nn.Sigmoid(),
        )

    def forward(self, x: torch.Tensor) -> torch.Tensor:
        return self.net(x)

def load_dataset() -> Tuple[np.ndarray, np.ndarray]:
    conn = pymysql.connect(**DB_CONFIG)
    try:
        with conn.cursor() as cur:
            cur.execute("SELECT qpe_score, features_json FROM qpe_snapshots WHERE features_json IS NOT NULL")
            rows = cur.fetchall()
    finally:
        conn.close()

    X: List[List[float]] = []
    y: List[float] = []
    for row in rows:
        try:
            data = json.loads(row["features_json"])
            vec = data.get("input_vector")
            if not vec or len(vec) != 11:
                factors = data.get("factors", {})
                raw = data.get("raw", {})
                vec = [
                    factors.get("projects", {}).get("score", 0) / 100,
                    factors.get("skills", {}).get("score", 0) / 100,
                    factors.get("velocity", {}).get("score", 0) / 100,
                    factors.get("consistency", {}).get("score", 0) / 100,
                    factors.get("problem_solving", {}).get("score", 0) / 100,
                    factors.get("interview", {}).get("score", 0) / 100,
                    factors.get("market", {}).get("score", 0) / 100,
                    min(1, (raw.get("phase2_count", 0) + raw.get("phase3_count", 0) + raw.get("code_count", 0)) / 15),
                    min(1, (raw.get("student_performance_count", 0) + raw.get("video_quiz_count", 0) + raw.get("completed_videos", 0)) / 35),
                    min(1, raw.get("job_count", 0) / 10),
                    min(1, raw.get("active_days_30", 0) / 20),
                ]
            X.append([float(v) for v in vec])
            y.append(float(row["qpe_score"]) / 100.0)
        except Exception:
            continue

    if len(X) < 20:
        raise SystemExit(f"Need at least 20 QPE snapshots to train. Found {len(X)}.")
    return np.array(X, dtype=np.float32), np.array(y, dtype=np.float32).reshape(-1, 1)

def main() -> None:
    X, y = load_dataset()
    model = QPEDeepNet(input_dim=X.shape[1])
    opt = torch.optim.Adam(model.parameters(), lr=0.01, weight_decay=1e-4)
    loss_fn = nn.MSELoss()

    X_t = torch.tensor(X)
    y_t = torch.tensor(y)

    for epoch in range(500):
        model.train()
        opt.zero_grad()
        pred = model(X_t)
        loss = loss_fn(pred, y_t)
        loss.backward()
        opt.step()
        if epoch % 100 == 0:
            print(f"epoch={epoch} loss={loss.item():.5f}")

    out_dir = Path(__file__).parent / "qpe_model"
    out_dir.mkdir(exist_ok=True)
    torch.save(model.state_dict(), out_dir / "qpe_deep_model.pt")
    with open(out_dir / "feature_keys.json", "w", encoding="utf-8") as f:
        json.dump(FEATURE_KEYS, f, indent=2)
    print(f"Saved model to {out_dir / 'qpe_deep_model.pt'}")

if __name__ == "__main__":
    main()
