# Phase 4 — Tech Stack (Locked for MVP)

## Core

| Layer | Choice | Why |
|-------|--------|-----|
| Language | Python 3.10+ | Research + CV ecosystem |
| Arrays | NumPy | Deviation / stats |
| Tables | Pandas | Segment tables, eval later |
| Video/Image | OpenCV (`cv2`) | IO + crop |
| Config | PyYAML | `configs/default.yaml` |
| Plots | Matplotlib | Timeline figures |
| Packaging | plain `src/` package + `requirements.txt` | Simple for thesis |

## Face

| Choice | Role |
|--------|------|
| **MediaPipe Face Mesh / Face Detection** (default) | Easy install, CPU OK, landmarks for align/crop |
| InsightFace (optional later) | Stronger detection if MediaPipe fails |

v1 align: detect bbox → square crop → resize (e.g. 224×224). Optional landmark similarity transform later.

## Features (priority order for implementation)

1. **MVP default:** pretrained FER embedding or emotion logits  
   - Candidate: lightweight torchvision/timm CNN **or** a small FER ONNX/torch hub model  
   - Fallback if model heavy: **landmark geometric features** (distances/angles) from MediaPipe — enough to prove pipeline
2. **Preferred scientific path:** AU intensity vector (OpenFace if installable, or DISFA GT AUs for offline experiments)
3. Emotion hard-label sequence — only for ablation, not primary \(d_t\)

**Locked MVP feature flag:** `features.type: embedding` with a **LandmarkGeometry** fallback backend named `landmarks` if deep model not ready on day 1.

## Analysis / classify

- SciPy optional (percentile already in NumPy)
- Rule classifier in pure Python/NumPy
- sklearn later for Phase 7 ML

## Demo (Phase 9)

- Gradio (simpler upload UI) **preferred** over Streamlit for single-file demo

## Testing

- `pytest` for synthetic deviation → class unit tests (Phase 5+)

## Explicit non-choices (v1)

- Do not require MATLAB OpenFace GUI as hard dependency for first runnable demo
- Do not require Docker for MVP
- Do not use JavaScript frontend yet

## Dependency list (see `requirements.txt`)

```text
numpy
opencv-python
pyyaml
matplotlib
mediapipe
pandas
pytest
# optional later:
# torch
# gradio
# scikit-learn
```
