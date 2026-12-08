# El-3awatleya

AI-powered Arabic Job Portal & Career Assistant (PHP 8 + SQL Server + Python FastAPI ML Service).

## Structure
- `app/` — MVC Controllers, Models, Helpers (`MLService.php`), Views
- `config/` — App, Database, Mail configuration
- `database/` — SQL Server schema & ML integration migrations
- `ml/` — Unified ML Inference & Training (`api.py`, `cli_predict.py`, `engine.py`, `salary_utils.py`, `models/`, `fake_job/`, `notebooks/`, `data/`)
- `public/` — CSS, JS, images, uploads
- `routes/` — Web & AJAX routes
