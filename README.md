# PTFEA — Personalized Temporal Facial Expression Analysis

Person-specific **baseline-relative** analysis of facial expression change over time.

> Existing FER answers: *“What emotion is this person showing now?”*  
> PTFEA answers: *“Relative to this person’s own normal face, how much did expression change, how long did it last, how stable was it, did it return to baseline, and was the shift Transient / Persistent / Recurrent?”*

## What this repo does (end-to-end)

1. **Pretrained model:** ImageNet ResNet18  
2. **Public dataset:** FER-2013  
3. **Fine-tune:** ResNet18 → FER-2013 emotion logits/embeddings  
4. **Personal baseline** from leading Neutral/normal window  
5. **Deviation → duration → stability → return-to-baseline**  
6. **Classify:** Transient / Persistent / Recurrent  

Example patterns:

- Normal → Happy → Normal = **Transient**  
- Normal → Happy → Happy… = **Persistent**  
- Normal → Happy → Normal → Happy… = **Recurrent**

## One-command full run

```bash
cd /home/md-rayhan/ptfea
bash scripts/run_full_project.sh
```

This downloads FER-2013 (if needed), fine-tunes ResNet18, builds T/P/R clips, runs FER + landmark E2E, ablation, ML, and evaluation.

## Quick start

```bash
python3 -m venv .venv && source .venv/bin/activate
pip install -r requirements.txt
bash scripts/download_models.sh
bash scripts/download_fer2013.sh
PYTHONPATH=. python -u scripts/finetune_fer_resnet.py --max-rows 12000 --epochs 6
PYTHONPATH=. python scripts/build_fer_tpr_videos.py
PYTHONPATH=. python scripts/run_fer_embedding_e2e.py
PYTHONPATH=. pytest -q
PYTHONPATH=. python demo/app.py   # http://127.0.0.1:7860
```

Analyze with fine-tuned FER features:

```bash
PYTHONPATH=. python -m src.run \
  --video data/raw/fer_tpr/fer_transient.mp4 \
  --overlay configs/fer_embedding.yaml \
  --outdir experiments/runs/fer_cli \
  --baseline-mode personal
```

## Latest verified results

| Experiment | Metric | Value |
|---|---|---:|
| FER fine-tune v2 (ImageNet→FER-2013) | Test acc (flip-TTA) | **0.676** (was 0.518) |
| FER PTFEA proto T/P/R | Accuracy | **1.000** |
| FER PTFEA video T/P/R | Accuracy | **1.000** |
| Landmark smoke T/P/R | Accuracy | **1.000** |
| Personal vs global_clip baseline | Acc | **1.000 vs 0.000** |
| Synthetic rules (N=120) | Acc / Macro-F1 | ~0.95 / ~0.95 |
| Held-out Rules vs ML | Macro-F1 | ~0.92 vs **1.00** |
| **Real faces** (CREMA-D, 120 clips, 12 actors), FER rules, default config | Acc / Macro-F1 | 0.542 / 0.528 |
| Real faces, global baseline (ablation) | Acc / Macro-F1 | 0.283 / 0.203 |
| Real faces, talking-face config (`configs/real_video.yaml`), FER | Acc / Macro-F1 | 0.675 / 0.669 |
| Real faces, talking-face config, landmarks | Acc / Macro-F1 | 0.733 / 0.736 |
| Real faces, learned head (ExtraTrees, FER + landmarks), leave-one-actor-out | Acc / Macro-F1 | 0.775 / 0.753 |
| FER v3 (v2 + CREMA-D video crops, actors 1013-1091): frame acc on held-out actors 1080-1091 | Acc | 0.565 (v2: 0.291) |
| Real faces, learned head on FER v3 features (ExtraTrees, FER + landmarks, same setup as above) | Acc / Macro-F1 | 0.858 / 0.844 |
| Real faces, learned head on FER v3 features (LogReg, FER only), leave-one-actor-out | Acc / Macro-F1 | **0.942 / 0.938** |

Real-face clips are acted CREMA-D takes joined per actor: a controlled benchmark, not spontaneous emotion. The learned-head rows were picked on the same folds, so they are slightly optimistic. FER v3 never saw the 12 benchmark actors, but it did train on other CREMA-D actors (same studio and sentences), so part of the v3 gain is same-dataset adaptation. Details: `experiments/fer_finetune_v3/metrics.json`, `experiments/real_learned_v3/RESULTS.md`. Details: `experiments/real_eval*/RESULTS.md`, `experiments/real_learned/RESULTS.md`.

Details: [reports/DATA_AND_MODELS.md](reports/DATA_AND_MODELS.md), [reports/phase8/RESULTS.md](reports/phase8/RESULTS.md)

## Pipeline

```text
Video / FER crops
  → Face track (or direct face crop)
  → Features (FER logits | landmarks)
  → Personal baseline (μ, σ)
  → Deviation d_t → Segments
  → Magnitude / Duration / Stability / Return
  → Transient | Persistent | Recurrent
```

## Laravel backend (public site + admin + API)

Python engine stays in the repo root. Laravel wraps it: landing, analyze form, admin, REST API.

- **Landing page:** full-screen three.js hero that animates the real pipeline (camera frame → 478-landmark face → emotion logits → personal baseline → live deviation curve → T/P/R verdict). Every step card and class card opens a 3D replay of that step or pattern (`public/js/ptfea-scene.js`, three.js vendored in `public/js/vendor/`).
- **Login:** split layout with the 3D face/baseline scene on the left.
- **Admin panel:**
  - **Dashboard:** KPIs, runs-per-day chart, class distribution, research snapshot, system health and an activity feed.
  - **Analyses:** filters, sort, bulk star/delete and CSV export. Each detail page has an interactive episode timeline, the video, notes, a star and its history.
  - **Compare:** two analyses side by side.
  - **Experiments:** FER training curve, real-face benchmark, confusion matrices and per-actor accuracy.
  - **Users:** add, edit and delete admins.
  - **Activity log.**
  - **Settings:** RAM, disk and engine checks, plus a profile and password form.
  - **Ctrl K search** from any admin page.
  - **Live camera** (`/admin/live`, or the *Live camera* tab on New analysis): the laptop webcam is analyzed in real time. The live view shows the face landmarks, emotion bars, a live deviation curve with τ and the baseline window, and the T/P/R pattern so far. On Stop, *Save & run full analysis* uploads the recording, runs the normal offline pipeline on it, and stores the result as an analysis with `source = camera`.

New columns and tables come from `database/migrations/2026_12_09_210000_add_admin_v2_columns.php` (run `php artisan migrate`).

```bash
cd /home/md-rayhan/ptfea/backend
php artisan migrate --seed
./serve.sh          # web app on :8000 + live camera engine on :8765
```

`serve.sh` runs `php artisan serve` with `php/uploads.ini`, because PHP's default 2 MB upload limit blocks most videos. It also starts the live engine (`scripts/live_server.py`).

How the live engine works:

- It is a FastAPI service bound to 127.0.0.1. The browser sends it about 10 JPEG frames per second.
- Every request needs a token derived from `APP_KEY`.
- Per frame it runs MediaPipe, the FER model and landmark features (about 36 ms on this laptop).
- On the whole session so far it runs the same `run_from_features` as the offline pipeline, so live and offline results match.
- If the engine is not running, the admin page starts it.
- Log: `backend/storage/logs/live-engine.log`.

- Landing: http://127.0.0.1:8000/  
- Analyze: http://127.0.0.1:8000/analyze (default: FER ResNet + personal baseline)  
- Admin: http://127.0.0.1:8000/admin (`admin@ptfea.local` / `password`)  
- API health: http://127.0.0.1:8000/api/health  

```bash
curl -s -X POST http://127.0.0.1:8000/api/analyses \
  -F "video=@data/raw/fer_tpr/fer_transient.mp4" \
  -F "feature_backend=fer" \
  -F "baseline_mode=personal"
```  

## Key docs

- [Project brief](reports/PROJECT_BRIEF.md)
- [Related work & gap](reports/phase1/RELATED_WORK_AND_GAP.md)
- [Formal definitions](reports/phase2/FORMAL_DEFINITIONS.md)
- [Dataset + models](reports/DATA_AND_MODELS.md)
- [Architecture](reports/phase4/SYSTEM_ARCHITECTURE.md)
- [Results](reports/phase8/RESULTS.md)
# Personalized-Temporal-Facial-Expression-Analysis-
