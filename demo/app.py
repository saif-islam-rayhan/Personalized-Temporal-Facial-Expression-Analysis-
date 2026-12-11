#!/usr/bin/env python3
"""Gradio demo for PTFEA (Phase 9)."""

from __future__ import annotations

import tempfile
from pathlib import Path

import gradio as gr

from src.io_utils import deep_update, load_config, load_config_with_overlay
from src.pipeline import run_pipeline

ROOT = Path(__file__).resolve().parents[1]
DEFAULT_CFG = ROOT / "configs" / "default.yaml"
FER_OVERLAY = ROOT / "configs" / "fer_embedding.yaml"


def analyze(
    video_path: str,
    baseline_seconds: float,
    baseline_mode: str,
    smooth: str,
    feature_backend: str,
):
    if not video_path:
        return "Please upload a video.", None, "{}"

    if feature_backend.startswith("FER"):
        cfg = load_config_with_overlay(DEFAULT_CFG, FER_OVERLAY)
    else:
        cfg = load_config(DEFAULT_CFG)

    cfg = deep_update(
        cfg,
        {
            "baseline": {
                "mode": baseline_mode,
                "calibration_seconds": float(baseline_seconds),
            },
            "deviation": {"smooth": {"method": smooth}},
        },
    )

    outdir = Path(tempfile.mkdtemp(prefix="ptfea_demo_"))
    try:
        result = run_pipeline(
            video_path=video_path,
            config=cfg,
            output_dir=outdir,
            clip_id="demo",
        )
    except Exception as e:
        return f"Error: {e}", None, "{}"

    plot = outdir / "demo_timeline.png"
    stab = f" ({result.stability_tag})" if result.stability_tag else ""
    feat = cfg.get("features", {}).get("type", "landmarks")
    summary = (
        f"**Class:** {result.clip_class}{stab}\n\n"
        f"**Features:** {feat}\n\n"
        f"**Baseline mode:** {result.baseline_mode}\n\n"
        f"**tau:** {result.tau:.4f}\n\n"
        f"**Segments (K):** {result.aggregates['K']}\n\n"
        f"**D_max:** {result.aggregates['D_max']:.2f}s\n\n"
    )
    if result.warnings:
        summary += "**Warnings:**\n" + "\n".join(f"- {w}" for w in result.warnings)

    import json

    return summary, (str(plot) if plot.is_file() else None), json.dumps(result.to_json_dict(), indent=2)


def build_ui() -> gr.Blocks:
    with gr.Blocks(title="PTFEA Demo") as demo:
        gr.Markdown(
            """
            # PTFEA — Personalized Temporal Facial Expression Analysis
            Upload a **single-face** video. The system builds a **personal baseline**, measures
            baseline-relative deviation (how much / how long / how stable / return), and classifies
            the shift as **Transient / Persistent / Recurrent**.

            Prefer **FER ResNet (fine-tuned)** for expression-aware features
            (ImageNet pretrained → FER-2013 fine-tuned).
            """
        )
        with gr.Row():
            video = gr.Video(label="Face video")
            with gr.Column():
                feature_backend = gr.Dropdown(
                    [
                        "FER ResNet logits (recommended)",
                        "Landmarks geometry",
                    ],
                    value="FER ResNet logits (recommended)",
                    label="Feature backend",
                )
                baseline_seconds = gr.Slider(3, 15, value=8, step=0.5, label="Calibration seconds")
                baseline_mode = gr.Dropdown(
                    ["personal", "global_clip"], value="personal", label="Baseline mode"
                )
                smooth = gr.Dropdown(
                    ["moving_average", "median"], value="moving_average", label="Smoothing"
                )
                btn = gr.Button("Analyze", variant="primary")
        summary = gr.Markdown()
        plot = gr.Image(label="Deviation timeline")
        raw = gr.Code(label="JSON result", language="json")
        btn.click(
            analyze,
            inputs=[video, baseline_seconds, baseline_mode, smooth, feature_backend],
            outputs=[summary, plot, raw],
        )
    return demo


if __name__ == "__main__":
    ui = build_ui()
    ui.launch(server_name="127.0.0.1", server_port=7860)
