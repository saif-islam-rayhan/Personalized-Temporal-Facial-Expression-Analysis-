# Learned T/P/R head on real faces (CREMA-D, leave-one-actor-out)

Every number is measured on an actor the model never saw in training.

| Model | Features | Accuracy | Macro-F1 |
|---|---|---:|---:|
| ExtraTrees | fer (deviation + emotion-rise) | 0.750 | 0.724 |
| RandomForest | fer (deviation + emotion-rise) | 0.700 | 0.669 |
| LogReg | fer (deviation + emotion-rise) | 0.733 | 0.687 |
| ExtraTrees | fer + landmarks | 0.775 | 0.753 |
| RandomForest | fer + landmarks | 0.750 | 0.721 |
| LogReg | fer + landmarks | 0.733 | 0.717 |

## Best: ExtraTrees | fer + landmarks

| | Transient | Persistent | Recurrent | BaselineStable |
|---|---|---|---|---|
| **Transient** | 24 | 0 | 6 | 6 |
| **Persistent** | 1 | 33 | 2 | 0 |
| **Recurrent** | 7 | 0 | 27 | 2 |
| **BaselineStable** | 2 | 0 | 1 | 9 |

Per-actor accuracy: 1001: 0.70, 1002: 1.00, 1003: 0.60, 1004: 0.60, 1005: 0.90, 1006: 1.00, 1007: 0.70, 1008: 0.90, 1009: 1.00, 1010: 0.70, 1011: 0.50, 1012: 0.70

Caveats: 120 clips / 12 actors; acted CREMA-D takes concatenated per actor with a fixed recipe (controlled benchmark, not spontaneous emotion). The best row was picked on these same folds, so it is slightly optimistic.
