# Phase 3 — Annotation Schema

One JSON object per clip. Times in **seconds** from video start unless `time_unit` says `frames`.

## Schema

```json
{
  "schema_version": "1.0",
  "clip_id": "custom_s01_transient_01",
  "source": "custom|ravdess_synthetic|disfa|bp4d|other",
  "video_path": "data/raw/custom/s01/transient_01.mp4",
  "subject_id": "s01",
  "fps": 30,
  "duration_s": 20.0,
  "usable": true,
  "annotator_id": "annA",
  "annotation_date": "2026-12-01",
  "confidence": "high|medium|low",
  "baseline": {
    "mode": "leading_window|manual_interval",
    "start_s": 0.0,
    "end_s": 8.0,
    "notes": ""
  },
  "elevated_segments": [
    {
      "seg_id": 1,
      "start_s": 9.0,
      "end_s": 9.8,
      "returned_to_baseline": true,
      "emotion_hint": "Happy",
      "notes": ""
    }
  ],
  "clip_class": "Transient|Persistent|Recurrent|BaselineStable",
  "dominant_emotion": "Happy",
  "notes": "",
  "params_reference": {
    "T_min": 0.4,
    "T_short": 1.5,
    "T_long": 3.0,
    "K_rec": 2
  }
}
```

## Field rules

| Field | Required | Notes |
|-------|----------|-------|
| `clip_id` | yes | unique |
| `video_path` | yes | |
| `subject_id` | yes | for subject-independent splits |
| `fps` | yes | |
| `usable` | yes | false ⇒ skip in eval |
| `baseline.start_s/end_s` | yes if usable | end &gt; start |
| `elevated_segments` | yes | may be `[]` |
| `clip_class` | yes | must match guideline tree |
| `confidence` | yes | |
| `emotion_hint` | no | |
| `annotator_id` | yes | |

## Validation checklist (manual or script later)

1. `0 ≤ baseline.start_s < baseline.end_s ≤ duration_s`
2. Each segment `start_s < end_s` inside `[0, duration_s]`
3. Segments do not overlap (after merge)
4. If `clip_class == BaselineStable` ⇒ `elevated_segments` empty (or only sub-threshold notes in `notes`, not as segments)
5. If `clip_class == Transient` ⇒ exactly 1 segment, returned true, duration &lt; 3 s (prefer &lt; 1.5 s)
6. If `clip_class == Persistent` ⇒ 1 long segment (≥ 3 s) OR multi-segment without returns
7. If `clip_class == Recurrent` ⇒ ≥ 2 segments and at least one return
