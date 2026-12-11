# Phase 3 — Dataset Strategy (Locked)

## Goal

Obtain data that can evaluate PTFEA’s full loop:

**personal baseline → deviation → segments → Transient / Persistent / Recurrent**

Public FER datasets do **not** include T/P/R labels. Therefore PTFEA uses a **hybrid strategy**.

---

## Locked plan

| Role | Dataset | Use |
|------|---------|-----|
| **A. Primary for class labels** | **Custom PTFEA capture** (10–20 subjects) | Ground-truth T/P/R by script + human check |
| **B. Primary for AU/deviation R&D** | **DISFA** (request access) | Continuous AU features, personal baseline on long video, segment sensitivity |
| **C. Easy acted bridge** | **RAVDESS** (and/or CREMA-D) | Build synthetic T/P/R clips by concatenating Neutral/Happy (etc.) takes |
| **D. Optional stretch** | BP4D / Aff-Wild2 | Extra spontaneous / in-the-wild validation if access + time |

### Why this mix

- Custom capture guarantees **valid T/P/R** examples (your thesis claim needs this).
- DISFA gives **scientific AU-based deviation** without waiting for custom AU coding.
- RAVDESS gives **fast MVP demos** before custom filming is done.

---

## Target corpus sizes (v1)

### A. Custom PTFEA

| Item | Target |
|------|--------|
| Subjects | 12 minimum (ideal 16–20) |
| Clips per subject | ≥ 3 scripted (1 Transient, 1 Persistent, 1 Recurrent) + 1 free/spontaneous optional |
| Total labeled clips | ≥ 36 |
| Resolution / fps | ≥ 720p, 25–30 fps |
| Calibration | First ≥ 8 s neutral face, camera fixed |

### B. DISFA subset for method work

| Item | Target |
|------|--------|
| Subjects used | All available with license (27) |
| Task | Baseline from early low-AU window; detect elevated AU segments; qualitative T/P/R mapping **or** soft labels via rules on AU intensity |
| Note | Do **not** pretend DISFA has human T/P/R unless you annotate a subset (recommend annotate **≥ 27 clips / 1 per subject** if claiming supervised metrics on DISFA) |

### C. RAVDESS synthetic set

| Item | Target |
|------|--------|
| Constructed clips | ≥ 60 (20 per class) |
| Method | Concatenate actor takes: N→E→N ; N→E (long) ; N→E→N→E→N |
| Labels | Derived from construction script (still double-check with guideline) |

---

## Train / val / test split rules

1. **Subject-independent splits** whenever reporting personalization claims.
2. Never put the same subject’s clips in both train and test for classifier experiments.
3. Suggested custom split (12 subjects): 8 train / 2 val / 2 test (or LO SO if tiny).
4. Report **macro-F1** on {Transient, Persistent, Recurrent}; BaselineStable optional separate.

---

## What we will NOT do in v1

- Train a huge wild FER model from Aff-Wild2 as the main contribution
- Rely only on CK+ peak frames
- Claim clinical datasets (UNBC pain, etc.) without ethics framing
- Mix synthetic RAVDESS labels into “spontaneous” claims without saying they are acted/constructed

---

## Access checklist

- [ ] Request **DISFA** access (university email + agreement)
- [ ] Download **RAVDESS** speech video subset
- [ ] Optional: CREMA-D, BP4D agreement
- [ ] Prepare custom capture: camera, lighting, consent form, scripts
- [ ] Create `data/raw/` folders per source (no large binaries in git if possible)

Folder convention:

```text
data/
  raw/
    custom/
    disfa/
    ravdess/
    cremad/
  processed/
    faces/
    features/
  annotations/
    custom/
    ravdess_synthetic/
    disfa_subset/
```

---

## Success criteria for Phase 3 exit

1. Strategy document locked (this file)
2. Annotation guideline + schema ready
3. Capture protocol + consent text ready
4. At least one **annotation template** and one **example JSON** committed
5. Download/access steps documented (actual download may be user-side)

Actual video download / filming can continue in parallel with Phase 4 design; Phase 3 docs must be enough to annotate consistently.
