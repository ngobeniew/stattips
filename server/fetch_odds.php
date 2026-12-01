<?php
/**
 * Fetch Odds - Downloads betting odds from configured URLs
 *
 * Reads betting URLs from config.php, fetches JSON odds data,
 * and saves each league's odds to /data/odds/{league}.json
 *
 * Expected JSON structure from each URL:
 * {events: [], markets: [], outcomes: [], prices: []}
 */

require_once __DIR__ . '/config.php';

echo "\n";
echo "🎲 Starting odds fetching - " . date('Y-m-d H:i:s') . "\n";
echo str_repeat('=', 60) . "\n";

// Check if URLs are still placeholders
if (areBettingUrlsPlaceholder()) {
    echo "\n";
    echo "  ⚠️  WARNING: You're using placeholder URLs!\n";
    echo "  Please update \$BETTING_URLS in config.php with your actual betting site URLs.\n";
    echo "  The system will continue, but odds fetching will likely fail.\n";
    echo "\n";
    echo str_repeat('-', 60) . "\n";
}

$successful = 0;
$failed     = 0;
$urlsUsed   = [];

foreach ($BETTING_URLS as $leagueKey => $url) {
    $displayName = strtoupper(str_replace('_', ' ', $leagueKey));

    echo "\n📥 Fetching: {$displayName}\n";
    echo "   URL: {$url}\n";

    try {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'StatTips/1.0',
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new Exception("cURL error: {$error}");
        }

        if ($httpCode !== 200) {
            throw new Exception("HTTP {$httpCode} returned");
        }

        // Validate JSON structure
        $data = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("Invalid JSON: " . json_last_error_msg());
        }

        // Save raw JSON to file
        $filePath = ODDS_DIR . "/{$leagueKey}.json";
        file_put_contents($filePath, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        // Calculate stats
        $fileSize   = filesize($filePath);
        $eventCount = isset($data['events']) ? count($data['events']) : 0;

        echo "   ✅ SUCCESS - Saved to /data/odds/{$leagueKey}.json\n";
        echo "   📊 File size: " . formatBytes($fileSize) . " | Events: {$eventCount}\n";

        $successful++;
        $urlsUsed[] = $leagueKey;

    } catch (Exception $e) {
        echo "   ❌ FAILED - {$e->getMessage()}\n";
        $failed++;
    }

    // Rate limit: 0.5 second delay between requests
    usleep(500000);
}

echo "\n" . str_repeat('=', 60) . "\n";
echo "📈 SUMMARY: ✅ {$successful} successful | ❌ {$failed} failed\n";

// Save fetch metadata
$metadata = [
    'last_fetch'  => gmdate('Y-m-d\TH:i:s\Z'),
    'successful'  => $successful,
    'failed'      => $failed,
    'urls_used'   => $urlsUsed,
    'placeholder' => areBettingUrlsPlaceholder(),
];

$metaPath = ODDS_DIR . '/fetch_metadata.json';
file_put_contents($metaPath, json_encode($metadata, JSON_PRETTY_PRINT));

if ($successful > 0) {
    echo "✅ Done! All files saved to: /data/odds/\n";
} else {
    echo "⚠️  No odds data was fetched. Update your URLs in config.php.\n";
}
echo "\n";
