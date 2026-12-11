# PTFEA — Project Brief (Phase 0)

**Title:** Personalized Temporal Facial Expression Analysis  
**One-line claim:** A person-specific baseline-relative temporal framework that measures facial expression deviation magnitude, duration, stability, and return-to-baseline, then classifies the shift as Transient, Persistent, or Recurrent.

## Problem

Standard Facial Expression Recognition (FER) systems classify the *current* emotion (Happy, Sad, Angry, Neutral, …). They usually ignore:

1. that each person has a different “normal” face,
2. how long a change lasts,
3. whether the change is stable,
4. whether the person returns to their own baseline,
5. whether the pattern of change is a short burst, a sustained state, or a repeating cycle.

## Goal

Given a face video of one person:

1. Build a **personal baseline** from an initial neutral/normal window.
2. Measure **baseline-relative deviation** over time.
3. Analyze **duration**, **stability**, and **return-to-baseline**.
4. Classify the overall shift as:
   - **Transient** — Normal → Change → Normal (short)
   - **Persistent** — Normal → Change → Change… (sustained)
   - **Recurrent** — Normal → Change → Normal → Change → … (repeats)

## Non-goals (v1)

- Multi-person / crowd analysis
- Clinical diagnosis claims (depression, autism, etc.)
- Fine-grained 100+ emotion taxonomy
- Fully unsupervised discovery of new emotion categories

## Success criteria

- [ ] End-to-end demo on sample videos for all three classes
- [ ] Quantitative evaluation (macro-F1 / accuracy) on labeled temporal clips
- [ ] Ablation showing personal baseline beats a global/population baseline
- [ ] Timeline visualization (deviation curve + segments + class)
- [ ] Report/thesis chapter with related-work gap table

## Deliverables

1. Code repository (`ptfea/`)
2. Phase research docs under `reports/`
3. Working pipeline + optional UI demo
4. Evaluation tables and figures
5. Final write-up + slides

## Contribution (defensible wording)

We do **not** claim to be the first personalized FER, temporal FER, or emotion-change detector.  
We claim a **unified baseline-relative temporal framework** that jointly answers:

> *how much* · *how long* · *how stable* · *did it return* · *what kind of shift (T/P/R)*

relative to an individual’s own normal facial behavior.
