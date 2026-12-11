# Phase 1 — Core Citations (12)

Use these as the backbone bibliography for intro / related work. Prefer citing the survey + 1–2 exemplars per bucket rather than dumping dozens of papers.

---

## Bucket A — Classical / Deep FER

### 1. Li & Deng — Deep Facial Expression Recognition: A Survey
- **Why cite:** Canonical overview of deep FER pipelines, datasets, identity bias, static vs sequence FER.
- **Use for:** “Existing work focuses on predicting current emotion categories.”
- **Link:** https://arxiv.org/abs/1804.08348 · IEEE TAFFC 2020/2022

### 2. Mollahosseini, Hasani, Mahoor — AffectNet
- **Why cite:** Large-scale in-the-wild categorical + dimensional emotion dataset; standard FER benchmark.
- **Use for:** Dataset landscape; population-trained recognition paradigm.
- **Note:** AffectNet is image-centric; good contrast against our video temporal goal.

### 3. Lucey et al. — CK+ (Extended Cohn-Kanade)
- **Why cite:** Classic lab sequence dataset with onset-to-peak structure.
- **Use for:** Temporal sequences exist in FER, but labels are still emotion categories (not T/P/R).

---

## Bucket B — Temporal / Dynamic FER

### 4. Survey on FER of Static and Dynamic Emotions (2024)
- **Why cite:** Up-to-date map of video DFER (CNN-RNN, Transformers, sampling, intensity-aware).
- **Use for:** Show temporal FER is mature for *recognition*, not for our taxonomy.
- **Link:** https://arxiv.org/html/2408.15777

### 5. Dynamic / spatial-temporal FER exemplar (EST / ESTLNet family)
- **Why cite:** Concrete example that time is used to improve expression classification.
- **Use for:** “Temporal modeling ≠ baseline-relative shift typing.”
- **Pick one primary paper in the thesis body** (e.g. Expression Snippet Transformer or ESTLNet).

---

## Bucket C — Personalized FER

### 6. Rescigno, Spezialetti, Rossi — Personalized models for FER via transfer learning
- **Why cite:** Subject-specific valence/arousal via transfer + small personal labeled set.
- **Use for:** Personalization exists, but target is still emotion dimensions.
- **Link:** Springer Multimedia Tools and Applications — https://link.springer.com/article/10.1007/s11042-020-09405-4

### 7. DSFDA — Disentangled Source-Free Personalization with Neutral Target Data
- **Why cite:** Uses a **neutral control video** per target subject — closest practical cousin to our calibration window.
- **Use for:** Acknowledge neutral personalization; distinguish that their goal is recognition/adaptation under missing classes (e.g. pain), not T/P/R analysis.
- **Link:** https://arxiv.org/html/2503.20771v3

### 8. TTA-CaP — Test-Time Adaptation via Cache Personalization for Video FER
- **Why cite:** Subject-specific test-time personalization with temporal stability cues.
- **Use for:** Personalization + temporal stability appear, still for recognition accuracy.
- **Link:** https://arxiv.org/html/2603.21309v2

---

## Bucket D — Change / Dynamics / Individual baseline

### 9. Automatic Classification and Shift Detection of Facial Expressions (PETRAE 2018)
- **Why cite:** Explicit **emotional shift** detection via window / matched filter / Bayesian changepoint on FER outputs.
- **Use for:** Change detection exists; lacks personal feature baseline + T/P/R taxonomy.
- **Link:** https://dl.acm.org/doi/10.1145/3197768.3201527

### 10. Meng & Bianchi-Berthouze — Affective State Level Recognition (HMM persistence)
- **Why cite:** Models slow affective transitions / persistence with HMMs.
- **Use for:** Persistence as a temporal concept already studied; not return-to-personal-baseline typing.
- **DOI:** 10.1109/tcyb.2013.2253768

### 11. Schmidt & Cohn — Dynamics of facial expression: normative characteristics and individual differences
- **Why cite:** Smile onset timing, multi-AU dynamics, stable individual differences.
- **Use for:** Psychological/computational motivation that people differ and timing matters.
- **PDF:** https://sites.pitt.edu/~jeffcohn/biblio/SchmidtCohn2001.pdf

### 12. Ekman & Friesen — Facial Action Coding System (FACS)
- **Why cite:** AU intensity + onset/apex/offset; human coders compare to a person’s **own neutral**.
- **Use for:** Conceptual ancestor of personal baseline; we automate and extend into T/P/R episode typing.
- **Also useful:** Cohn et al. on stability of individual facial expression differences (ICMI 2002).

---

## Optional extras (if space)

| Paper | When to add |
|-------|-------------|
| Emotion transition + CUSUM / sequential pattern mining (Electronics 2025) | Extra change-point related work |
| Multimodal HMM persistent emotional state tracking | Extra persistence prior citation |
| Spatiotemporal facial substates (relaxed / transition / sustain) | Supports Transient vs Persistent intuition |
| OpenFace / AU intensity tools | System implementation related work |

---

## Citation usage map (writing aid)

| Claim in your text | Cite |
|--------------------|------|
| FER is mostly current-emotion classification | 1, 2, 3 |
| Video methods model time for recognition | 4, 5 |
| Personalization improves subject accuracy | 6, 7, 8 |
| Neutral reference / control video is known | 7, 12 |
| Emotion shifts / persistence are studied | 9, 10 |
| Individual timing differences are real | 11, 12 |
| **Gap: unified baseline-relative T/P/R framework** | contrast all of the above |
