# Phase 6 — Hardening & Personalization Quality

## Goals completed

1. Stronger **baseline quality warnings** (valid ratio, variance, mouth aperture, temporal jitter)
2. **Pose / landmark-jitter gates** before feature use
3. **Baseline modes**: `personal` | `global_clip` | `global_prior`
4. **Stability tag** (Stable / Unstable) on dominant segment
5. Ablation overlays + CLI switches
6. Personal vs global ablation on smoke taxonomy cases

---

## New / updated modules

| Path | Role |
|------|------|
| `src/baseline/quality.py` | Calibration QC warnings |
| `src/baseline/estimator.py` | Multi-mode baseline + prior I/O |
| `src/face/quality.py` | Yaw/roll/pitch proxy + jump gates |
| `src/classify/stability.py` | Secondary stability tag |
| `configs/ablation_*.yaml` | Overlay configs |
| `scripts/run_ablation_personal_vs_global.py` | Head-to-head ablation |

---

## Config switches

```yaml
baseline.mode: personal | global_clip | global_prior
face.gates.enabled: true
deviation.smooth.method: moving_average | median
```

CLI:

```bash
PYTHONPATH=. python -m src.run --video clip.mp4 \
  --baseline-mode personal \
  --smooth median \
  --overlay configs/ablation_strict_threshold.yaml
```

---

## Ablation result (smoke injection E2E)

From `experiments/ablations/personal_vs_global/summary.csv`:

| Clip | personal | global_clip | global_prior |
|------|----------|-------------|--------------|
| Transient | Transient ✅ | BaselineStable ❌ | Transient ✅ |
| Persistent | Persistent ✅ | Transient ❌ | Persistent ✅ |
| Recurrent | Recurrent ✅ | BaselineStable ❌ | Recurrent ✅ |

**Interpretation:**  
`global_clip` contaminates μ/σ with the expression itself → thresholding collapses.  
`personal` calibration and a **neutral global_prior** both recover the taxonomy.  
This is direct evidence for the project claim that **person-specific (or neutral) baseline** matters for shift typing.

---

## Quality warnings (examples)

- Low valid-frame ratio in calibration window  
- High mean σ relative to |μ|  
- High baseline mouth-height (possible smile in calib)  
- High frame-to-frame feature jump in calib  
- Extreme pose / landmark jitter frame rejects  

---

## How to reproduce

```bash
cd /home/md-rayhan/ptfea
source .venv/bin/activate
PYTHONPATH=. python scripts/make_smoke_videos.py   # if needed
PYTHONPATH=. python scripts/run_ablation_personal_vs_global.py
PYTHONPATH=. pytest -q
```
