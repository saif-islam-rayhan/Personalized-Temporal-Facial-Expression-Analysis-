#!/usr/bin/env python3
"""Build real-face Transient / Persistent / Recurrent / BaselineStable clips from CREMA-D.

CREMA-D (Cao et al., IEEE TAC 2014; github.com/CheyneyComputerScience/CREMA-D, ODbL)
has 91 actors speaking 12 sentences in 6 emotions. File: {actor}_{sentence}_{EMO}_{level}.flv
(480x360, 30 fps, ~2-3 s per take).

Takes of the SAME actor are concatenated, so the leading neutral block is a valid
personal baseline:

  baseline   = Neutral x3                              (~7 s, calibration window)
  Transient  = baseline + E(1.4 s) + Neutral x2
  Persistent = baseline + E take x3                    (changed until the end)
  Recurrent  = baseline + E(1.4 s) + Neutral + E(1.4 s) + Neutral
  Stable     = baseline + Neutral x2                   (negative control)

Disclosure: acted, concatenated takes - a controlled real-face benchmark, not spontaneous
behaviour.

Download (12 actors, ~190 MB):
  see scripts/download_cremad.sh
Build:
  python scripts/build_cremad_tpr.py --src data/raw/cremad/flv --out data/raw/cremad_tpr
"""

from __future__ import annotations

import argparse
import json
import subprocess
import tempfile
from collections import defaultdict
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
EMO = {"HAP": "happy", "ANG": "angry", "DIS": "disgust", "SAD": "sad", "FEA": "fearful"}
FPS = 15
SHORT = 1.4   # seconds of emotion in a transient / recurrent burst
ONSET = 0.35  # skip the first frames of an emotional take (mouth still closed)


def duration(path: Path) -> float:
    out = subprocess.run(["ffprobe", "-v", "error", "-show_entries", "format=duration", "-of", "csv=p=0", str(path)],
                         capture_output=True, text=True, check=True)
    return float(out.stdout.strip())


def cut(src: Path, dst: Path, start: float = 0.0, dur: float | None = None) -> float:
    # output-side seek: input-side -ss breaks the VP6 decoder on CREMA-D .flv files
    cmd = ["ffmpeg", "-v", "error", "-y", "-i", str(src), "-ss", f"{start:.3f}"]
    if dur is not None:
        cmd += ["-t", f"{dur:.3f}"]
    cmd += ["-an", "-vf", f"fps={FPS},scale=480:360", "-c:v", "libx264", "-preset", "veryfast", "-crf", "20",
            "-pix_fmt", "yuv420p", str(dst)]
    subprocess.run(cmd, check=True)
    return duration(dst)


def concat(parts: list[Path], dst: Path) -> None:
    lst = dst.with_suffix(".txt")
    lst.write_text("".join(f"file '{p.resolve()}'\n" for p in parts))
    subprocess.run(["ffmpeg", "-v", "error", "-y", "-f", "concat", "-safe", "0", "-i", str(lst), "-c", "copy", str(dst)],
                   check=True)
    lst.unlink()


def index(src: Path) -> dict[str, dict[str, list[Path]]]:
    """actor -> emotion code -> sorted takes (only unspecified-intensity XX takes)."""
    idx: dict[str, dict[str, list[Path]]] = defaultdict(lambda: defaultdict(list))
    for f in sorted(src.glob("*.flv")):
        parts = f.stem.split("_")
        if len(parts) == 4 and parts[3] == "XX" and f.stat().st_size > 10_000:
            idx[parts[0]][parts[2]].append(f)
    return idx


def build_actor(actor: str, takes: dict[str, list[Path]], out: Path, emotions: list[str]) -> list[dict]:
    neu = takes.get("NEU", [])
    if len(neu) < 6:
        print(f"skip actor {actor}: {len(neu)} neutral takes")
        return []
    clips = []
    adir = out / f"actor_{actor}"
    adir.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(dir=out) as td:
        tmp = Path(td)
        n = [tmp / f"n{i}.mp4" for i in range(6)]
        n_len = [cut(neu[i], n[i]) for i in range(6)]
        base, base_len = n[:3], sum(n_len[:3])
        recipes: dict[tuple[str, str], list[Path]] = {("BaselineStable", "neutral"): [*base, n[3], n[4]]}

        for code in emotions:
            E = takes.get(code, [])
            if len(E) < 3:
                continue
            name = EMO[code]
            b1, b2 = tmp / f"{code}_b1.mp4", tmp / f"{code}_b2.mp4"
            cut(E[0], b1, ONSET, SHORT)
            cut(E[1], b2, ONSET, SHORT)
            holds = []
            for i in range(3):
                h = tmp / f"{code}_h{i}.mp4"
                cut(E[i], h, ONSET, max(0.8, duration(E[i]) - ONSET - 0.1))
                holds.append(h)
            recipes[("Transient", name)] = [*base, b1, n[3], n[4]]
            recipes[("Persistent", name)] = [*base, *holds]
            recipes[("Recurrent", name)] = [*base, b1, n[3], b2, n[5]]

        for (label, name), parts in recipes.items():
            dst = adir / f"{label.lower()}_{name}.mp4"
            concat(parts, dst)
            clips.append({
                "actor": actor,
                "emotion": None if label == "BaselineStable" else name,
                "expect": label,
                "path": str(dst.relative_to(ROOT)),
                "duration_s": round(duration(dst), 2),
                "calibration_seconds": round(base_len - 0.2, 2),
            })
    print(f"actor {actor}: {len(clips)} clips", flush=True)
    return clips


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--src", default=str(ROOT / "data/raw/cremad/flv"))
    ap.add_argument("--out", default=str(ROOT / "data/raw/cremad_tpr"))
    ap.add_argument("--emotions", default="HAP,ANG,DIS", help="CREMA-D codes: HAP,ANG,DIS,SAD,FEA")
    args = ap.parse_args()

    out = Path(args.out)
    out.mkdir(parents=True, exist_ok=True)
    emotions = [e.strip().upper() for e in args.emotions.split(",") if e.strip()]
    clips: list[dict] = []
    for actor, takes in sorted(index(Path(args.src)).items()):
        clips += build_actor(actor, takes, out, emotions)
    manifest = {
        "dataset": "CREMA-D (Cao et al. 2014, ODbL) VideoFlash takes",
        "construction": "same-actor concatenation; leading 3 neutral takes = personal baseline",
        "fps": FPS,
        "clips": clips,
    }
    (out / "manifest.json").write_text(json.dumps(manifest, indent=2))
    print(f"{len(clips)} clips -> {out / 'manifest.json'}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
