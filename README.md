# StatTips

StatTips is a PHP backend for football match analysis. It combines fixtures, team form, and odds to generate predictions and serves the results through a JSON API.

## What I built

- Fetch scripts for football fixtures, team statistics, and odds feeds.
- An analysis pipeline that matches odds to fixtures, evaluates team form, and ranks predictions.
- API endpoints for predictions, tracked results, history, and available prediction dates.

## Run locally

Requirements are PHP 8+, Composer, and an API-Football key for fetching live fixtures and team statistics.

```powershell
cd server
composer install
$env:API_FOOTBALL_KEY = 'your-key'
php fetch_fixtures.php
php fetch_team_stats.php
php analyze.php
php -S localhost:8000
```

For odds, set the league feed URLs in `server/config.php` and run `php fetch_odds.php` before analysis. Check the configured season for the fixtures you want to analyze. The fetch scripts write their output under `server/data/`.

| Request | Result |
| --- | --- |
| `GET /api.php?action=dates` | Available prediction dates |
| `GET /api.php?action=predictions&date=YYYY-MM-DD` | Predictions for a date |
| `GET /api.php?action=history&date=YYYY-MM-DD` | Saved results for a date |
| `GET /api.php?action=stats` | Tracked result statistics |