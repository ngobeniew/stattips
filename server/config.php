<?php
/**
 * StatTips Football Prediction System - Configuration
 *
 * ⚠️  REPLACE THESE URLS WITH YOUR ACTUAL BETTING SITE URLS
 * These are placeholder URLs - update them before running fetch_odds.php
 *
 * ⚠️  REPLACE API_FOOTBALL_KEY WITH YOUR ACTUAL API KEY
 * Get your key at: https://www.api-football.com/
 */

// ============================================================
// BETTING ODDS URLs
// ⚠️ UPDATE THESE with your actual betting data source URLs
// Each URL should return JSON: {events:[], markets:[], outcomes:[], prices:[]}
// ============================================================
$BETTING_URLS = [
    'premier_league' => '',

    'bundesliga'     => '',

    'la_liga'        => '',


    'ligue_1'        => 'https://www.betway.co.za/sportsapi/br/v1/BetBook/Filtered/?countryCode=ZA&sportId=soccer&Skip=0&Take=20&cultureCode=en-US&isEsport=false&boostedOnly=false&SortOrder=League&marketTypes=%5BWin%2FDraw%2FWin%5D&marketTypes=%5BBoth%20Teams%20To%20Score%5D&marketTypes=%5BDouble%20Chance%5D&marketTypes=%5BDraw%20No%20Bet%5D&marketTypes=Total%20Goals&marketTypes=Last%20Goal&marketTypes=Booking%201X2&marketTypes=Corner%201X2&marketTypes=Sending%20Off&marketTypes=%5BTotal%20Goals%5D%20%5BOdd%2FEven%5D&RegionAndLeagueIds[0].regionId=france&RegionAndLeagueIds[0].leagueId=ligue-1',


    'eredivisie'     => '',

    'super_lig'      => '',
];

// ============================================================
// API-FOOTBALL Configuration
// ⚠️ UPDATE the API key below with your real key
// ============================================================
define('API_FOOTBALL_KEY', getenv('API_FOOTBALL_KEY') ?: '');
define('API_FOOTBALL_BASE', 'https://v3.football.api-sports.io');

// League ID mappings for API-Football
$LEAGUE_IDS = [
    'premier_league' => 39,
    'bundesliga'     => 78,
    'la_liga'        => 140,
    'ligue_1'        => 61,
    'eredivisie'     => 88,
    'super_lig'      => 203,
];

// Display names for leagues
$LEAGUE_NAMES = [
    'premier_league' => 'Premier League',
    'bundesliga'     => 'Bundesliga',
    'la_liga'        => 'La Liga',
    'ligue_1'        => 'Ligue 1',
    'eredivisie'     => 'Eredivisie',
    'super_lig'      => 'Süper Lig',
];

// Current season
define('CURRENT_SEASON', 2025);

// ============================================================
// Directory paths
// ============================================================
define('BASE_DIR', __DIR__);
define('DATA_DIR', BASE_DIR . '/data');
define('ODDS_DIR', DATA_DIR . '/odds');
define('FIXTURES_DIR', DATA_DIR . '/fixtures');
define('TEAM_STATS_DIR', DATA_DIR . '/team_stats');
define('PREDICTIONS_DIR', DATA_DIR . '/predictions');
define('HISTORY_DIR', DATA_DIR . '/history');

// Auto-create directories if they don't exist
$dirs = [DATA_DIR, ODDS_DIR, FIXTURES_DIR, TEAM_STATS_DIR, PREDICTIONS_DIR, HISTORY_DIR];
foreach ($dirs as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
}

// ============================================================
// Helper: Check if betting URLs are still placeholders
// ============================================================
function areBettingUrlsPlaceholder(): bool
{
    global $BETTING_URLS;
    foreach ($BETTING_URLS as $url) {
        if (strpos($url, 'example-betting-api.com') !== false) {
            return true;
        }
    }
    return false;
}

// ============================================================
// Helper: Make API-Football request using cURL
// ============================================================
function apiFootballRequest(string $endpoint, array $params = []): ?array
{
    $url = API_FOOTBALL_BASE . $endpoint;
    if (!empty($params)) {
        $url .= '?' . http_build_query($params);
    }

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => [
            'x-apisports-key: ' . API_FOOTBALL_KEY,
        ],
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error    = curl_error($ch);
    curl_close($ch);

    if ($error) {
        echo "   ❌ cURL error: {$error}\n";
        return null;
    }
    if ($httpCode !== 200) {
        echo "   ❌ HTTP {$httpCode} returned\n";
        return null;
    }

    $data = json_decode($response, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        echo "   ❌ Invalid JSON response\n";
        return null;
    }

    return $data;
}

// ============================================================
// Helper: Format bytes into human-readable size
// ============================================================
function formatBytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }
    return number_format($bytes / 1024, 2) . ' KB';
}
