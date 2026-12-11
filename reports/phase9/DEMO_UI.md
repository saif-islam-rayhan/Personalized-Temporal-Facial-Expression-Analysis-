# Phase 9 — Demo UI

## Launch

```bash
cd /home/md-rayhan/ptfea
source .venv/bin/activate
PYTHONPATH=. python demo/app.py
```

Open `http://127.0.0.1:7860`

## UI capabilities

- Upload single-face video
- Set calibration seconds
- Choose baseline mode (`personal` / `global_clip`)
- Choose smoothing
- View class + stability, timeline plot, JSON export

## Viva demo script (2 minutes)

1. Show Transient smoke / real clip → Transient  
2. Toggle `global_clip` → show degraded/wrong class (personalization matter)  
3. Show Persistent and Recurrent examples  
4. Open JSON: duration, return, aggregates
