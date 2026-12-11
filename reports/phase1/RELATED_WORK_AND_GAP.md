# Phase 1 — Related Work & Research Gap

**Project:** Personalized Temporal Facial Expression Analysis (PTFEA)  
**Exit artifact:** comparison table + gap statement + why existing work is not enough

---

## 1. Search strategy

Papers were grouped into **four buckets**:

| Bucket | Focus | Why it matters for PTFEA |
|--------|--------|---------------------------|
| A | Classical / deep FER | Current-emotion classification baseline |
| B | Temporal / dynamic FER | Duration, onset–apex–offset, video modeling |
| C | Personalized / subject-adaptive FER | Subject variability, transfer, test-time adaptation |
| D | Change / transition / persistence analysis | Shift detection, HMM persistence, individual dynamics |

Sources consulted: surveys (Li & Deng; static/dynamic FER surveys), arXiv preprints, ACM/IEEE papers on personalization, FACS dynamics literature, and emotion shift / change-point work.

---

## 2. Bucket summaries

### Bucket A — Classical / Deep FER

Deep FER surveys (Li & Deng, 2020; later static/dynamic surveys) show the dominant task is **categorical emotion recognition** from images or short clips (CK+, FER2013, AffectNet, RAF-DB, etc.). Pipelines typically:

face detect → align → CNN/Transformer features → Softmax emotion label.

**What they solve:** “What emotion is present?”  
**What they miss for PTFEA:** personal baseline, deviation magnitude vs self-normal, return-to-baseline, Transient/Persistent/Recurrent typing.

### Bucket B — Temporal / Dynamic FER

Video FER methods (CNN–RNN, 3D-CNN, temporal Transformers, EST-style snippet models) model **spatio-temporal features** to improve recognition. Micro-expression and intensity work study onset–apex–offset and continuous intensity.

**What they solve:** better use of time for *recognizing* an emotion or intensity curve.  
**What they miss:** analysis is still mostly toward a recognition label (or intensity), not a baseline-relative **behavior type** of the change episode.

Relevant nuance: FACS and smile-dynamics literature already talk about onset duration, apex, offset, and multi-peak smiles — useful *concepts*, but not packaged as our T/P/R decision framework with personal calibration.

### Bucket C — Personalized / Subject-adaptive FER

Inter-subject variability is a known problem. Approaches include:

- transfer learning to build subject-specific valence/arousal models with little personal data,
- source-free / test-time adaptation using neutral control video or cache personalization,
- subject-dependent vs subject-independent evaluation protocols.

**What they solve:** make emotion *recognition accuracy* better for a new person.  
**What they miss:** personalization is used to improve **class prediction**, not to define a **baseline-relative temporal change taxonomy**. Neutral target data is sometimes used for adaptation — close in spirit to our calibration window — but the output remains emotion/pain labels, not Transient/Persistent/Recurrent shift types.

### Bucket D — Change, transition, persistence

Related lines of work:

- **Emotional shift / changepoint** post-processing on FER outputs (fixed window, matched filter, Bayesian changepoint).
- **HMM / Markov persistence** for affective state levels (emotions change slowly; persistence priors).
- **Sequential pattern mining** of emotion label sequences and transition matrices.
- **FACS / individual-differences** studies: stable personal expression habits; FACS coders compare expressive face to the *same person’s neutral*.

**What they solve:** detect *when* affect changes, or model *that* states persist.  
**What they miss:** usually operate on **emotion labels or global features**, not a calibrated personal feature baseline; rarely jointly report magnitude + duration + stability + return + a T/P/R class.

---

## 3. Comparison table (capability checklist)

Legend: **Y** = explicitly addressed · **P** = partial / related · **N** = not the focus

| Work (representative) | Bucket | Current emotion | Personal baseline | Deviation vs self | Duration / temporal | Stability / persistence | Return-to-baseline | T / P / R taxonomy |
|-----------------------|--------|-----------------|-------------------|-------------------|---------------------|-------------------------|--------------------|--------------------|
| Li & Deng deep FER survey / standard CNN FER | A | Y | N | N | P (video FER exists) | N | N | N |
| CK+ / AffectNet-style benchmarks | A | Y | N | N | P (sequences) | N | N | N |
| Dynamic FER / temporal Transformers (e.g. EST-style, ESTLNet) | B | Y | N | N | Y | P | N | N |
| Micro-expression intensity / onset–apex–offset | B | P | N | N | Y | P | P | N |
| Personalized transfer FER (valence–arousal) | C | Y | P (personal model) | N | N | N | N | N |
| Neutral-video source-free personalization (DSFDA) | C | Y | P (neutral adapt) | N | P | N | N | N |
| Test-time cache personalization (TTA-CaP) | C | Y | P (subject cache) | N | P | P (temporal stability gate) | N | N |
| Emotional shift + Bayesian changepoint (PETRAE’18) | D | Y | N | N | Y | N | N | N |
| HMM affective level / persistence priors | D | Y | N | N | Y | Y | N | N |
| Emotion transition + CUSUM / SPM | D | Y | N | N | Y | P | N | N |
| Schmidt & Cohn smile dynamics / individual differences | D | P | P (person habits) | P | Y | Y | P | N |
| FACS coding practice (compare to own neutral) | D | P | Y (human coding) | P | Y | P | P | N |
| **PTFEA (ours)** | — | P (side info) | **Y** | **Y** | **Y** | **Y** | **Y** | **Y** |

---

## 4. Gap statement (final)

### Short form (use in abstract / intro)

> Existing research treats **personalized FER**, **temporal FER**, and **emotion-change detection** largely as separate problems. PTFEA unifies them in a **baseline-relative temporal framework** that quantifies how much a person’s face departs from *their own* normal behavior, for how long, how stably, whether it returns, and whether the episode is **Transient, Persistent, or Recurrent**.

### One-line contrast

> Existing FER says *what emotion they show now*; PTFEA says *relative to their own normal, how the change behaved over time*.

### Why existing work is not enough (½ page)

Personalized FER improves recognition accuracy for a new subject, but still answers a recognition question. Temporal FER improves sequence modeling for the same recognition (or intensity) goal. Change-point and HMM methods detect transitions or encourage state persistence, yet typically work on population-trained emotion scores and do not emit a person-calibrated magnitude–duration–stability–return summary with an explicit Transient / Persistent / Recurrent decision.

Closest neighbors are (i) FACS practice of comparing to a person’s neutral face, (ii) neutral-control adaptation videos, and (iii) smile/AU dynamics with onset–apex–offset. None of these, as published systems, deliver PTFEA’s full loop:

**calibrate personal baseline → score deviation → segment → measure duration/stability/return → classify T/P/R.**

That closed loop — not any single module alone — is the research gap we target.

---

## 5. Positioning rules (avoid overclaim)

**Do claim**
- A unified **baseline-relative temporal analysis framework**
- Explicit **Transient / Persistent / Recurrent** shift taxonomy tied to return-to-baseline
- Joint reporting of **magnitude, duration, stability, return**

**Do not claim**
- “First personalized FER”
- “First temporal FER”
- “First emotion change detection”
- Clinical diagnostic capability without dedicated clinical study

---

## 6. Implications for method design (feeds Phase 2–3)

1. **Baseline module is mandatory** — treat calibration window as a first-class input (like FACS neutral reference / neutral control video).
2. **Deviation should be continuous** — prefer feature-space distance (AU / embedding) over only hard emotion-label flips.
3. **Segmentation + taxonomy rules must be formal** — otherwise T/P/R cannot be evaluated.
4. **Evaluation must include a non-personalized baseline ablation** — prove personalization helps for *shift typing*, not only emotion accuracy.
5. **Labels will likely be custom** — public FER sets lack T/P/R annotations; plan annotation protocol early (Phase 3).

---

## 7. Core citation shortlist (12)

See `CORE_CITATIONS.md` and `references.bib` for full details.

1. Li & Deng — Deep FER survey  
2. Mollahosseini et al. — AffectNet  
3. Lucey et al. — CK+  
4. Wang et al. / dynamic FER surveys — static & dynamic FER overview  
5. Rescigno et al. — personalized transfer FER (valence/arousal)  
6. DSFDA — neutral target personalization  
7. TTA-CaP — video FER cache personalization  
8. Bernin et al. — emotional shift detection (PETRA 2018)  
9. Meng & Bianchi-Berthouze — HMM affective persistence  
10. Schmidt & Cohn — facial expression dynamics / individual differences  
11. Ekman & Friesen — FACS (neutral reference + AU timing)  
12. Cohn et al. — individual differences stability in facial expression  

---

## 8. Phase 1 conclusion

**Gap is real and defensible** if framed as a *framework + taxonomy*, not as inventing personalization or temporality from scratch.  
**Ready for Phase 2:** formal math/rules for baseline, deviation, segments, and T/P/R.
