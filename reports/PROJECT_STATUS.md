# PTFEA — Full Project Status

**Location:** `/home/md-rayhan/ptfea`  
**Status:** Research idea implemented end-to-end — pretrained → public data → fine-tune → personal baseline → T/P/R

## Delivery checklist (user idea)

| Requirement | Status |
|-------------|:------:|
| Pretrained backbone (ImageNet ResNet18) | ✅ |
| Public dataset (FER-2013) | ✅ |
| Fine-tune on FER-2013 | ✅ `models/fer/resnet18_fer2013.pt` |
| Personal baseline from normal/neutral window | ✅ |
| Deviation magnitude / duration / stability / return | ✅ |
| Classify Transient / Persistent / Recurrent | ✅ |
| Personal baseline beats global_clip (ablation) | ✅ |
| Demo UI (Gradio) | ✅ `demo/app.py` |

## Phase map

| Phase | Status | Key output |
|------:|:------:|------------|
| 0–3 | Done | Brief, related work, definitions, dataset strategy |
| 4–6 | Done | Architecture, MVP, hardening/ablation |
| 7 | Done | RF classifier + rules vs ML |
| 8 | Done | Metrics + `RESULTS.md` |
| 9 | Done | Gradio demo (landmarks + FER backend) |
| 10 | Done | Thesis/slides/defense outlines |
| FER path | Done | Fine-tune + FER T/P/R videos + E2E accuracy 1.0 |
| FER v2 | Done (Dec 8) | Test acc 0.676 (was 0.518), promoted to `models/fer/resnet18_fer2013.pt` |
| Real-face benchmark | Done (Dec 9) | CREMA-D 120 clips: rules 0.542 → talking-face config 0.675 (FER) / 0.733 (landmarks); global baseline 0.283 |
| Learned T/P/R head | Done (Dec 9) | ExtraTrees on FER + landmarks, leave-one-actor-out 0.775 acc / 0.753 F1 → `models/real_tpr_head.joblib` |
| FER v3 domain adaptation | Done (Dec 9) | v2 fine-tuned on FER-2013 + 58k CREMA-D video crops (actors 1013-1079, 1001-1012 excluded). Held-out-actor frame acc 0.291 → 0.565, FER-2013 test kept (0.674). Learned head 0.775 → 0.942 (LogReg, FER only). Checkpoint `models/fer/resnet18_fer_v3.pt`, head `models/real_tpr_head_v3.joblib`; not yet the default model |
| Memory fix | Done (Dec 9) | `src/resources.py`: worker count from free RAM + fresh workers per batch (old 6-worker run was OOM-killed) |
| Web UI v2 | Done (Dec 9) | 3D landing hero + card replays, 3D login, admin dashboard / analyses / compare / experiments / users / activity / settings |

## Still open

- `models/real_tpr_head.joblib` is trained but not yet used by `src/pipeline.py`; the web analyzer still uses the rules.
- Thesis/slides text (reports/phase10) does not yet include the real-face numbers above.

## One-command full run

```bash
bash scripts/run_full_project.sh
```

## Demo

```bash
PYTHONPATH=. python demo/app.py
```
