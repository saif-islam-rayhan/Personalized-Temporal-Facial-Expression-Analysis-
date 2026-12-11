# Phase 4 Exit Checklist

## Required exits

- [x] System architecture + data-flow documented
- [x] Tech stack locked
- [x] Module interfaces defined
- [x] Package folder structure created under `src/`
- [x] Shared `types.py` contracts
- [x] Analytical core implemented: baseline → deviation → segment → classify
- [x] Visualize exporters (JSON/CSV/plot)
- [x] CLI skeleton `python -m src.run`
- [x] Synthetic taxonomy unit tests
- [x] `requirements.txt`

## Intentionally deferred to Phase 5

- [ ] MediaPipe `FaceTracker.process`
- [ ] Landmark / embedding feature extractors
- [ ] End-to-end real video smoke test

## Files

| Path | Role |
|------|------|
| `reports/phase4/SYSTEM_ARCHITECTURE.md` | Architecture |
| `reports/phase4/TECH_STACK.md` | Dependencies |
| `reports/phase4/MODULE_INTERFACES.md` | APIs |
| `reports/phase4/FOLDER_STRUCTURE.md` | Layout |
| `reports/phase4/CLI_AND_CONFIG.md` | How to run |
| `src/pipeline.py` | Orchestrator |
| `tests/test_taxonomy_synthetic.py` | Core logic tests |

## Ready for Phase 5?

**Yes.** Implement face + features, then wire real videos through `run_pipeline`.
