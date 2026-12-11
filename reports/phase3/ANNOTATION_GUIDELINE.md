# Phase 3 — Annotation Guideline

**Audience:** human labelers (ideally 2+)  
**Must match:** `reports/phase2/FORMAL_DEFINITIONS.md` and `configs/default.yaml`  
**Output format:** JSON per clip (see `ANNOTATION_SCHEMA.md`)

---

## 1. What you are labeling

For each video clip of **one person**:

1. **Baseline interval** — where their face looks normal/neutral for them  
2. **Elevated / change intervals** — clear departures from that normal  
3. **Clip-level class** — Transient / Persistent / Recurrent / BaselineStable  
4. Optional: dominant emotion name(s), notes, confidence

You are **not** required to label every frame’s emotion category.

---

## 2. Tools & practical setup

- Player with frame/time display (e.g. VLC, Elan, Label Studio, CVAT, or spreadsheet + timestamps)
- Record times in **seconds** with 0.1 s precision (or frame index if fps known)
- One JSON file per clip: `data/annotations/<source>/<clip_id>.json`

---

## 3. Step-by-step procedure

### Step A — Watch once without pausing
Get the overall pattern (one burst? sustained? repeating?).

### Step B — Mark baseline
Choose a contiguous interval where the face is the person’s **resting/normal** look.

**Rules:**
- Prefer the start of the clip if it is neutral (≥ 5–8 s ideal).
- If the clip starts mid-expression, mark the first clear neutral stretch instead and set `baseline.mode = "manual_interval"`.
- Exclude talking with strong articulation if it clearly warps the mouth beyond rest (note it).

### Step C — Mark elevated segments
Mark intervals where expression **clearly differs** from the baseline look (smile, frown, surprise, brow raise, etc.).

**Include:** intentional or spontaneous expression changes lasting roughly ≥ 0.4 s  
**Exclude:** single blinks, tiny noise, momentary soft focus, brief occlusions

If two elevated parts are separated by **&lt; 0.3 s** of return, you may merge them (same as algorithm merge gap).

### Step D — Judge return-to-baseline
For each elevated segment, did the face clearly return to the baseline look afterward (≈ ≥ 0.3 s)?

### Step E — Assign clip class (use decision card)

| Observation | Class |
|-------------|-------|
| No elevated segment after filtering | `BaselineStable` |
| Exactly one short elevated segment (&lt; ~1.5 s) that returns | `Transient` |
| One medium elevated that returns (&lt; 3 s) | `Transient` |
| One long elevated (≥ ~3 s), whether or not it returns at the very end | `Persistent` |
| Two or more separate elevated segments with return(s) between | `Recurrent` |
| Multiple fragments with no clean returns | `Persistent` |

If unsure between two classes, pick one and set `"confidence": "low"` + explain in `notes`.

### Step F — Optional emotion tags
Per elevated segment, optional `emotion_hint`: Happy / Sad / Angry / Fear / Surprise / Disgust / Other.

---

## 4. Decision card (print this)

```text
K = # elevated segments (after ignoring <0.4s noise)

K=0                         → BaselineStable
K≥2 and at least one return → Recurrent
K=1 and dur≥3s              → Persistent
K=1 and dur<3s and returns  → Transient
K≥2 and never returns       → Persistent
```

Examples from project brief:

- Normal → Happy → Normal → **Transient**
- Normal → Happy (stays) → **Persistent**
- Normal → Happy → Normal → Happy → Normal → **Recurrent**

---

## 5. Quality rules

1. **Person-relative, not population-relative.** A naturally smiley resting face is still that person’s baseline.
2. Do not label from audio alone.
3. If face is occluded / out of frame &gt; 20% of clip, set `"usable": false`.
4. Do not invent segments you cannot point to on video.
5. Class must be consistent with your marked segments (annotator applies the same tree as the algorithm).

---

## 6. Double annotation & agreement

- Target: **≥ 20%** of clips labeled by two annotators (better: 100% of custom set if small).
- Compare:
  - clip-level class agreement (%)
  - Cohen’s κ on {T, P, R} (exclude BaselineStable or report separately)
  - segment IoU (mean over matched intervals)
- Conflicts: discuss → adjudicator (third person or author) finalizes `*.gold.json`.

---

## 7. Common mistakes

| Mistake | Fix |
|---------|-----|
| Calling a 4 s smile Transient because it “felt brief” | Use duration rules |
| Labeling Recurrent when only intensity wobbles inside one smile | One segment unless clear return |
| Baseline includes the smile onset | Move baseline earlier/later |
| Using global “average face” intuition | Stick to this person’s rest face |
| Marking phoneme mouth motion as emotion | Exclude unless expression clearly changes |

---

## 8. File naming

```text
custom_s01_transient_01.json
custom_s01_persistent_01.json
custom_s01_recurrent_01.json
ravdess_syn_actor01_transient_03.json
disfa_sn001_clip_a.json
```

Video path inside JSON should be relative to repo `data/raw/...` when possible.
