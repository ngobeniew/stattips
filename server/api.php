<?php

/**
 * REST API for Android App
 * 
 * Endpoints:
 * - GET /api.php?action=predictions&date=2026-02-14&leagues=BL,PL
 * - GET /api.php?action=stats
 * - GET /api.php?action=history&date=2026-02-14
 * - GET /api.php?action=dates (get available prediction dates)
 */

require __DIR__ . '/config.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'predictions':
            getPredictions();
            break;
        
        case 'stats':
            getStats();
            break;
        
        case 'history':
            getHistory();
            break;
        
        case 'dates':
            getAvailableDates();
            break;
        
        default:
            sendError('Invalid action. Available: predictions, stats, history, dates', 400);
            break;
    }
} catch (Exception $e) {
    sendError('Server error: ' . $e->getMessage(), 500);
}

// ==========================================
// ENDPOINT: Get Predictions
// ==========================================

function getPredictions() {
    $date = $_GET['date'] ?? date('Y-m-d');
    $leagues = isset($_GET['leagues']) ? explode(',', $_GET['leagues']) : [];
    
    $predictionsFile = PREDICTIONS_DIR . "/{$date}.json";
    
    if (!file_exists($predictionsFile)) {
        sendError("No predictions available for {$date}", 404);
        return;
    }
    
    $data = json_decode(file_get_contents($predictionsFile), true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        sendError('Invalid predictions data', 500);
        return;
    }
    
    // Filter by leagues if specified
    if (!empty($leagues) && isset($data['predictions'])) {
        $data['predictions'] = array_filter($data['predictions'], function($pred) use ($leagues) {
            return in_array($pred['league_key'] ?? '', $leagues);
        });
        $data['predictions'] = array_values($data['predictions']); // Re-index
        $data['total_predictions'] = count($data['predictions']);
    }
    
    sendSuccess($data);
}

// ==========================================
// ENDPOINT: Get Overall Stats
// ==========================================

function getStats() {
    if (!file_exists(filename: STATS_FILE)) {
        sendError('No stats available yet', 404);
        return;
    }
    
    $stats = json_decode(file_get_contents(STATS_FILE), true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        sendError('Invalid stats data', 500);
        return;
    }
    
    sendSuccess($stats);
}

// ==========================================
// ENDPOINT: Get History for Specific Date
// ==========================================

function getHistory() {
    $date = $_GET['date'] ?? date('Y-m-d');
    
    $historyFile = HISTORY_DIR . "/{$date}.json";
    
    if (!file_exists($historyFile)) {
        sendError("No history available for {$date}", 404);
        return;
    }
    
    $history = json_decode(file_get_contents($historyFile), true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        sendError('Invalid history data', 500);
        return;
    }
    
    sendSuccess($history);
}

// ==========================================
// ENDPOINT: Get Available Dates
// ==========================================

function getAvailableDates() {
    $type = $_GET['type'] ?? 'predictions'; // 'predictions' or 'history'
    
    $dir = $type === 'history' ? HISTORY_DIR : PREDICTIONS_DIR;
    
    if (!is_dir($dir)) {
        sendError('Directory not found', 404);
        return;
    }
    
    $files = glob($dir . '/*.json');
    $dates = [];
    
    foreach ($files as $file) {
        $basename = basename($file, '.json');
        // Check if it's a date format (YYYY-MM-DD)
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $basename)) {
            $dates[] = $basename;
        }
    }
    
    rsort($dates); // Most recent first
    
    sendSuccess([
        'type' => $type,
        'count' => count($dates),
        'dates' => $dates
    ]);
}

// ==========================================
// HELPER FUNCTIONS
// ==========================================

function sendSuccess($data) {
    echo json_encode([
        'success' => true,
        'data' => $data,
        'timestamp' => date('c')
    ], JSON_PRETTY_PRINT);
}

function sendError($message, $code = 400) {
    http_response_code($code);
    echo json_encode([
        'success' => false,
        'error' => $message,
        'timestamp' => date('c')
    ], JSON_PRETTY_PRINT);
}

?>
