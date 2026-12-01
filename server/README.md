# Football Betting Tipster - Backend System

## Setup Instructions

### 1. Install Dependencies

```bash
cd server
composer install
```

### 2. Configure API Keys & URLs

Edit `config.php`:

**Lines 18-25: Update Betting URLs** (REQUIRED)
```php
$BETTING_URLS = [
    'premier_league' => 'YOUR_ACTUAL_URL_HERE',
    'bundesliga'     => 'YOUR_ACTUAL_URL_HERE',
    'la_liga'        => 'YOUR_ACTUAL_URL_HERE',
    'ligue_1'        => 'YOUR_ACTUAL_URL_HERE',
    'eredivisie'     => 'YOUR_ACTUAL_URL_HERE',
    'super_lig'      => 'YOUR_ACTUAL_URL_HERE',
];
```

Each URL should return JSON with this structure:
```json
{
  "events": [{"eventId": 123, "homeTeam": "...", "awayTeam": "..."}],
  "markets": [{"marketId": "...", "eventId": 123, "displayName": "1X2"}],
  "outcomes": [{"outcomeId": 456, "marketId": "...", "displayName": "TeamName"}],
  "prices": [{"outcomeId": 456, "priceDecimal": 1.46}]
}
```

**Line 31: Update API-Football Key** (REQUIRED for fixtures & stats)
```php
define('API_FOOTBALL_KEY', 'your_api_key_here');
```

Get your key at: https://www.api-football.com/

### 3. Test Locally

Run scripts in order:
```bash
php fetch_odds.php        # Fetch betting odds
php fetch_fixtures.php    # Fetch next 4 days fixtures
php fetch_team_stats.php  # Fetch team statistics
php analyze.php           # Generate predictions
```

Check `/data/` folders for output files.

### 4. Deploy to VPS

```bash
git init
git add .
git commit -m "Initial commit"
git push origin main
```

### 5. Set Up Cron Jobs

On your VPS:
```bash
crontab -e
```

Add:
```
# Morning analysis - 6 AM daily
0 6 * * * cd /path/to/server && php fetch_odds.php && php fetch_fixtures.php && php fetch_team_stats.php && php analyze.php

# Evening results check - 11 PM daily
0 23 * * * cd /path/to/server && php check_results.php
```

## File Structure

```
server/
├── config.php              - Configuration (URLs, API keys, paths)
├── fetch_odds.php          - Fetch betting odds from URLs
├── fetch_fixtures.php      - Fetch fixtures from API-Football
├── fetch_team_stats.php    - Fetch team statistics from API-Football
├── analyzer.php            - Analysis logic and helper functions
├── analyze.php             - Main prediction generation script
├── composer.json           - PHP dependencies
├── README.md               - This file
└── data/
    ├── odds/               - Betting odds JSON files
    ├── fixtures/           - Match fixtures by date
    ├── team_stats/         - Team statistics (cached 24h)
    ├── predictions/        - Generated predictions
    └── history/            - Results verification
```

## How It Works

1. **fetch_odds.php** - Downloads odds from your betting data source URLs. Each league is saved as a separate JSON file.

2. **fetch_fixtures.php** - Queries API-Football for fixtures across 6 leagues for the next 4 days. Saves combined fixtures per date.

3. **fetch_team_stats.php** - Reads fixture files to identify teams, then fetches season statistics for each team. Results are cached for 24 hours.

4. **analyze.php** - Loads fixtures, team stats, and odds. Runs three analyses per match:
   - **1X2 (Match Result)** - Based on home/away win rates and recent form
   - **Over/Under 2.5** - Based on combined average goals
   - **BTTS** - Based on scoring and defensive records
   - **Odds Validation** - Boosts confidence when odds align with prediction

   The highest-confidence prediction is selected as the primary tip.

## Leagues Covered

| League | API-Football ID |
|--------|----------------|
| Premier League | 39 |
| Bundesliga | 78 |
| La Liga | 140 |
| Ligue 1 | 61 |
| Eredivisie | 88 |
| Super Lig | 203 |

## Troubleshooting

**Error: "URLs are placeholder"**
- Update `$BETTING_URLS` in `config.php` with your actual betting data source URLs

**Error: "API key invalid"**
- Update `API_FOOTBALL_KEY` in `config.php` with your real API-Football key

**No predictions generated**
- Check `/data/fixtures/` has files (run `fetch_fixtures.php` first)
- Check `/data/team_stats/` has files (run `fetch_team_stats.php` first)
- Run scripts in order: odds -> fixtures -> stats -> analyze

**Odds data not loading**
- Check `/data/odds/` has JSON files
- Verify your betting URLs return valid JSON with `events`, `markets`, `outcomes`, `prices` arrays

**Stats-only mode**
- The system works without odds data. Predictions will be generated using team statistics only, but without odds-based confidence boosts.
