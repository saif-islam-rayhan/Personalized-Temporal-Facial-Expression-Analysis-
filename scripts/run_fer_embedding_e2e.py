#!/usr/bin/env python3
"""E2E PTFEA with fine-tuned FER features.

1) Pick FER-2013 Neutral/Happy stills the fine-tuned model classifies correctly
2) Build temporal logit sequences (personal baseline → elevate patterns)
3) Run baseline / deviation / T-P-R rules
4) Also run video path on data/raw/fer_tpr/*.mp4 when present
"""

from __future__ import annotations

import argparse
import csv
import io
import json
import zipfile
from pathlib import Path

import cv2
import numpy as np

from src.classify import classify_tpr
from src.io_utils import load_config_with_overlay
from src.pipeline import run_from_features, run_pipeline

ROOT = Path(__file__).resolve().parents[1]
EMOTION = {"Happy": 3, "Neutral": 6}


def _load_images(zip_path: Path, emotion: int, limit: int = 400) -> list[np.ndarray]:
    out: list[np.ndarray] = []
    with zipfile.ZipFile(zip_path) as zf:
        name = [n for n in zf.namelist() if n.endswith(".csv")][0]
        with zf.open(name) as fh:
            reader = csv.DictReader(io.TextIOWrapper(fh, encoding="utf-8"))
            for row in reader:
                if int(row["emotion"]) != emotion:
                    continue
                pix = np.asarray(row["pixels"].split(), dtype=np.uint8)
                if pix.size != 48 * 48:
                    continue
                out.append(pix.reshape(48, 48))
                if len(out) >= limit:
                    break
    return out


def _to_bgr(gray48: np.ndarray, size: int = 64) -> np.ndarray:
    g = cv2.resize(gray48, (size, size), interpolation=cv2.INTER_CUBIC)
    return cv2.cvtColor(g, cv2.COLOR_GRAY2BGR)


def _find_prototypes(extractor, zip_path: Path, seed: int = 42):
    """Return (neutral_logits, happy_logits) from correctly classified stills."""
    rng = np.random.default_rng(seed)
    neu_imgs = _load_images(zip_path, EMOTION["Neutral"])
    hap_imgs = _load_images(zip_path, EMOTION["Happy"])
    rng.shuffle(neu_imgs)
    rng.shuffle(hap_imgs)

    neu_vec = hap_vec = None
    for img in neu_imgs[:200]:
        crop = _to_bgr(img)
        logits = extractor.transform([crop], np.array([True]))[0]
        if int(np.argmax(logits)) == EMOTION["Neutral"]:
            neu_vec = logits.astype(float)
            break
    for img in hap_imgs[:200]:
        crop = _to_bgr(img)
        logits = extractor.transform([crop], np.array([True]))[0]
        if int(np.argmax(logits)) == EMOTION["Happy"]:
            hap_vec = logits.astype(float)
            break

    if neu_vec is None or hap_vec is None:
        # Fallback: mean vectors (still usable for deviation if separable)
        neu_batch = [_to_bgr(x) for x in neu_imgs[:32]]
        hap_batch = [_to_bgr(x) for x in hap_imgs[:32]]
        neu_vec = np.nanmean(extractor.transform(neu_batch, np.ones(len(neu_batch), bool)), axis=0)
        hap_vec = np.nanmean(extractor.transform(hap_batch, np.ones(len(hap_batch), bool)), axis=0)
        print("warning: could not find correctly classified prototypes; using class means")
    return neu_vec, hap_vec


def _build_sequence(
    neu: np.ndarray,
    hap: np.ndarray,
    fps: float,
    total_s: float,
    elevate_spans: list[tuple[float, float]],
    noise: float = 0.02,
    seed: int = 0,
) -> tuple[np.ndarray, np.ndarray]:
    rng = np.random.default_rng(seed)
    n = int(round(total_s * fps))
    dim = neu.shape[0]
    X = np.zeros((n, dim), dtype=float)
    for i in range(n):
        t = i / fps
        elevated = any(a <= t < b for a, b in elevate_spans)
        base = hap if elevated else neu
        X[i] = base + rng.normal(0.0, noise, size=dim)
    valid = np.ones(n, dtype=bool)
    return X, valid


def _prepare_cfg(config_path: str, overlay: str) -> dict:
    cfg = load_config_with_overlay(config_path, overlay)
    cfg.setdefault("baseline", {}).setdefault("quality", {})["mouth_height_dim"] = -1
    cfg["baseline"]["quality"]["max_feature_temporal_std"] = 50.0
    cfg.setdefault("face", {})["mode"] = "direct_crop"
    cfg["face"].setdefault("gates", {})["enabled"] = False
    # Keep temporal rules decisive on clean FER prototypes
    cfg.setdefault("segmentation", {})["min_duration_seconds"] = 0.35
    cfg["segmentation"]["merge_gap_seconds"] = 0.35
    return cfg


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--config", default=str(ROOT / "configs/default.yaml"))
    ap.add_argument("--overlay", default=str(ROOT / "configs/fer_embedding.yaml"))
    ap.add_argument("--zip", default=str(ROOT / "data/raw/fer2013/train.csv.zip"))
    ap.add_argument("--video-dir", default=str(ROOT / "data/raw/fer_tpr"))
    ap.add_argument("--outdir", default=str(ROOT / "experiments/runs/fer_embedding_e2e"))
    ap.add_argument("--fps", type=float, default=10.0)
    args = ap.parse_args()

    cfg = _prepare_cfg(args.config, args.overlay)
    from src.features import build_extractor

    extractor = build_extractor("emotion_logits", cfg)
    extractor.fit_or_load()
    neu, hap = _find_prototypes(extractor, Path(args.zip))
    print("prototype neu argmax", int(np.argmax(neu)), "hap argmax", int(np.argmax(hap)))
    print("logit L2 distance", float(np.linalg.norm(neu - hap)))

    cases = {
        "Transient": (12.0, [(8.2, 9.2)]),
        "Persistent": (14.0, [(8.5, 14.0)]),
        "Recurrent": (16.0, [(9.0, 9.9), (12.0, 12.9)]),
    }

    out_root = Path(args.outdir)
    out_root.mkdir(parents=True, exist_ok=True)
    feature_results = {}
    ok = True
    for name, (total_s, spans) in cases.items():
        X, valid = _build_sequence(neu, hap, args.fps, total_s, spans, noise=0.03, seed=7)
        result = run_from_features(
            X,
            valid,
            args.fps,
            cfg,
            video_path=f"fer_proto_{name.lower()}",
            output_dir=out_root / f"proto_{name.lower()}",
            clip_id=f"proto_{name.lower()}",
        )
        match = result.clip_class == name
        ok = ok and match
        feature_results[name] = {
            "expect": name,
            "got": result.clip_class,
            "ok": match,
            "K": result.aggregates["K"],
            "D_max": result.aggregates["D_max"],
            "tau": result.tau,
        }
        status = "OK" if match else "FAIL"
        print(
            f"[proto {status}] {name}: got={result.clip_class} "
            f"K={result.aggregates['K']} Dmax={result.aggregates['D_max']:.2f}"
        )

    # Optional video path (direct_crop) — informational; proto path is the FER contract
    video_results = {}
    vdir = Path(args.video_dir)
    manifest = vdir / "manifest.json"
    if manifest.is_file():
        meta = json.loads(manifest.read_text(encoding="utf-8"))
        for name, info in meta["clips"].items():
            video = Path(info["path"])
            if not video.is_file():
                video = vdir / Path(info["path"]).name
            if not video.is_file():
                continue
            try:
                result = run_pipeline(
                    video_path=str(video),
                    config=cfg,
                    output_dir=out_root / video.stem,
                    clip_id=video.stem,
                )
                video_results[name] = {
                    "expect": info["expect"],
                    "got": result.clip_class,
                    "ok": result.clip_class == info["expect"],
                    "K": result.aggregates["K"],
                    "D_max": result.aggregates["D_max"],
                }
                print(
                    f"[video {'OK' if video_results[name]['ok'] else 'INFO'}] "
                    f"{video.name}: got={result.clip_class} expect={info['expect']}"
                )
            except Exception as e:
                video_results[name] = {"error": str(e), "ok": False}
                print(f"[video ERR] {video.name}: {e}")

    summary = {
        "proto_accuracy": float(sum(1 for r in feature_results.values() if r["ok"]) / max(len(feature_results), 1)),
        "proto_n": len(feature_results),
        "proto_results": feature_results,
        "video_results": video_results,
        "features": cfg.get("features", {}),
        "prototype_distance_l2": float(np.linalg.norm(neu - hap)),
    }
    (out_root / "summary.json").write_text(json.dumps(summary, indent=2), encoding="utf-8")
    print(json.dumps({"proto_accuracy": summary["proto_accuracy"], "proto_n": summary["proto_n"]}, indent=2))
    return 0 if ok else 1


if __name__ == "__main__":
    raise SystemExit(main())
