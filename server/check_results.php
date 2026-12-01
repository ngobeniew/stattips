<?php

/**
 * Check Results - Evening verification script
 * 
 * Fetches final match results from API-Football
 * Compares with predictions
 * Updates win streaks, units, and accuracy stats
 * 
 * Run this at 11 PM daily via cron
 */

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/config.php';

use GuzzleHttp\Client;

$client = new Client([
    'timeout' => 30,
    'verify' => false
]);

echo "🌙 Starting results check - " . date('Y-m-d H:i:s') . "\n";
echo str_repeat("=", 60) . "\n\n";

$today = date('Y-m-d');
$predictionsFile = PREDICTIONS_DIR . "/{$today}.json";

// Check if predictions file exists
if (!file_exists($predictionsFile)) {
    echo "❌ No predictions file found for {$today}\n";
    exit;
}

// Load predictions
$predictionsData = json_decode(file_get_contents($predictionsFile), true);
echo "📊 Loaded {$predictionsData['total_predictions']} predictions\n\n";

// ==========================================
// FETCH TODAY'S RESULTS FROM API-FOOTBALL
// ==========================================

echo "📥 Fetching results from API-Football...\n";

$results = [];
$matchesChecked = 0;

try {
    $response = $client->get(API_FOOTBALL_URL . '/fixtures', [
        'headers' => [
            'x-rapidapi-key' => API_FOOTBALL_KEY
        ],
        'query' => [
            'date' => $today,
            'status' => 'FT'  // Full Time only
        ]
    ]);
    
    $data = json_decode($response->getBody(), true);
    
    foreach ($data['response'] as $match) {
        $fixtureId = $match['fixture']['id'];
        $results[$fixtureId] = [
            'home_team' => $match['teams']['home']['name'],
            'away_team' => $match['teams']['away']['name'],
            'home_score' => $match['goals']['home'],
            'away_score' => $match['goals']['away'],
            'total_goals' => $match['goals']['home'] + $match['goals']['away'],
            'winner' => $match['teams']['home']['winner'] ? 'home' : 
                       ($match['teams']['away']['winner'] ? 'away' : 'draw')
        ];
        $matchesChecked++;
    }
    
    echo "✅ Found {$matchesChecked} finished matches\n\n";
    
} catch (Exception $e) {
    echo "❌ Error fetching results: {$e->getMessage()}\n";
    exit;
}

// ==========================================
// COMPARE PREDICTIONS WITH RESULTS
// ==========================================

echo "🔍 Comparing predictions with results...\n\n";

$correct = 0;
$wrong = 0;
$pending = 0;
$totalUnits = 0;

foreach ($predictionsData['predictions'] as &$pred) {
    $fixtureId = $pred['fixture_id'];
    
    // Check if result is available
    if (!isset($results[$fixtureId])) {
        $pred['result'] = 'pending';
        $pending++;
        echo "⏰ {$pred['home_team']} vs {$pred['away_team']}: Pending\n";
        continue;
    }
    
    $result = $results[$fixtureId];
    $predictionType = $pred['prediction'];
    $isCorrect = false;
    
    // Check if prediction was correct based on type
    if ($predictionType === 'Home Win') {
        $isCorrect = $result['winner'] === 'home';
    } 
    elseif ($predictionType === 'Away Win') {
        $isCorrect = $result['winner'] === 'away';
    } 
    elseif ($predictionType === 'Draw') {
        $isCorrect = $result['winner'] === 'draw';
    } 
    elseif ($predictionType === 'Over 2.5' || $predictionType === 'Over 2.5 Goals') {
        $isCorrect = $result['total_goals'] > 2.5;
    } 
    elseif ($predictionType === 'Under 2.5' || $predictionType === 'Under 2.5 Goals') {
        $isCorrect = $result['total_goals'] < 2.5;
    } 
    elseif ($predictionType === 'BTTS Yes') {
        $isCorrect = $result['home_score'] > 0 && $result['away_score'] > 0;
    } 
    elseif ($predictionType === 'BTTS No') {
        $isCorrect = $result['home_score'] === 0 || $result['away_score'] === 0;
    }
    
    // Calculate units won/lost
    $unitsChange = 0;
    if ($isCorrect) {
        // Win: stake × odds (assuming 10 unit stake)
        $odds = $pred['odds'] ?? 2.0;
        $unitsChange = 10 * ($odds - 1); // Profit only
    } else {
        // Loss: -10 units
        $unitsChange = -10;
    }
    
    // Update prediction
    $pred['actual_result'] = $result;
    $pred['result'] = $isCorrect ? 'correct' : 'wrong';
    $pred['units_change'] = $unitsChange;
    
    if ($isCorrect) {
        $correct++;
        $totalUnits += $unitsChange;
        echo "✅ {$pred['home_team']} vs {$pred['away_team']}: CORRECT (+{$unitsChange} units)\n";
        echo "   Predicted: {$predictionType} | Result: {$result['home_score']}-{$result['away_score']}\n";
    } else {
        $wrong++;
        $totalUnits += $unitsChange;
        echo "❌ {$pred['home_team']} vs {$pred['away_team']}: WRONG ({$unitsChange} units)\n";
        echo "   Predicted: {$predictionType} | Result: {$result['home_score']}-{$result['away_score']}\n";
    }
}

$checkedTotal = $correct + $wrong;
$accuracy = $checkedTotal > 0 ? ($correct / $checkedTotal * 100) : 0;

echo "\n" . str_repeat("=", 60) . "\n";
echo "📈 RESULTS SUMMARY\n";
echo str_repeat("=", 60) . "\n";
echo "✅ Correct: {$correct}\n";
echo "❌ Wrong: {$wrong}\n";
echo "⏰ Pending: {$pending}\n";
echo "📊 Accuracy: " . number_format($accuracy, 1) . "%\n";
echo "💰 Units: " . ($totalUnits >= 0 ? '+' : '') . number_format($totalUnits, 1) . " units\n";
echo str_repeat("=", 60) . "\n\n";

// ==========================================
// SAVE HISTORY
// ==========================================

echo "💾 Saving to history...\n";

$historyFile = HISTORY_DIR . "/{$today}.json";

$historyData = [
    'date' => $today,
    'checked_at' => date('c'),
    'total_predictions' => $predictionsData['total_predictions'],
    'checked' => $checkedTotal,
    'correct' => $correct,
    'wrong' => $wrong,
    'pending' => $pending,
    'accuracy' => $accuracy,
    'units_change' => $totalUnits,
    'predictions' => $predictionsData['predictions']
];

file_put_contents($historyFile, json_encode($historyData, JSON_PRETTY_PRINT));
echo "✅ Saved to {$historyFile}\n\n";

// ==========================================
// UPDATE OVERALL STATS
// ==========================================

echo "📊 Updating overall stats...\n";

if (file_exists(STATS_FILE)) {
    $stats = json_decode(file_get_contents(STATS_FILE), true);
} else {
    $stats = [
        'total_predictions' => 0,
        'total_checked' => 0,
        'total_correct' => 0,
        'overall_accuracy' => 0,
        'total_units' => 0,
        'current_streak' => 0,
        'best_streak' => 0,
        'daily_accuracies' => [],
        'last_updated' => null
    ];
}

// Update counts
$stats['total_predictions'] += $predictionsData['total_predictions'];
$stats['total_checked'] += $checkedTotal;
$stats['total_correct'] += $correct;
$stats['overall_accuracy'] = $stats['total_checked'] > 0 ? 
    ($stats['total_correct'] / $stats['total_checked'] * 100) : 0;
$stats['total_units'] += $totalUnits;

// Update streak
if ($accuracy >= 50) {
    // If majority correct today, increment streak
    $stats['current_streak']++;
    if ($stats['current_streak'] > $stats['best_streak']) {
        $stats['best_streak'] = $stats['current_streak'];
    }
} else {
    // Reset streak if bad day
    $stats['current_streak'] = 0;
}

// Add daily accuracy
$stats['daily_accuracies'][] = [
    'date' => $today,
    'accuracy' => $accuracy,
    'units' => $totalUnits,
    'correct' => $correct,
    'total' => $checkedTotal
];

// Keep only last 30 days
if (count($stats['daily_accuracies']) > 30) {
    $stats['daily_accuracies'] = array_slice($stats['daily_accuracies'], -30);
}

$stats['last_updated'] = date('c');

file_put_contents(STATS_FILE, json_encode($stats, JSON_PRETTY_PRINT));

echo "✅ Overall accuracy: " . number_format($stats['overall_accuracy'], 1) . "%\n";
echo "🔥 Current streak: {$stats['current_streak']} days\n";
echo "💰 Total units: " . ($stats['total_units'] >= 0 ? '+' : '') . number_format($stats['total_units'], 1) . "\n";

echo "\n✅ Done!\n";

?>
