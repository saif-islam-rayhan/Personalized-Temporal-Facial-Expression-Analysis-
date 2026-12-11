# Real-face evaluation (CREMA-D same-actor T/P/R clips)

Config overlay: configs/real_video.yaml

Clips: 120 | actors: 12 | emotions: ['angry', 'disgust', 'happy']

| Backend | T/P/R Acc | Macro-F1 | Emotion-label Acc | Baseline = Neutral |
|---|---:|---:|---:|---:|
| fer | 0.675 | 0.669 | 0.4327 | 0.6667 |
| landmarks | 0.733 | 0.736 | 0.4286 | 0.6667 |

## fer: confusion matrix (rows = true, cols = predicted)

| | Transient | Persistent | Recurrent | BaselineStable |
|---|---|---|---|---|
| **Transient** | 22 | 0 | 12 | 2 |
| **Persistent** | 2 | 26 | 7 | 1 |
| **Recurrent** | 9 | 0 | 26 | 1 |
| **BaselineStable** | 3 | 2 | 0 | 7 |

## landmarks: confusion matrix (rows = true, cols = predicted)

| | Transient | Persistent | Recurrent | BaselineStable |
|---|---|---|---|---|
| **Transient** | 27 | 3 | 4 | 2 |
| **Persistent** | 1 | 28 | 7 | 0 |
| **Recurrent** | 7 | 4 | 24 | 1 |
| **BaselineStable** | 1 | 2 | 0 | 9 |

Disclosure: acted CREMA-D takes concatenated per actor (controlled benchmark, not spontaneous emotion).
