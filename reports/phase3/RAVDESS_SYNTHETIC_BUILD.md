# Phase 3 — Building Synthetic T/P/R Clips from RAVDESS

Use this **before/while** custom filming to get quick labeled demos and classifier experiments.

## Idea

RAVDESS provides separate acted takes (Neutral, Happy, …). Concatenate takes from the **same actor** to manufacture temporal patterns.

## Recipes

Assume each emotion take is ~3–5 s. Trim as needed with `ffmpeg`.

### Transient
`Neutral (2–3s head) + Happy short (~1s trim) + Neutral (2–3s)`

### Persistent
`Neutral (2–3s) + Happy full take (≥3s) [+ optional Neutral]`  
If happy take is short, loop/hold last frames carefully **or** concatenate two happy takes (note as acted-hold artifact).

### Recurrent
`Neutral + Happy short + Neutral + Happy short + Neutral`

## Naming

```text
data/raw/ravdess_synthetic/actor_01/transient_01.mp4
data/annotations/ravdess_synthetic/actor_01_transient_01.json
```

## Labeling

Even though construction implies the class, still fill JSON via the annotation guideline (baseline times, segment times). Construction errors happen.

## Disclosure (required in thesis)

State clearly that RAVDESS-synthetic clips are **acted and concatenated**, used for controlled evaluation / ablation, not as spontaneous emotion evidence.

## ffmpeg sketch

```bash
# Example only — adjust paths/trims
ffmpeg -i neu.mp4 -ss 0 -t 3 -c copy neu_h.mp4
ffmpeg -i hap.mp4 -ss 0.5 -t 1 -c copy hap_s.mp4
ffmpeg -i neu.mp4 -ss 0 -t 3 -c copy neu_t.mp4
printf "file 'neu_h.mp4'\nfile 'hap_s.mp4'\nfile 'neu_t.mp4'\n" > list.txt
ffmpeg -f concat -safe 0 -i list.txt -c copy actor01_transient_01.mp4
```

Same-actor constraint is mandatory for personal baseline validity.
