# Phase 1 — Reading Log

Skim notes used to build the gap table. Not a substitute for full PDF reading before thesis submission.

---

## A1 — Li & Deng, Deep FER Survey
- Pipeline-centric survey; identity bias called out as hard problem.
- Datasets: CK+, MMI, FER2013, AffectNet, etc.
- **Takeaway for us:** SOTA narrative = better emotion classification under wild conditions.

## A2 — AffectNet / CK+
- AffectNet: large wild categorical + VA labels (mostly images).
- CK+: short acted sequences ending near apex.
- **Takeaway:** Public labels ≠ Transient/Persistent/Recurrent.

## B1 — Static & Dynamic FER Survey (arXiv 2408.15777)
- DFER taxonomy: CNN-RNN, Transformers, sampling, intensity-aware, multimodal.
- Mentions onset–peak–end timing of dynamic expressions (~0.5–4s).
- **Takeaway:** Time is used to *recognize* expressions, not to type baseline-relative episodes.

## B2 — Spatial-temporal / snippet models (EST / ESTLNet family)
- Stronger video accuracy via temporal attention / fusion.
- **Takeaway:** Cite as temporal recognition exemplars.

## C1 — Rescigno, Spezialetti, Rossi (MTAP 2020)
- Transfer from large multi-subject net + small personal labels → better VA RMSE.
- **Takeaway:** Personalization = better regressor for *emotion values*, not our taxonomy.

## C2 — DSFDA (neutral target control video)
- Adapts source model using only neutral target video when non-neutral target data missing.
- Explicitly acknowledges subject variability and neutral calibration-like data.
- **Takeaway:** Closest neighbor for “use neutral personal data”; still recognition-focused (pain/FER).

## C3 — TTA-CaP
- Cache personalization for video FER; temporal stability / confidence gates.
- **Takeaway:** Subject-specific + temporal stability language exists; output still class labels.

## D1 — PETRA emotional shift detection (2018)
- Post-process FER scores with mean window, matched filter, Bayesian changepoint.
- Defines “emotional shift” for event-aware applications.
- **Takeaway:** Shift detection without personal feature baseline + T/P/R.

## D2 — Meng & Bianchi-Berthouze HMM
- Affective levels persist; first-order Markov helpful.
- **Takeaway:** Persistence modeled as state dynamics, not return-to-self-baseline class.

## D3 — Schmidt & Cohn (2001) + Cohn et al. (2002)
- Smile onset ~15.7 frames mean; stable individual expression differences over months.
- **Takeaway:** Strong motivation for person-specific baselines and temporal features.

## D4 — FACS practice
- Coders compare expressive face to same person’s neutral; AU onset/apex/offset coded.
- **Takeaway:** Conceptual ancestor of PTFEA baseline; we automate + add episode taxonomy.

---

## Synthesis sentence (reusable)

Personalization papers improve *who the model fits*; temporal papers improve *how time is modeled for recognition*; change papers improve *when labels flip*. PTFEA asks a different question: *relative to this person’s normal, what kind of change episode occurred?*
