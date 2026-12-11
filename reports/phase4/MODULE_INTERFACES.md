# Phase 4 — Module Interfaces

Function signatures planned for Phase 5. Types shown in Python-ish form.

---

## `io_utils`

```python
load_config(path: str) -> dict
load_video(path: str) -> tuple[list[np.ndarray], float]  # BGR frames, fps
ensure_dir(path: str) -> None
```

## `face`

```python
class FaceTracker:
    def __init__(self, config: dict): ...
    def process(self, frames: list[np.ndarray]) -> FaceTrackResult

# FaceTrackResult: crops (T,H,W,C) or None, valid (T,), bboxes optional
```

## `features`

```python
class FeatureExtractor(Protocol):
    def fit_or_load(self) -> None: ...
    def transform(self, crops, valid) -> np.ndarray  # (T,D), NaN rows if invalid

def build_extractor(feature_type: str, config: dict) -> FeatureExtractor
# types: "landmarks" | "embedding" | "emotion_logits" | "au"
```

## `baseline`

```python
fit_baseline(X, valid, fps, config, override_interval=None) -> BaselineModel
# BaselineModel: mu, sigma, indices, start_s, end_s, warnings
```

## `deviation`

```python
compute_deviation(X, valid, baseline, config) -> DeviationSeries
# includes smooth, tau, elevated
```

## `segment`

```python
build_segments(deviation: DeviationSeries, fps: float, config: dict) -> list[Segment]
check_return(d, end_frame, tau, fps, config) -> bool
```

## `classify`

```python
classify_tpr(segments: list[Segment], end_elevated: bool, config: dict) -> str
```

## `visualize`

```python
plot_timeline(d, tau, segments, class_label, out_path) -> None
write_result_json(result: AnalysisResult, out_path) -> None
write_segments_csv(segments, out_path) -> None
```

## `pipeline`

```python
run_pipeline(
    video_path: str,
    config: dict,
    baseline_override: tuple[float, float] | None = None,
    output_dir: str | None = None,
) -> AnalysisResult
```

## `run` (CLI)

```text
python -m src.run --video VIDEO [--config CONFIG] [--outdir DIR]
                 [--baseline-start SEC --baseline-end SEC]
                 [--subject-id ID]
```
