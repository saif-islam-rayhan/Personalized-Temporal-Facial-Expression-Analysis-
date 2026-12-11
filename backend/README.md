# PTFEA Laravel Backend

Python analysis engine stays in the repo root. Laravel provides:

- Public landing page
- Public analyze tool
- Admin panel (auth)
- REST API (`/api/analyses`)
- SQLite DB for analysis jobs
- Bridge to `scripts/analyze_for_api.py`

## Run

```bash
cd /home/md-rayhan/ptfea/backend
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=8000
```

## URLs

| Page | URL |
|------|-----|
| Landing | http://127.0.0.1:8000/ |
| Analyze | http://127.0.0.1:8000/analyze |
| Admin login | http://127.0.0.1:8000/login |
| Admin dashboard | http://127.0.0.1:8000/admin |

## Admin credentials (seeded)

- Email: `admin@ptfea.local`
- Password: `password`

## Admin features

- Dashboard stats + class distribution
- Analyses list with filters
- New analysis upload
- Detail + timeline + JSON
- Re-run / delete
- Settings (Python bridge health)

## API

```bash
curl -s http://127.0.0.1:8000/api/health

curl -s -X POST http://127.0.0.1:8000/api/analyses \
  -F "video=@../data/raw/fer_tpr/fer_transient.mp4" \
  -F "baseline_mode=personal" \
  -F "feature_backend=fer"
```

## Env

```env
PTFEA_REPO_ROOT=/home/md-rayhan/ptfea
PTFEA_PYTHON=/home/md-rayhan/ptfea/.venv/bin/python
PTFEA_ANALYZE_SCRIPT=/home/md-rayhan/ptfea/scripts/analyze_for_api.py
PTFEA_TIMEOUT=300
```
