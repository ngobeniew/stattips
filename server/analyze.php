<?php
/**
 * Analyze - Main prediction generation script
 *
 * Processes fixtures, loads team stats and odds, runs analysis,
 * and saves predictions to /data/predictions/{date}.json
 *
 * Run this AFTER: fetch_odds.php, fetch_fixtures.php, fetch_team_stats.php
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/analyzer.php';

echo "\n";
echo "🔮 Starting match analysis - " . date('Y-m-d H:i:s') . "\n";
echo str_repeat('=', 60) . "\n";

// -------------------------------------------------------
// Load all odds data (if available)
// -------------------------------------------------------
$allOdds = [];
$oddsAvailable = false;

echo "\n📊 Loading odds data...\n";

foreach ($BETTING_URLS as $leagueKey => $url) {
    $oddsFile = ODDS_DIR . "/{$leagueKey}.json";
    if (file_exists($oddsFile)) {
        $raw = json_decode(file_get_contents($oddsFile), true);
        if ($raw) {
            $allOdds[$leagueKey] = parseOddsData($raw);
            $eventCount = count($allOdds[$leagueKey]);
            echo "   ✅ {$leagueKey}: {$eventCount} events loaded\n";
            $oddsAvailable = true;
        }
    }
}

if (!$oddsAvailable) {
    echo "   ⚠️  No odds data available. Running stats-only analysis.\n";
    echo "   Run fetch_odds.php first, or update URLs in config.php.\n";
}

// -------------------------------------------------------
// Process fixture files
// -------------------------------------------------------
$fixtureFiles = glob(FIXTURES_DIR . '/*.json');
if (empty($fixtureFiles)) {
    echo "\n  ❌ No fixture files found in /data/fixtures/\n";
    echo "  Run fetch_fixtures.php first.\n\n";
    exit(1);
}

// Sort by date
sort($fixtureFiles);

$totalPredictions = 0;
$totalMatches     = 0;
$skipped          = 0;

foreach ($fixtureFiles as $fixtureFile) {
    $data = json_decode(file_get_contents($fixtureFile), true);
    if (!$data || empty($data['fixtures'])) {
        continue;
    }

    $date     = $data['date'];
    $fixtures = $data['fixtures'];

    echo "\n" . str_repeat('-', 60) . "\n";
    echo "📅 Processing: {$date} (" . count($fixtures) . " matches)\n";
    echo str_repeat('-', 60) . "\n";

    $datePredictions = [];

    foreach ($fixtures as $fixture) {
        $homeTeam  = $fixture['home_team'];
        $awayTeam  = $fixture['away_team'];
        $homeId    = $fixture['home_id'];
        $awayId    = $fixture['away_id'];
        $leagueId  = $fixture['league_id'];
        $leagueKey = $fixture['league_key'] ?? null;
        $league    = $fixture['league'];

        $totalMatches++;

        echo "\n   ⚽ {$homeTeam} vs {$awayTeam} ({$league})\n";

        // Load home team stats
        $homeStatsFile = TEAM_STATS_DIR . "/team_{$homeId}_league_{$leagueId}.json";
        $homeStats     = null;
        if (file_exists($homeStatsFile)) {
            $homeStats = json_decode(file_get_contents($homeStatsFile), true);
        } else {
            echo "      ⚠️  No stats for home team (ID: {$homeId})\n";
        }

        // Load away team stats
        $awayStatsFile = TEAM_STATS_DIR . "/team_{$awayId}_league_{$leagueId}.json";
        $awayStats     = null;
        if (file_exists($awayStatsFile)) {
            $awayStats = json_decode(file_get_contents($awayStatsFile), true);
        } else {
            echo "      ⚠️  No stats for away team (ID: {$awayId})\n";
        }

        // Find matching odds
        $matchOdds = null;
        if ($leagueKey && isset($allOdds[$leagueKey])) {
            $matchOdds = matchOddsByTeams($homeTeam, $awayTeam, $allOdds[$leagueKey]);
            if ($matchOdds) {
                echo "      📊 Odds data found\n";
            }
        }

        // Skip if no data at all
        if (!$homeStats && !$awayStats) {
            echo "      ⏭️  Skipped - no data available\n";
            $skipped++;
            continue;
        }

        // Run analysis
        try {
            $result = analyzeMatch($fixture, $homeStats, $awayStats, $matchOdds);

            $prediction = [
                'fixture_id' => $fixture['fixture_id'],
                'home_team'  => $homeTeam,
                'away_team'  => $awayTeam,
                'league'     => $league,
                'kick_off'   => $fixture['kick_off'] ?? null,
                'prediction' => $result['prediction'],
                'confidence' => $result['confidence'],
                'odds'       => $result['odds'],
                'reason'     => $result['reason'],
                'details'    => $result['details'],
            ];

            $datePredictions[] = $prediction;
            $totalPredictions++;

            $oddsStr = $result['odds'] ? " @ {$result['odds']}" : '';
            echo "      🎯 {$result['prediction']} ({$result['confidence']}%{$oddsStr})\n";
            echo "      💡 {$result['reason']}\n";

        } catch (Exception $e) {
            echo "      ❌ Analysis failed: {$e->getMessage()}\n";
            $skipped++;
        }
    }

    // Save predictions for this date
    $output = [
        'date'              => $date,
        'generated_at'      => gmdate('Y-m-d\TH:i:s\Z'),
        'total_predictions' => count($datePredictions),
        'odds_available'    => $oddsAvailable,
        'predictions'       => $datePredictions,
    ];

    $predFile = PREDICTIONS_DIR . "/{$date}.json";
    file_put_contents($predFile, json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    echo "\n   💾 Saved " . count($datePredictions) . " predictions to /data/predictions/{$date}.json\n";
}

echo "\n" . str_repeat('=', 60) . "\n";
echo "📈 ANALYSIS SUMMARY\n";
echo "   📅 Dates processed: " . count($fixtureFiles) . "\n";
echo "   ⚽ Total matches: {$totalMatches}\n";
echo "   🎯 Predictions generated: {$totalPredictions}\n";
echo "   ⏭️  Skipped: {$skipped}\n";
echo "   📊 Odds data: " . ($oddsAvailable ? 'Available' : 'Not available (stats-only)') . "\n";
echo "✅ Done! Predictions saved to: /data/predictions/\n\n";
