# Phase 4 — Code Folder Structure

```text
ptfea/
  configs/
    default.yaml                 # locked thresholds
  src/
    __init__.py
    types.py                     # shared dataclasses
    io_utils.py                  # video + YAML
    pipeline.py                  # orchestrator
    run.py                       # CLI: python -m src.run
    face/
      tracker.py                 # MediaPipe (Phase 5)
    features/
      base.py                    # factory
      landmarks.py               # Phase 5
      embedding.py               # Phase 5
      au.py                      # DISFA/OpenFace path
    baseline/
      estimator.py               # ✅ implemented
    deviation/
      scorer.py                  # ✅ implemented
    segment/
      builder.py                 # ✅ implemented
    classify/
      rules.py                   # ✅ implemented
    visualize/
      export.py                  # ✅ JSON/CSV/plot
  tests/
    test_taxonomy_synthetic.py   # T/P/R unit tests
  demo/                          # Gradio later
  reports/phase4/                # architecture docs
```

## Import style

From repo root:

```bash
cd /home/md-rayhan/ptfea
PYTHONPATH=. python -m src.run --video ...
PYTHONPATH=. pytest -q
```
