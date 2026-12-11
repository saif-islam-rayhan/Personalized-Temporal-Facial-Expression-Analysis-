"""CLI entry: python -m src.run --video ..."""

from __future__ import annotations

import argparse
from pathlib import Path

from src.io_utils import deep_update, load_config, load_config_with_overlay
from src.pipeline import run_pipeline


def build_parser() -> argparse.ArgumentParser:
    p = argparse.ArgumentParser(description="PTFEA — Personalized Temporal Facial Expression Analysis")
    p.add_argument("--video", required=True, help="Path to input video")
    p.add_argument("--config", default="configs/default.yaml", help="Base YAML config path")
    p.add_argument("--overlay", default=None, help="Optional YAML overlay (ablation)")
    p.add_argument("--outdir", default="experiments/runs", help="Output directory")
    p.add_argument("--subject-id", default=None)
    p.add_argument("--clip-id", default=None)
    p.add_argument("--baseline-start", type=float, default=None, help="Manual baseline start (s)")
    p.add_argument("--baseline-end", type=float, default=None, help="Manual baseline end (s)")
    p.add_argument(
        "--baseline-mode",
        choices=["personal", "global_clip", "global_prior"],
        default=None,
        help="Override baseline.mode",
    )
    p.add_argument(
        "--smooth",
        choices=["moving_average", "median"],
        default=None,
        help="Override deviation.smooth.method",
    )
    p.add_argument("--global-prior", default=None, help="Path for baseline.global_prior_path")
    return p


def main(argv: list[str] | None = None) -> int:
    args = build_parser().parse_args(argv)
    config = load_config_with_overlay(args.config, args.overlay)

    cli_over: dict = {}
    if args.baseline_mode:
        cli_over.setdefault("baseline", {})["mode"] = args.baseline_mode
    if args.global_prior:
        cli_over.setdefault("baseline", {})["global_prior_path"] = args.global_prior
        cli_over.setdefault("baseline", {})["mode"] = "global_prior"
    if args.smooth:
        cli_over.setdefault("deviation", {}).setdefault("smooth", {})["method"] = args.smooth
    if cli_over:
        config = deep_update(config, cli_over)

    override = None
    if args.baseline_start is not None and args.baseline_end is not None:
        override = (args.baseline_start, args.baseline_end)

    outdir = Path(args.outdir)
    result = run_pipeline(
        video_path=args.video,
        config=config,
        baseline_override=override,
        output_dir=outdir,
        subject_id=args.subject_id,
        clip_id=args.clip_id,
    )
    stab = f"/{result.stability_tag}" if result.stability_tag else ""
    print(
        f"class={result.clip_class}{stab}  mode={result.baseline_mode}  "
        f"tau={result.tau:.4f}  K={result.aggregates['K']}"
    )
    if result.warnings:
        for w in result.warnings:
            print(f"warning: {w}")
    print(f"wrote outputs under: {outdir.resolve()}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
