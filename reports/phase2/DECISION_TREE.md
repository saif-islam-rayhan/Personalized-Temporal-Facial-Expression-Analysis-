# Phase 2 — T / P / R Decision Tree

```text
                    K = number of elevated segments
                               |
                    +----------+----------+
                    |                     |
                 K == 0                 K >= 1
                    |                     |
            BaselineStable                |
                                          v
                         K >= K_rec (2) AND N_return >= 1?
                                |
                     +----------+----------+
                     | yes                 | no
                     v                     v
                 Recurrent          K == 1 ?
                                          |
                               +----------+----------+
                               | yes                 | no (K>=2)
                               v                     v
                        look at dur, ret      N_return == 0?
                               |                     |
            +--------+---------+--------+      +-----+-----+
            |        |                  |      | yes       | no
            v        v                  v      v           v
     dur>=T_long  dur<T_short     medium     Persistent  Recurrent
     & (!ret or    & ret==1       returned
      end_elev)       |           (ret==1)
            |         v               |
            v     Transient           v
        Persistent              Transient
            ^
            |
     also: dur>=T_long & ret==1  → Persistent
```

## Quick card (for slides)

| If you see… | Call it… |
|-------------|----------|
| No real elevated segment | BaselineStable |
| One short spike, then back to normal | Transient |
| One long sustained change | Persistent |
| Two or more separate spikes with return(s) | Recurrent |

## Mermaid (optional export)

```mermaid
flowchart TD
  A[Start: segments S, K] --> B{K == 0?}
  B -->|yes| Z[BaselineStable]
  B -->|no| C{K >= 2 and N_return >= 1?}
  C -->|yes| R[Recurrent]
  C -->|no| D{K == 1?}
  D -->|no| E{N_return == 0?}
  E -->|yes| P1[Persistent]
  E -->|no| R
  D -->|yes| F{dur >= T_long and not returned or end elevated?}
  F -->|yes| P2[Persistent]
  F -->|no| G{returned to baseline?}
  G -->|yes| T[Transient]
  G -->|no| P3[Persistent]
```
