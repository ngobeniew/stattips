<?php
/**
 * Fetch Team Stats - Downloads team statistics from API-Football
 *
 * Reads fixture files to find unique teams, then fetches statistics
 * for each team. Caches results for 24 hours to avoid redundant calls.
 *
 * Stats saved to: /data/team_stats/team_{id}_league_{leagueId}.json
 */

require_once __DIR__ . '/config.php';

echo "\n";
echo "⚽ Starting team stats fetching - " . date('Y-m-d H:i:s') . "\n";
echo str_repeat('=', 60) . "\n";

// Check API key
if (API_FOOTBALL_KEY === 'YOUR_API_FOOTBALL_KEY_HERE') {
    echo "\n  ⚠️  WARNING: API-Football key is not configured!\n";
    echo "  Please update API_FOOTBALL_KEY in config.php with your actual key.\n\n";
    exit(1);
}

// Read all fixture files and extract unique teams
$fixtureFiles = glob(FIXTURES_DIR . '/*.json');
if (empty($fixtureFiles)) {
    echo "\n  ❌ No fixture files found in /data/fixtures/\n";
    echo "  Run fetch_fixtures.php first.\n\n";
    exit(1);
}

echo "\n📂 Found " . count($fixtureFiles) . " fixture file(s)\n";

// Collect unique teams: [team_id => ['name' => ..., 'league_id' => ...]]
$teams = [];

foreach ($fixtureFiles as $file) {
    $data = json_decode(file_get_contents($file), true);
    if (!$data || empty($data['fixtures'])) {
        continue;
    }

    foreach ($data['fixtures'] as $fixture) {
        $homeId   = $fixture['home_id'] ?? null;
        $awayId   = $fixture['away_id'] ?? null;
        $leagueId = $fixture['league_id'] ?? null;

        if ($homeId && $leagueId) {
            $key = "{$homeId}_{$leagueId}";
            $teams[$key] = [
                'team_id'   => $homeId,
                'team_name' => $fixture['home_team'],
                'league_id' => $leagueId,
            ];
        }

        if ($awayId && $leagueId) {
            $key = "{$awayId}_{$leagueId}";
            $teams[$key] = [
                'team_id'   => $awayId,
                'team_name' => $fixture['away_team'],
                'league_id' => $leagueId,
            ];
        }
    }
}

echo "🏟️  Found " . count($teams) . " unique team(s) to fetch stats for\n\n";

$fetched = 0;
$cached  = 0;
$failed  = 0;

foreach ($teams as $team) {
    $teamId   = $team['team_id'];
    $leagueId = $team['league_id'];
    $teamName = $team['team_name'];

    $filePath = TEAM_STATS_DIR . "/team_{$teamId}_league_{$leagueId}.json";

    // Cache check: skip if file exists and is less than 24 hours old
    if (file_exists($filePath)) {
        $fileAge = time() - filemtime($filePath);
        if ($fileAge < 86400) { // 24 hours
            echo "   ♻️  {$teamName} (ID: {$teamId}) - Cached (" . round($fileAge / 3600, 1) . "h old)\n";
            $cached++;
            continue;
        }
    }

    echo "   ⚽ Fetching stats for {$teamName} (ID: {$teamId})... ";

    $data = apiFootballRequest('/teams/statistics', [
        'league' => $leagueId,
        'season' => CURRENT_SEASON,
        'team'   => $teamId,
    ]);

    if ($data === null || empty($data['response'])) {
        echo "❌ Failed\n";
        $failed++;
        usleep(300000);
        continue;
    }

    $stats = $data['response'];

    // Extract and structure the stats we need
    $extracted = [
        'team_id'    => $teamId,
        'team_name'  => $teamName,
        'league_id'  => $leagueId,
        'fetched_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'form'       => $stats['form'] ?? '',
        'fixtures'   => [
            'played' => [
                'home'  => (int) ($stats['fixtures']['played']['home'] ?? 0),
                'away'  => (int) ($stats['fixtures']['played']['away'] ?? 0),
                'total' => (int) ($stats['fixtures']['played']['total'] ?? 0),
            ],
            'wins' => [
                'home'  => (int) ($stats['fixtures']['wins']['home'] ?? 0),
                'away'  => (int) ($stats['fixtures']['wins']['away'] ?? 0),
                'total' => (int) ($stats['fixtures']['wins']['total'] ?? 0),
            ],
            'draws' => [
                'home'  => (int) ($stats['fixtures']['draws']['home'] ?? 0),
                'away'  => (int) ($stats['fixtures']['draws']['away'] ?? 0),
                'total' => (int) ($stats['fixtures']['draws']['total'] ?? 0),
            ],
            'loses' => [
                'home'  => (int) ($stats['fixtures']['loses']['home'] ?? 0),
                'away'  => (int) ($stats['fixtures']['loses']['away'] ?? 0),
                'total' => (int) ($stats['fixtures']['loses']['total'] ?? 0),
            ],
        ],
        'goals' => [
            'for' => [
                'average' => [
                    'home'  => (float) ($stats['goals']['for']['average']['home'] ?? 0),
                    'away'  => (float) ($stats['goals']['for']['average']['away'] ?? 0),
                    'total' => (float) ($stats['goals']['for']['average']['total'] ?? 0),
                ],
            ],
            'against' => [
                'average' => [
                    'home'  => (float) ($stats['goals']['against']['average']['home'] ?? 0),
                    'away'  => (float) ($stats['goals']['against']['average']['away'] ?? 0),
                    'total' => (float) ($stats['goals']['against']['average']['total'] ?? 0),
                ],
            ],
        ],
        'goals_under_over' => $stats['goals']['for']['under_over'] ?? null,
        'clean_sheet' => [
            'home'  => (int) ($stats['clean_sheet']['home'] ?? 0),
            'away'  => (int) ($stats['clean_sheet']['away'] ?? 0),
            'total' => (int) ($stats['clean_sheet']['total'] ?? 0),
        ],
    ];

    file_put_contents($filePath, json_encode($extracted, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    echo "✅\n";
    $fetched++;

    // Rate limit
    usleep(300000);
}

echo "\n" . str_repeat('=', 60) . "\n";
echo "📈 SUMMARY\n";
echo "   ✅ Fetched: {$fetched}\n";
echo "   ♻️  Cached:  {$cached}\n";
echo "   ❌ Failed:  {$failed}\n";
echo "✅ Done! Team stats saved to: /data/team_stats/\n\n";
