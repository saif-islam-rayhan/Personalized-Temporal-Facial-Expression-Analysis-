"""JSON / CSV / timeline plot exporters."""

from __future__ import annotations

import csv
import json
from pathlib import Path
from typing import Any

import numpy as np

from src.types import AnalysisResult, Segment


def write_result_json(result: AnalysisResult, out_path: str | Path) -> None:
    path = Path(out_path)
    path.parent.mkdir(parents=True, exist_ok=True)
    with path.open("w", encoding="utf-8") as f:
        json.dump(result.to_json_dict(), f, indent=2)


def write_segments_csv(segments: list[Segment] | list[dict[str, Any]], out_path: str | Path) -> None:
    path = Path(out_path)
    path.parent.mkdir(parents=True, exist_ok=True)
    rows = [s.to_dict() if isinstance(s, Segment) else s for s in segments]
    if not rows:
        path.write_text("start_frame,end_frame,duration_s,peak,mean,stability_std,returned_to_baseline\n")
        return
    keys = list(rows[0].keys())
    with path.open("w", encoding="utf-8", newline="") as f:
        w = csv.DictWriter(f, fieldnames=keys)
        w.writeheader()
        w.writerows(rows)


def plot_timeline(
    d_smooth: np.ndarray,
    tau: float,
    segments: list[Segment],
    class_label: str,
    out_path: str | Path,
    fps: float = 30.0,
) -> None:
    import matplotlib.pyplot as plt

    path = Path(out_path)
    path.parent.mkdir(parents=True, exist_ok=True)
    t = np.arange(len(d_smooth)) / float(fps)
    fig, ax = plt.subplots(figsize=(10, 3.5))
    ax.plot(t, d_smooth, label="d_t (smooth)", color="#1f4e79", linewidth=1.5)
    ax.axhline(tau, color="#c0392b", linestyle="--", label=f"tau={tau:.3f}")
    for s in segments:
        ax.axvspan(s.start_s, s.end_s, color="#f1c40f", alpha=0.25)
    ax.set_xlabel("Time (s)")
    ax.set_ylabel("Deviation")
    ax.set_title(f"PTFEA timeline — {class_label}")
    ax.legend(loc="upper right")
    fig.tight_layout()
    fig.savefig(path, dpi=140)
    plt.close(fig)
