<?php
/**
 * Fetch Fixtures - Downloads match fixtures from API-Football
 *
 * Fetches fixtures for today + next 3 days across all configured leagues.
 * Saves combined fixtures per date to /data/fixtures/{date}.json
 */

require_once __DIR__ . '/config.php';

echo "\n";
echo "📅 Starting fixture fetching - " . date('Y-m-d H:i:s') . "\n";
echo str_repeat('=', 60) . "\n";

// Check API key
if (API_FOOTBALL_KEY === 'YOUR_API_FOOTBALL_KEY_HERE') {
    echo "\n  ⚠️  WARNING: API-Football key is not configured!\n";
    echo "  Please update API_FOOTBALL_KEY in config.php with your actual key.\n";
    echo "  Get a key at: https://www.api-football.com/\n\n";
    exit(1);
}

// Generate date range: today + next 3 days
$dates = [];
for ($i = 0; $i < 4; $i++) {
    $dates[] = date('Y-m-d', strtotime("+{$i} days"));
}

echo "\n📆 Date range: {$dates[0]} to {$dates[3]}\n";
echo "🏆 Leagues: " . count($LEAGUE_IDS) . " configured\n\n";

$totalFixtures = 0;
$totalRequests = 0;

foreach ($dates as $date) {
    echo str_repeat('-', 60) . "\n";
    echo "📅 Date: {$date}\n";
    echo str_repeat('-', 60) . "\n";

    $dayFixtures = [];

    foreach ($LEAGUE_IDS as $leagueKey => $leagueId) {
        $leagueName = $LEAGUE_NAMES[$leagueKey] ?? $leagueKey;

        echo "   🏆 {$leagueName} (ID: {$leagueId})... ";

        $data = apiFootballRequest('/fixtures', [
            'league' => $leagueId,
            'season' => CURRENT_SEASON,
            'date' => $date,
        ]);

        $totalRequests++;

        if ($data === null) {
            echo "❌ Failed\n";
            continue;
        }

        // Check for API errors
        if (!empty($data['errors'])) {
            $errMsg = is_array($data['errors'])
                ? implode(', ', array_values($data['errors']))
                : $data['errors'];
            echo "❌ API error: {$errMsg}\n";
            continue;
        }

        $fixtures = $data['response'] ?? [];
        $count = count($fixtures);

        // Extract relevant fixture data
        foreach ($fixtures as $fix) {
            $dayFixtures[] = [
                'fixture_id' => $fix['fixture']['id'] ?? null,
                'home_team' => $fix['teams']['home']['name'] ?? 'Unknown',
                'home_id' => $fix['teams']['home']['id'] ?? null,
                'home_logo' => $fix['teams']['home']['logo'] ?? null,        // ← ADD THIS LINE
                'away_team' => $fix['teams']['away']['name'] ?? 'Unknown',
                'away_id' => $fix['teams']['away']['id'] ?? null,
                'away_logo' => $fix['teams']['away']['logo'] ?? null,        // ← ADD THIS LINE
                'league' => $fix['league']['name'] ?? $leagueName,
                'league_id' => $fix['league']['id'] ?? $leagueId,
                'league_key' => $leagueKey,
                'league_logo' => $fix['league']['logo'] ?? null,               // ← ADD THIS LINE
                'date' => $date,
                'timestamp' => $fix['fixture']['timestamp'] ?? null,
                'kick_off' => $fix['fixture']['date'] ?? null,
            ];
        }

        echo "✅ {$count} fixture(s)\n";
        $totalFixtures += $count;

        // Rate limit: avoid hitting API limits
        usleep(300000); // 0.3s delay
    }

    // Save all fixtures for this date
    $output = [
        'date' => $date,
        'fetched_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'total' => count($dayFixtures),
        'fixtures' => $dayFixtures,
    ];

    $filePath = FIXTURES_DIR . "/{$date}.json";
    file_put_contents($filePath, json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    echo "\n   💾 Saved " . count($dayFixtures) . " fixtures to /data/fixtures/{$date}.json\n\n";
}

echo str_repeat('=', 60) . "\n";
echo "📈 SUMMARY\n";
echo "   📅 Dates processed: " . count($dates) . "\n";
echo "   ⚽ Total fixtures: {$totalFixtures}\n";
echo "   🌐 API requests made: {$totalRequests}\n";
echo "✅ Done! Fixtures saved to: /data/fixtures/\n\n";
