# Phase 2 — Formal Definitions & Decision Rules

**Project:** Personalized Temporal Facial Expression Analysis (PTFEA)  
**Purpose:** Lock mathematical / algorithmic definitions so implementation and evaluation stay consistent.

---

## 0. Notation

| Symbol | Meaning |
|--------|---------|
| \(i\) | Subject / person index |
| \(t = 1,\ldots,T\) | Frame index (or time in seconds \(t/f_s\)) |
| \(f_s\) | Video frame rate (fps) |
| \(\mathbf{x}_t \in \mathbb{R}^d\) | Expression feature vector at frame \(t\) |
| \(W\) | Calibration window length (frames) |
| \(\mathcal{B}_i\) | Baseline frame set for subject \(i\) |
| \(\boldsymbol{\mu}_i, \boldsymbol{\sigma}_i\) | Personal baseline mean and per-dimension std |
| \(d_t\) | Baseline-relative deviation at frame \(t\) |
| \(\tau_i\) | Person-specific change threshold |
| \(S_k = [a_k, b_k]\) | \(k\)-th elevated (change) segment |
| \(y\) | Clip-level class ∈ {Transient, Persistent, Recurrent} |

**Feature options (v1 chooses one primary):**
1. AU intensity vector (preferred if OpenFace / equivalent available)
2. FER embedding / logits from a pretrained network
3. Compact geometric landmark features

Side emotion labels (Happy/Sad/…) are **optional annotations**, not required for \(d_t\).

---

## 1. Input assumptions

1. Single primary face tracked throughout the clip (multi-face → reject or take largest/most-central).
2. Calibration interval is mostly neutral/normal for that person.
3. Missing-face frames are marked invalid and excluded from stats (or linearly interpolated with a max-gap limit).

---

## 2. Personal baseline

### 2.1 Calibration set

Default: first \(W\) valid frames:

\[
\mathcal{B}_i = \{ t \mid 1 \le t \le W,\ \text{face valid at } t \}
\]

Alternative (preferred when available): manually annotated neutral interval \([t_s, t_e]\).

**Default \(W\):** \(8\) seconds ⇒ \(W = \lfloor 8 \cdot f_s \rfloor\) frames.

### 2.2 Baseline statistics

\[
\boldsymbol{\mu}_i = \frac{1}{|\mathcal{B}_i|} \sum_{t \in \mathcal{B}_i} \mathbf{x}_t
\]

\[
\boldsymbol{\sigma}_i^{(j)} = \sqrt{
  \frac{1}{|\mathcal{B}_i|-1}
  \sum_{t \in \mathcal{B}_i}
  \big(x_t^{(j)} - \mu_i^{(j)}\big)^2
} + \varepsilon
\]

with \(\varepsilon = 10^{-6}\) for numerical stability.

Optional robust variant: use median and MAD instead of mean/std if calibration is noisy.

### 2.3 Baseline quality check

Reject / warn if calibration looks non-neutral:

- high variance: \(\overline{\boldsymbol{\sigma}_i} > \sigma_{\max}\)
- or FER-neutral probability mean \(< p_{\text{neutral}}^{\min}\) (if emotion model available)

**Action:** warn user; optionally require longer / cleaner calibration.

---

## 3. Deviation score

### 3.1 Standardized distance (default)

Per-dimension z-score then L2:

\[
z_t^{(j)} = \frac{x_t^{(j)} - \mu_i^{(j)}}{\sigma_i^{(j)}}
\]

\[
d_t = \| \mathbf{z}_t \|_2
\]

### 3.2 Alternatives (ablation)

| Name | Formula | When |
|------|---------|------|
| Cosine deviation | \(d_t = 1 - \cos(\mathbf{x}_t, \boldsymbol{\mu}_i)\) | Embedding features |
| Mahalanobis | \(d_t = \sqrt{(\mathbf{x}_t-\boldsymbol{\mu}_i)^\top \Sigma_i^{-1}(\mathbf{x}_t-\boldsymbol{\mu}_i)}\) | Enough baseline frames |
| Emotion-logit change | distance on softmax logits vs baseline mean logits | Quick MVP |

### 3.3 Smoothing

\[
\tilde{d}_t = \operatorname{MedianFilter}(d_{t-m:t+m})
\quad \text{or moving average}
\]

Default: moving average window \(m = \lfloor 0.25 \cdot f_s \rfloor\) (≈ 0.5 s total span).

Below, \(d_t\) means the **smoothed** deviation unless stated otherwise.

---

## 4. Change threshold

Person-specific threshold from baseline deviation distribution:

Let \(d_t^{(b)}\) be deviations on \(\mathcal{B}_i\).

\[
\tau_i = \operatorname{percentile}(\{d_t^{(b)}\}, q) + k \cdot \operatorname{std}(\{d_t^{(b)}\})
\]

**Defaults:** \(q = 95\), \(k = 1.0\).

Fallback if baseline too short:

\[
\tau_i = \operatorname{median}(d_t^{(b)}) + k \cdot \operatorname{MAD}(d_t^{(b)})
\]

Binary elevated flag:

\[
e_t =
\begin{cases}
1 & d_t > \tau_i \\
0 & \text{otherwise}
\end{cases}
\]

---

## 5. Segmentation

### 5.1 Raw runs

Find contiguous runs where \(e_t = 1\): candidate intervals \([a, b]\).

### 5.2 Min-duration filter

Keep segment only if duration

\[
\Delta(a,b) = \frac{b - a + 1}{f_s} \ge T_{\min}
\]

**Default \(T_{\min}\):** \(0.40\) s (filters blinks / jitter).

### 5.3 Gap merge

If two kept segments \(S_k, S_{k+1}\) are separated by a baseline gap shorter than \(g_{\max}\) seconds, merge them into one segment.

**Default \(g_{\max}\):** \(0.30\) s.

### 5.4 Final segment list

\[
\mathcal{S} = \{ S_1,\ldots,S_K \},\quad S_k = [a_k, b_k]
\]

If \(K = 0\): no significant change → class **None / Baseline-stable** (outside T/P/R; report separately).

---

## 6. Segment-level features

For each \(S_k = [a_k, b_k]\):

| Feature | Definition |
|---------|------------|
| Duration | \(\mathrm{dur}_k = (b_k - a_k + 1)/f_s\) |
| Peak magnitude | \(\mathrm{peak}_k = \max_{t \in S_k} d_t\) |
| Mean magnitude | \(\mathrm{mean}_k = \mathrm{mean}_{t \in S_k} d_t\) |
| Stability (low = stable) | \(\mathrm{stab}_k = \mathrm{std}_{t \in S_k} d_t\) (or CV = std/mean) |
| Excess area | \(\mathrm{area}_k = \sum_{t \in S_k} \max(d_t - \tau_i, 0) / f_s\) |
| Return flag | \(\mathrm{ret}_k = 1\) if there exists \(t\) with \(b_k < t \le b_k + R_{\max}f_s\) and \(d_t \le \tau_i\) for at least \(T_{\text{return}}\) consecutive seconds; else \(0\) if clip ends while still elevated |

**Defaults:** \(R_{\max} = 2.0\) s look-ahead after segment end; \(T_{\text{return}} = 0.30\) s sustained below threshold.

Clip-level aggregates:

| Aggregate | Definition |
|-----------|------------|
| \(K\) | number of segments |
| \(D_{\max}\) | \(\max_k \mathrm{dur}_k\) |
| \(D_{\text{sum}}\) | \(\sum_k \mathrm{dur}_k\) |
| \(M_{\text{peak}}\) | \(\max_k \mathrm{peak}_k\) |
| \(N_{\text{return}}\) | \(\sum_k \mathrm{ret}_k\) |
| End elevated? | \(e_T = 1\) (last frames still above threshold) |

---

## 7. Transient / Persistent / Recurrent taxonomy

### 7.1 Intuition

| Class | Pattern | Everyday meaning |
|-------|---------|------------------|
| **Transient** | Normal → Change → Normal | Short burst; returns |
| **Persistent** | Normal → Change (stays) | Sustained departure |
| **Recurrent** | Change ↔ Normal ↔ Change… | Repeated episodes |

### 7.2 Decision rules (v1 — deterministic)

Parameters:

- \(T_{\text{short}}\) — max duration for a “short” burst (default **1.5 s**)
- \(T_{\text{long}}\) — min duration for a “sustained” state (default **3.0 s**)
- \(K_{\text{rec}}\) — min segment count for recurrence (default **2**)

**Priority order (evaluate top-down):**

```text
IF K == 0:
    y = BaselineStable          # not in {T,P,R}

ELSE IF K >= K_rec AND N_return >= 1:
    # multiple elevated episodes with at least one clear return in between
    y = Recurrent

ELSE IF K == 1 AND dur_1 >= T_long AND (ret_1 == 0 OR end_elevated):
    y = Persistent

ELSE IF K == 1 AND dur_1 < T_short AND ret_1 == 1:
    y = Transient

ELSE IF K == 1 AND T_short <= dur_1 < T_long AND ret_1 == 1:
    y = Transient              # medium but returned → still Transient in v1
    # (optional later: introduce "MediumPersistent" — do NOT in v1)

ELSE IF K == 1 AND dur_1 >= T_long AND ret_1 == 1:
    # long but eventually returned
    y = Persistent             # sustained episode occurred; return at end allowed

ELSE IF K >= 2 AND N_return == 0:
    # multiple chunks without clean returns → treat as fragmented Persistent
    y = Persistent

ELSE:
    y = Recurrent              # fallback for multi-segment with returns
```

### 7.3 Worked examples (matches project idea)

Assume \(\tau\) crossed whenever “Happy” in the schematic.

1. **Normal → Happy → Normal** (Happy lasts 0.8 s, returns)  
   \(K=1,\ \mathrm{dur}=0.8 < T_{\text{short}},\ \mathrm{ret}=1\) → **Transient**

2. **Normal → Happy → Happy → Happy** (elevated 4.5 s, ends elevated)  
   \(K=1,\ \mathrm{dur}=4.5 \ge T_{\text{long}},\ \mathrm{ret}=0\) → **Persistent**

3. **Normal → Happy → Normal → Happy → Normal** (two bursts)  
   \(K=2,\ N_{\text{return}}\ge 1\) → **Recurrent**

### 7.4 Ambiguity notes (document in thesis)

| Edge case | v1 choice | Rationale |
|-----------|-----------|-----------|
| Long episode that returns at the very end | Persistent | Magnitude of sustained change matters more than final frame |
| Two micro-bursts under \(T_{\min}\) | filtered → may become BaselineStable | Noise rejection |
| Talking / chewing raises \(d_t\) | may false-trigger | Phase 6 hardening / confidence gates |
| Calibration contaminated | bad \(\tau_i\) | quality check + manual baseline |

---

## 8. Optional stability qualifier (report, not a 4th class)

For the chosen class, attach a stability tag from the dominant segment:

\[
\text{Stable if } \mathrm{stab}_{k^*} < \sigma_{\text{stable}},\quad
\text{Unstable otherwise}
\]

Example labels: `Transient-Stable`, `Persistent-Unstable`.  
**v1 thesis class remains 3-way (T/P/R)**; stability is a secondary metric.

---

## 9. Output schema (machine-readable)

Every analyzed clip emits:

```json
{
  "subject_id": "string",
  "fps": 30,
  "calibration": {"start_frame": 0, "end_frame": 240, "tau": 1.23},
  "class": "Transient|Persistent|Recurrent|BaselineStable",
  "segments": [
    {
      "start_frame": 300,
      "end_frame": 360,
      "duration_s": 2.0,
      "peak": 3.1,
      "mean": 2.4,
      "stability_std": 0.4,
      "returned": true
    }
  ],
  "aggregates": {
    "K": 1,
    "D_max": 2.0,
    "M_peak": 3.1,
    "N_return": 1,
    "end_elevated": false
  },
  "params": {"T_short": 1.5, "T_long": 3.0, "T_min": 0.4}
}
```

---

## 10. Evaluation hooks (for Phase 8)

Must be able to compute:

1. Clip-level accuracy / macro-F1 on \(y \in \{T,P,R\}\)
2. Segment IoU vs annotated intervals
3. Duration MAE
4. Ablation: personal \(\boldsymbol{\mu}_i\) vs global \(\boldsymbol{\mu}_{\text{global}}\)

---

## 11. Locked defaults summary

| Param | Symbol | Default |
|-------|--------|---------|
| Calibration length | \(W\) | 8.0 s |
| Smooth window | — | 0.5 s |
| Threshold percentile | \(q\) | 95 |
| Threshold std multiplier | \(k\) | 1.0 |
| Min segment duration | \(T_{\min}\) | 0.40 s |
| Merge gap | \(g_{\max}\) | 0.30 s |
| Return sustain | \(T_{\text{return}}\) | 0.30 s |
| Short burst max | \(T_{\text{short}}\) | 1.50 s |
| Long sustain min | \(T_{\text{long}}\) | 3.00 s |
| Recurrence count | \(K_{\text{rec}}\) | 2 |

These live in `configs/default.yaml` and must not be hard-coded silently in multiple files.

---

## 12. Phase 2 status

Definitions are **locked for MVP implementation**.  
Tuning of thresholds is allowed later via ablation, but **rule structure** (priority order + feature set) stays unless evaluation forces a documented revision.
