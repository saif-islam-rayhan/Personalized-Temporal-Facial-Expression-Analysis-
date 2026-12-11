# Real-face evaluation (CREMA-D same-actor T/P/R clips)

Clips: 120 | actors: 12 | emotions: ['angry', 'disgust', 'happy']

| Backend | T/P/R Acc | Macro-F1 | Emotion-label Acc | Baseline = Neutral |
|---|---:|---:|---:|---:|
| fer | 0.542 | 0.528 | 0.4242 | 0.6667 |
| landmarks | 0.533 | 0.521 | 0.3838 | 0.6667 |
| fer:global_clip | 0.283 | 0.203 | 0.3117 | 0.5667 |

## fer: confusion matrix (rows = true, cols = predicted)

| | Transient | Persistent | Recurrent | BaselineStable |
|---|---|---|---|---|
| **Transient** | 18 | 0 | 14 | 4 |
| **Persistent** | 3 | 15 | 16 | 2 |
| **Recurrent** | 7 | 0 | 26 | 3 |
| **BaselineStable** | 6 | 0 | 0 | 6 |

## landmarks: confusion matrix (rows = true, cols = predicted)

| | Transient | Persistent | Recurrent | BaselineStable |
|---|---|---|---|---|
| **Transient** | 22 | 3 | 7 | 4 |
| **Persistent** | 3 | 8 | 24 | 1 |
| **Recurrent** | 4 | 2 | 26 | 4 |
| **BaselineStable** | 1 | 2 | 1 | 8 |

## fer:global_clip: confusion matrix (rows = true, cols = predicted)

| | Transient | Persistent | Recurrent | BaselineStable |
|---|---|---|---|---|
| **Transient** | 26 | 0 | 1 | 9 |
| **Persistent** | 21 | 0 | 3 | 12 |
| **Recurrent** | 21 | 0 | 5 | 10 |
| **BaselineStable** | 9 | 0 | 0 | 3 |

Disclosure: acted CREMA-D takes concatenated per actor (controlled benchmark, not spontaneous emotion).
