# Phase 2 — End-to-End Algorithm Pseudocode

Implements definitions in `FORMAL_DEFINITIONS.md` using params from `configs/default.yaml`.

```text
Algorithm PTFEA_Analyze(video, config, optional_baseline_interval):
    frames, fps ← LoadVideo(video)
    X ← []                         # feature sequence
    valid ← []

    FOR t IN 1..T:
        face ← DetectAndAlign(frames[t])
        IF face missing:
            valid[t] ← false
            X[t] ← null
        ELSE:
            valid[t] ← true
            X[t] ← ExtractFeatures(face, config.features.type)

    X ← HandleMissing(X, valid, config.face.max_missing_interp_seconds, fps)

    # ---- Baseline ----
    IF optional_baseline_interval provided:
        B ← frames in [t_s, t_e] with valid
    ELSE:
        W ← round(config.baseline.calibration_seconds * fps)
        B ← first W valid frames

    μ, σ ← MeanStd(X[B], eps=config.baseline.eps)
    WarnIfBaselinePoor(X[B], μ, σ, config)

    # ---- Deviation ----
    FOR t IN 1..T:
        IF not valid[t]:
            d[t] ← null
        ELSE:
            z[t] ← (X[t] - μ) / σ
            d[t] ← L2Norm(z[t])     # if metric = zscore_l2

    d ← Smooth(d, config.deviation.smooth, fps)

    # ---- Threshold from baseline deviations ----
    dB ← { d[t] | t in B, d[t] != null }
    τ ← Percentile(dB, config.threshold.percentile)
         + config.threshold.k_std * Std(dB)

    # ---- Elevate flags ----
    FOR t IN 1..T:
        e[t] ← (d[t] != null) AND (d[t] > τ)

    # ---- Segments ----
    raw ← ContiguousRuns(e == 1)
    segs ← []
    FOR [a,b] IN raw:
        IF (b-a+1)/fps >= config.segmentation.min_duration_seconds:
            segs.append([a,b])
    segs ← MergeCloseGaps(segs, config.segmentation.merge_gap_seconds, fps)

    # ---- Segment features ----
    feats ← []
    FOR [a,b] IN segs:
        dur ← (b-a+1)/fps
        peak ← max(d[a..b])
        mean ← mean(d[a..b])
        stab ← std(d[a..b])
        ret  ← CheckReturn(d, b, τ, fps, config.segmentation.return)
        feats.append({a,b,dur,peak,mean,stab,ret})

    # ---- Classify ----
    y ← ClassifyTPR(feats, e[T], config.taxonomy)

    RETURN {
        class: y,
        tau: τ,
        baseline: {μ summary, frames B},
        segments: feats,
        deviation_series: d,
        params: config
    }


Function ClassifyTPR(feats, end_elevated, tax):
    K ← len(feats)
    IF K == 0: RETURN BaselineStable

    N_return ← count(f.ret == true for f in feats)
    D_max ← max(f.dur for f in feats)

    IF K >= tax.K_rec AND N_return >= 1:
        RETURN Recurrent

    IF K == 1:
        dur ← feats[0].dur
        ret ← feats[0].ret
        IF dur >= tax.T_long AND (ret == false OR end_elevated):
            RETURN Persistent
        IF dur < tax.T_short AND ret == true:
            RETURN Transient
        IF tax.T_short <= dur < tax.T_long AND ret == true:
            RETURN Transient
        IF dur >= tax.T_long AND ret == true:
            RETURN Persistent

    IF K >= 2 AND N_return == 0:
        RETURN Persistent

    RETURN Recurrent
```

## Module mapping (implementation later)

| Pseudocode block | Planned module |
|------------------|----------------|
| DetectAndAlign | `src/face/` |
| ExtractFeatures | `src/features/` |
| MeanStd / baseline QC | `src/baseline/` |
| Deviation + smooth | `src/deviation/` |
| ContiguousRuns / merge | `src/segment/` |
| ClassifyTPR | `src/classify/` |
| plots / JSON | `src/visualize/` |

## Unit-test cases to implement with code

1. Synthetic \(d_t\): short bump → Transient  
2. Long plateau → Persistent  
3. Two bumps with valley below \(\tau\) → Recurrent  
4. Flat below \(\tau\) → BaselineStable  
5. Two micro-spikes shorter than \(T_{\min}\) → BaselineStable  
