# Phase 4 — System Architecture

**Project:** PTFEA  
**Goal:** Lock modules, data contracts, and tech choices so Phase 5 MVP implements without redesign.

---

## 1. Design principles

1. **Pipeline, not monolith** — each stage is a pure-ish function/module with typed inputs/outputs.
2. **Config-driven** — thresholds live in YAML (`configs/default.yaml`), not scattered magic numbers.
3. **Rules first** — v1 classifier is deterministic (Phase 2 tree); ML is a later swap-in.
4. **Annotation-compatible** — pipeline JSON output mirrors annotation schema fields where possible.
5. **Single-face v1** — multi-face deferred.

---

## 2. Context diagram

```text
┌────────────┐     ┌──────────────────────────────────────────┐     ┌─────────────┐
│ Video file │────▶│              PTFEA Pipeline              │────▶│ JSON report │
│ Annotation │────▶│  face → features → baseline → deviation  │────▶│ Timeline plot│
│ (optional) │     │  → segment → classify → visualize        │────▶│ CLI / Demo UI│
└────────────┘     └──────────────────────────────────────────┘     └─────────────┘
                              │
                              ▼
                     configs/default.yaml
```

---

## 3. Pipeline stages

```text
[1] IO          load video, fps, optional annotation baseline override
[2] Face        detect → align/crop → validity mask
[3] Features    AU | embedding | landmarks | emotion_logits  → X[t]
[4] Baseline    μ, σ from calibration window + quality warn
[5] Deviation   d_t, smooth, τ_i, elevate flags e_t
[6] Segment     runs → min-duration → merge → segment features + return
[7] Classify    Transient | Persistent | Recurrent | BaselineStable
[8] Visualize   timeline plot + JSON/CSV export
```

Orchestrator: `src/pipeline.py` (`run_pipeline`).

---

## 4. Module map

| Package | Responsibility | Phase 2 mapping |
|---------|----------------|-----------------|
| `src/face/` | detection, alignment, valid mask | DetectAndAlign |
| `src/features/` | feature backends | ExtractFeatures |
| `src/baseline/` | μ, σ, quality check | MeanStd / Warn |
| `src/deviation/` | d_t, smooth, τ, e_t | Deviation + threshold |
| `src/segment/` | segments + return + metrics | ContiguousRuns / feats |
| `src/classify/` | T/P/R rules (+ future ML) | ClassifyTPR |
| `src/visualize/` | plots, JSON writer | Output |
| `src/io_utils/` | video IO, config load, paths | LoadVideo / YAML |
| `src/pipeline.py` | wire all stages | PTFEA_Analyze |

---

## 5. Internal data contracts

### FrameFeatures
```text
FrameFeatures:
  fps: float
  n_frames: int
  X: float array (T, D) or object with NaNs for invalid
  valid: bool array (T,)
  feature_type: str
  meta: dict  # detector scores, bbox optional
```

### BaselineModel
```text
BaselineModel:
  mu: (D,)
  sigma: (D,)
  frame_indices: list[int]
  start_s, end_s: float
  quality_warnings: list[str]
```

### DeviationSeries
```text
DeviationSeries:
  d: (T,) float with NaN invalid
  d_smooth: (T,)
  tau: float
  elevated: (T,) bool
```

### Segment
```text
Segment:
  start_frame, end_frame: int
  start_s, end_s: float
  duration_s, peak, mean, stability_std: float
  returned_to_baseline: bool
```

### AnalysisResult
```text
AnalysisResult:
  clip_id, video_path, subject_id?
  class: Transient|Persistent|Recurrent|BaselineStable
  baseline: BaselineModel summary
  deviation: DeviationSeries summary + path to full series optional
  segments: list[Segment]
  aggregates: {K, D_max, M_peak, N_return, end_elevated}
  params: dict (resolved config)
  warnings: list[str]
```

JSON export must be close to Phase 2 output schema and Phase 3 annotation fields for easy eval.

---

## 6. Control flow (sequence)

```mermaid
sequenceDiagram
  participant CLI
  participant Pipe as pipeline
  participant Face
  participant Feat as features
  participant Base as baseline
  participant Dev as deviation
  participant Seg as segment
  participant Clf as classify
  participant Viz as visualize

  CLI->>Pipe: run(video, config)
  Pipe->>Face: track(frames)
  Face-->>Pipe: crops + valid
  Pipe->>Feat: extract(crops)
  Feat-->>Pipe: X
  Pipe->>Base: fit(X, calib)
  Base-->>Pipe: mu, sigma
  Pipe->>Dev: score(X, mu, sigma)
  Dev-->>Pipe: d, tau, e
  Pipe->>Seg: build(d, e, tau)
  Seg-->>Pipe: segments
  Pipe->>Clf: predict(segments)
  Clf-->>Pipe: class
  Pipe->>Viz: export(result)
  Pipe-->>CLI: AnalysisResult
```

---

## 7. Extension points

| Hook | v1 | Later |
|------|----|-------|
| Feature backend | embedding (lightweight) | AU (OpenFace/DISFA labels), logits |
| Classifier | rules | RF / MLP / TCN |
| Face engine | MediaPipe | InsightFace / RetinaFace |
| UI | CLI | Gradio/Streamlit (`demo/`) |
| Baseline | leading window | annotation override / auto-neutral detect |

---

## 8. Non-functional requirements (v1)

- Offline CPU-capable MVP (GPU optional)
- Deterministic given same video + config + backend weights
- One command: `python -m src.run --video path --config configs/default.yaml`
- Fail soft: missing face stretches → NaNs + warnings, not hard crash unless no faces at all

---

## 9. Out of scope for architecture v1

- Real-time streaming service
- Multi-person association
- Cloud training cluster
- Mobile app
