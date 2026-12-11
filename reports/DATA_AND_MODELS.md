# PTFEA — Dataset + Model

## Public dataset (used)

| Dataset | Role | Status |
|---------|------|--------|
| **FER-2013** | Fine-tune expression backbone + build Neutral→Happy T/P/R clips | ✅ downloaded + used |
| DISFA / RAVDESS / CREMA-D / BP4D / Aff-Wild2 / CK+ | Optional future video corpora | ❌ access/download pending |

Download:

```bash
bash scripts/download_fer2013.sh
```

Local path: `data/raw/fer2013/train.csv.zip`

### Temporal clips from FER-2013

```bash
PYTHONPATH=. python scripts/build_fer_tpr_videos.py
```

Writes `data/raw/fer_tpr/{fer_transient,fer_persistent,fer_recurrent}.mp4`  
(Neutral baseline window → Happy elevate windows).

---

## Models

### 1) MediaPipe FaceLandmarker — pretrained only
- `models/face_landmarker.task`
- Used when `face.mode: landmarker` (real webcam / portrait videos)

### 2) ResNet18 FER — ImageNet pretrained → FER-2013 fine-tuned ✅
- Backbone: `torchvision.models.resnet18` (`IMAGENET1K_V1`)
- Fine-tune dataset: **public FER-2013**
- Checkpoint: `models/fer/resnet18_fer2013.pt`
- Metrics: `experiments/fer_finetune/metrics.json`
- PTFEA feature modes: `emotion_logits` (recommended) or `embedding`
- Overlay: `configs/fer_embedding.yaml` (`face.mode: direct_crop` for FER clips)

### 3) Landmark geometry — handcrafted default
- `features.type: landmarks` in `configs/default.yaml`

### 4) Clip RandomForest — synthetic T/P/R segment features
- `models/clip_rf.joblib`

---

## Fine-tune + PTFEA commands

```bash
cd /home/md-rayhan/ptfea
source .venv/bin/activate
export PYTHONPATH=.

# 1) Pretrained ImageNet ResNet18 → fine-tune on FER-2013
python -u scripts/finetune_fer_resnet.py --max-rows 12000 --epochs 6

# 2) Build Neutral/Happy temporal videos
python scripts/build_fer_tpr_videos.py

# 3) Personal baseline → Transient/Persistent/Recurrent (FER features)
python scripts/run_fer_embedding_e2e.py

# 4) Analyze one clip
python -m src.run \
  --video data/raw/fer_tpr/fer_transient.mp4 \
  --overlay configs/fer_embedding.yaml \
  --outdir experiments/runs/fer_cli \
  --baseline-mode personal
```

## Pipeline (FER mode)

```text
FER-2013 Neutral/Happy crops (or video frames)
  → Fine-tuned ResNet18 emotion logits
  → Personal baseline (μ, σ) from leading Neutral window
  → Deviation d_t, duration, stability, return-to-baseline
  → Transient | Persistent | Recurrent
```

> FER-2013 labels are emotion classes. The fine-tuned net improves **expression features**;  
> T/P/R comes from the **baseline-relative temporal rules** (our research contribution).
