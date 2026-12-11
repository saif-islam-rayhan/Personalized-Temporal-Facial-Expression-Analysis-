# Phase 2 — Worked Numeric Examples

Assume: \(f_s = 10\) fps (toy), \(\tau = 1.0\),  
\(T_{\min}=0.4\), \(T_{\text{short}}=1.5\), \(T_{\text{long}}=3.0\), \(K_{\text{rec}}=2\).

Deviation series shown only where relevant. `1` = elevated (\(d_t>\tau\)).

---

## Example A — Transient

Pattern: Normal → Happy → Normal

```text
t(s):  0.0 .... 1.0 .... 2.0 .... 3.0 .... 4.0
e_t:   0000000000 11111111 00000000000000000000
              |--0.8s--|
```

- \(K=1\), \(\mathrm{dur}=0.8 < 1.5\), \(\mathrm{ret}=1\)
- **Class: Transient**

---

## Example B — Persistent

Pattern: Normal → Happy → Happy → Happy (stays)

```text
t(s):  0.0 .... 2.0 ................ 6.5
e_t:   0000000000 11111111111111111111111
              |---------4.5s-----------| (ends elevated)
```

- \(K=1\), \(\mathrm{dur}=4.5 \ge 3.0\), \(\mathrm{ret}=0\), end elevated
- **Class: Persistent**

---

## Example C — Recurrent

Pattern: Normal → Happy → Normal → Happy → Normal

```text
t(s):  0 .. 1.0 .. 2.0 .. 3.0 .. 4.0 .. 5.0 .. 6.0
e_t:   0000 111111 00000000 111111 000000000
           |-0.6s-|         |-0.6s-|
```

- \(K=2\), both return, \(N_{\text{return}} \ge 1\)
- **Class: Recurrent**

---

## Example D — Noise filtered (BaselineStable)

Two 0.2 s spikes (below \(T_{\min}\)):

```text
e_t: 0000 11 000000 11 000000000
        0.2s       0.2s
```

- After min-duration filter → \(K=0\)
- **Class: BaselineStable**

---

## Example E — Long then return → Persistent

Elevated 3.5 s, then returns for last 1 s:

- \(K=1\), \(\mathrm{dur}=3.5 \ge T_{\text{long}}\), \(\mathrm{ret}=1\)
- Rule: long + returned → **Persistent** (sustained episode occurred)

---

## Annotation tip for Phase 3

When labeling real videos, first mark elevated intervals, then apply the same rules above. Do **not** invent a separate subjective label that conflicts with the formal tree—otherwise model and ground truth diverge.
