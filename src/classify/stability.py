"""Secondary stability tag for the dominant elevated segment."""

from __future__ import annotations

from typing import Any

from src.types import Segment


def stability_tag(segments: list[Segment], config: dict[str, Any]) -> str | None:
    stab_cfg = config.get("stability_tag", {})
    if not bool(stab_cfg.get("enabled", True)):
        return None
    if not segments:
        return None
    # Dominant = longest segment
    dom = max(segments, key=lambda s: s.duration_s)
    thr = float(stab_cfg.get("stable_std_max", 0.75))
    return "Stable" if dom.stability_std < thr else "Unstable"
