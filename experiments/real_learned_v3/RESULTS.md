# Learned T/P/R head on real faces (CREMA-D, leave-one-actor-out)

Every number is measured on an actor the model never saw in training.

| Model | Features | Accuracy | Macro-F1 |
|---|---|---:|---:|
| ExtraTrees | fer (deviation + emotion-rise) | 0.867 | 0.853 |
| RandomForest | fer (deviation + emotion-rise) | 0.867 | 0.847 |
| LogReg | fer (deviation + emotion-rise) | 0.942 | 0.938 |
| ExtraTrees | fer + landmarks | 0.858 | 0.844 |
| RandomForest | fer + landmarks | 0.850 | 0.829 |
| LogReg | fer + landmarks | 0.925 | 0.910 |

## Best: LogReg | fer (deviation + emotion-rise)

| | Transient | Persistent | Recurrent | BaselineStable |
|---|---|---|---|---|
| **Transient** | 34 | 0 | 2 | 0 |
| **Persistent** | 0 | 35 | 1 | 0 |
| **Recurrent** | 2 | 0 | 33 | 1 |
| **BaselineStable** | 0 | 0 | 1 | 11 |

Per-actor accuracy: 1001: 0.90, 1002: 1.00, 1003: 1.00, 1004: 0.90, 1005: 0.90, 1006: 1.00, 1007: 0.80, 1008: 0.90, 1009: 0.90, 1010: 1.00, 1011: 1.00, 1012: 1.00

Caveats: 120 clips / 12 actors; acted CREMA-D takes concatenated per actor with a fixed recipe (controlled benchmark, not spontaneous emotion). The best row was picked on these same folds, so it is slightly optimistic.
