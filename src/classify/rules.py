"""Deterministic Transient / Persistent / Recurrent classifier (Phase 2 rules)."""

from __future__ import annotations

from typing import Any

from src.types import Segment


def classify_tpr(
    segments: list[Segment],
    end_elevated: bool,
    config: dict[str, Any],
) -> str:
    tax = config.get("taxonomy", {})
    t_short = float(tax.get("T_short", 1.5))
    t_long = float(tax.get("T_long", 3.0))
    k_rec = int(tax.get("K_rec", 2))

    k = len(segments)
    if k == 0:
        return "BaselineStable"

    n_return = sum(1 for s in segments if s.returned_to_baseline)

    if k >= k_rec and n_return >= 1:
        return "Recurrent"

    if k == 1:
        dur = segments[0].duration_s
        ret = segments[0].returned_to_baseline
        if dur >= t_long and ((not ret) or end_elevated):
            return "Persistent"
        if dur < t_short and ret:
            return "Transient"
        if t_short <= dur < t_long and ret:
            return "Transient"
        if dur >= t_long and ret:
            return "Persistent"
        # short/medium without return → treat as Persistent fragment
        return "Persistent"

    if k >= 2 and n_return == 0:
        return "Persistent"

    return "Recurrent"
