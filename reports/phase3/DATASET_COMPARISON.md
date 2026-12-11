# Phase 3 — Dataset Comparison

PTFEA needs **video**, a usable **neutral/baseline window**, and labels (or the ability to add labels) for **elevated intervals + Transient/Persistent/Recurrent**. No public dataset ships native T/P/R labels — so every option needs either **custom annotation** or **scripted capture**.

## Need checklist

| Need | Why |
|------|-----|
| Video (not still image) | Duration / return / recurrence |
| Per-subject identity | Personal baseline |
| Enough frames before expression | Calibration (≥ ~5–8 s ideal; shorter OK if annotated) |
| AU or rich features preferred | Better deviation than hard emotion flips |
| License / access feasible | Student project practicality |
| Can invent T/P/R GT | Annotation or controlled elicitation |

---

## Candidate table

| Dataset | Type | #Subjects | Labels | AU? | Baseline-friendly? | T/P/R native? | Access | PTFEA fit |
|---------|------|-----------|--------|-----|--------------------|---------------|--------|-----------|
| **CK+** | Lab sequences | 123 | Emotion (subset) | Final-frame AU | Weak (often starts near onset, short) | No | Agreement | Low–Med (demo / toy only) |
| **DISFA** | Spontaneous lab video | 27 | — | Per-frame 12 AU intensity | Strong (long continuous video) | No | Request | **High** (feature+segment research) |
| **BP4D** | Spontaneous lab | 41 | Task/emotion context | Per-frame AU | Med–High | No | Agreement | **High** |
| **BP4D+** | Spontaneous + multimodal | 140 | Similar | AU | Med–High | No | Agreement | High (heavier) |
| **Aff-Wild2** | In-the-wild YouTube | 458 | Expr + VA + AU subsets | Partial per-frame | Variable / noisy | No | Challenge terms | Med (hard; good stress-test) |
| **RAVDESS** | Acted speech/song | 24 | Emotion + intensity | No | Med (neutral clips exist) | No | Open-ish | **Med–High** (easy acted scripts) |
| **CREMA-D** | Acted speech | 91 | Emotion | No | Med | No | Open-ish | Med–High |
| **AFEW** | Movie clips | — | Emotion | No | Weak | No | Challenge | Low |
| **RAF-DB** | Images | — | Emotion | No | N/A | No | Request | **No** (not video) |
| **AffectNet** | Images | — | Emotion + VA | No | N/A | No | Request | **No** (not video) |
| **Custom PTFEA capture** | Scripted lab/home | 10–20 target | Our protocol | Optional later | **Designed for baseline** | **Yes (by design)** | Self | **Highest for taxonomy** |

---

## Scoring (0–5) for PTFEA v1

| Dataset | Video | Baseline | Features/AU | Annotability for T/P/R | Effort | Total |
|---------|-------|----------|-------------|------------------------|--------|-------|
| Custom capture | 5 | 5 | 3 | 5 | 3 | **21** |
| DISFA | 5 | 5 | 5 | 4 | 3 | **22** |
| BP4D | 5 | 4 | 5 | 4 | 2 | **20** |
| RAVDESS | 5 | 4 | 2 | 4 | 4 | **19** |
| CREMA-D | 5 | 4 | 2 | 4 | 4 | **19** |
| Aff-Wild2 | 5 | 2 | 4 | 2 | 2 | **15** |
| CK+ | 3 | 1 | 3 | 2 | 4 | **13** |

> DISFA scores highest on *signal quality*; Custom scores highest on *label validity for T/P/R*. Strategy uses both.

---

## Decision preview

See `DATASET_STRATEGY.md` for the locked plan:

1. **Primary taxonomy GT:** Custom PTFEA clips (scripted Transient / Persistent / Recurrent)
2. **Primary continuous-feature R&D:** DISFA (AU intensities → deviation/segmentation)
3. **Easy acted supplement:** RAVDESS / CREMA-D (concatenate clips to synthesize T/P/R patterns)
4. **Stretch / stress-test:** Aff-Wild2 or BP4D if time/access allows
