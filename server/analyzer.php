<?php
/**
 * Analyzer - Match analysis and prediction logic
 *
 * Contains the core analysis functions for generating predictions
 * based on team statistics, form, and betting odds.
 */

/**
 * Calculate win rate percentage for a team
 *
 * @param array $fixtures Fixtures stats (wins, played, etc.)
 * @param string $venue 'home', 'away', or 'total'
 * @return float Win rate as percentage (0-100)
 */
function calculateWinRate(array $fixtures, string $venue = 'total'): float
{
    $played = $fixtures['played'][$venue] ?? 0;
    $wins   = $fixtures['wins'][$venue] ?? 0;

    if ($played === 0) {
        return 0.0;
    }

    return round(($wins / $played) * 100, 1);
}

/**
 * Analyze form string (e.g., "WWDLL") and return a points-based score
 * W=3pts, D=1pt, L=0pt - calculated over last 5 games
 *
 * @param string $formString e.g., "WWDLL"
 * @return array ['percentage' => float, 'wins' => int, 'draws' => int, 'losses' => int, 'points' => int]
 */
function analyzeForm(string $formString): array
{
    // Take last 5 characters
    $form = substr($formString, -5);
    $form = strtoupper($form);

    $wins   = substr_count($form, 'W');
    $draws  = substr_count($form, 'D');
    $losses = substr_count($form, 'L');
    $total  = strlen($form);

    if ($total === 0) {
        return ['percentage' => 0, 'wins' => 0, 'draws' => 0, 'losses' => 0, 'points' => 0];
    }

    $points    = ($wins * 3) + ($draws * 1) + ($losses * 0);
    $maxPoints = $total * 3;
    $pct       = round(($points / $maxPoints) * 100, 1);

    return [
        'percentage' => $pct,
        'wins'       => $wins,
        'draws'      => $draws,
        'losses'     => $losses,
        'points'     => $points,
    ];
}

/**
 * Parse odds data from the betting JSON structure
 * Converts {events, markets, outcomes, prices} into a usable lookup
 *
 * @param array $oddsData Raw odds JSON decoded
 * @return array Indexed by eventId => ['1x2' => ['home' => price, 'draw' => price, 'away' => price], ...]
 */
function parseOddsData(array $oddsData): array
{
    $events   = $oddsData['events'] ?? [];
    $markets  = $oddsData['markets'] ?? [];
    $outcomes = $oddsData['outcomes'] ?? [];
    $prices   = $oddsData['prices'] ?? [];

    // Build price lookup: outcomeId => priceDecimal
    $priceLookup = [];
    foreach ($prices as $price) {
        $priceLookup[$price['outcomeId']] = $price['priceDecimal'] ?? null;
    }

    // Build market lookup: marketId => {eventId, displayName}
    $marketLookup = [];
    foreach ($markets as $market) {
        $marketLookup[$market['marketId']] = [
            'eventId'     => $market['eventId'] ?? null,
            'displayName' => $market['displayName'] ?? '',
        ];
    }

    // Build event data indexed by eventId
    $eventData = [];
    foreach ($events as $event) {
        $eventId = $event['eventId'] ?? null;
        if ($eventId) {
            $eventData[$eventId] = [
                'homeTeam' => $event['homeTeam'] ?? '',
                'awayTeam' => $event['awayTeam'] ?? '',
                'league'   => $event['league'] ?? '',
                'odds'     => [],
            ];
        }
    }

    // Map outcomes to events through markets, attach prices
    foreach ($outcomes as $outcome) {
        $outcomeId = $outcome['outcomeId'] ?? null;
        $marketId  = $outcome['marketId'] ?? null;
        $eventId   = $outcome['eventId'] ?? null;
        $name      = $outcome['displayName'] ?? '';

        if (!$eventId || !isset($eventData[$eventId])) {
            continue;
        }

        $marketName = $marketLookup[$marketId]['displayName'] ?? 'unknown';
        $price      = $priceLookup[$outcomeId] ?? null;

        if (!isset($eventData[$eventId]['odds'][$marketName])) {
            $eventData[$eventId]['odds'][$marketName] = [];
        }

        $eventData[$eventId]['odds'][$marketName][$name] = $price;
    }

    return $eventData;
}

/**
 * Match odds data for a specific fixture by team names
 *
 * @param string $homeTeam Home team name
 * @param string $awayTeam Away team name
 * @param array $parsedOdds Parsed odds data from parseOddsData()
 * @return array|null Matched odds or null
 */
function matchOddsByTeams(string $homeTeam, string $awayTeam, array $parsedOdds): ?array
{
    $homeNorm = strtolower(trim($homeTeam));
    $awayNorm = strtolower(trim($awayTeam));

    foreach ($parsedOdds as $eventId => $event) {
        $evHome = strtolower(trim($event['homeTeam']));
        $evAway = strtolower(trim($event['awayTeam']));

        // Exact match
        if ($evHome === $homeNorm && $evAway === $awayNorm) {
            return $event['odds'];
        }

        // Partial match (one team name contains the other)
        if ((strpos($evHome, $homeNorm) !== false || strpos($homeNorm, $evHome) !== false)
            && (strpos($evAway, $awayNorm) !== false || strpos($awayNorm, $evAway) !== false)) {
            return $event['odds'];
        }
    }

    return null;
}

/**
 * Get the best odds value for a specific market outcome
 *
 * @param array|null $matchOdds Odds for the match
 * @param string $market Market name (e.g., '1X2')
 * @param string $outcome Outcome name (e.g., team name or 'Draw')
 * @return float|null
 */
function getOddsPrice(?array $matchOdds, string $market, string $outcome): ?float
{
    if (!$matchOdds || !isset($matchOdds[$market])) {
        return null;
    }

    // Direct match
    if (isset($matchOdds[$market][$outcome])) {
        return (float) $matchOdds[$market][$outcome];
    }

    // Partial match on outcome name
    foreach ($matchOdds[$market] as $name => $price) {
        if (stripos($name, $outcome) !== false || stripos($outcome, $name) !== false) {
            return (float) $price;
        }
    }

    return null;
}

/**
 * Main analysis function - generates prediction for a single match
 *
 * @param array $fixture Fixture data
 * @param array|null $homeStats Home team statistics
 * @param array|null $awayStats Away team statistics
 * @param array|null $matchOdds Odds for this match (already matched)
 * @return array Prediction with type, confidence, reason, and odds
 */
function analyzeMatch(array $fixture, ?array $homeStats, ?array $awayStats, ?array $matchOdds): array
{
    $predictions = [];

    $homeTeam = $fixture['home_team'];
    $awayTeam = $fixture['away_team'];

    // Default prediction if no stats available
    if (!$homeStats && !$awayStats) {
        return [
            'prediction' => 'No Data',
            'confidence' => 0,
            'odds'       => null,
            'reason'     => 'No team statistics available for analysis',
            'details'    => [],
        ];
    }

    // Use default stats structure if one team is missing
    $defaultStats = [
        'form'     => '',
        'fixtures' => [
            'played' => ['home' => 0, 'away' => 0, 'total' => 0],
            'wins'   => ['home' => 0, 'away' => 0, 'total' => 0],
            'draws'  => ['home' => 0, 'away' => 0, 'total' => 0],
            'loses'  => ['home' => 0, 'away' => 0, 'total' => 0],
        ],
        'goals' => [
            'for'     => ['average' => ['home' => 0, 'away' => 0, 'total' => 0]],
            'against' => ['average' => ['home' => 0, 'away' => 0, 'total' => 0]],
        ],
        'clean_sheet'      => ['home' => 0, 'away' => 0, 'total' => 0],
        'goals_under_over' => null,
    ];

    $homeStats = $homeStats ?? $defaultStats;
    $awayStats = $awayStats ?? $defaultStats;

    // -------------------------------------------------------
    // Analysis 1: Match Result (1X2)
    // -------------------------------------------------------
    $homeWinRate = calculateWinRate($homeStats['fixtures'], 'home');
    $awayWinRate = calculateWinRate($awayStats['fixtures'], 'away');
    $homeForm    = analyzeForm($homeStats['form'] ?? '');
    $awayForm    = analyzeForm($awayStats['form'] ?? '');

    $resultPrediction = null;
    $resultConfidence = 50;
    $resultReason     = '';

    if ($homeWinRate > 60 && $awayWinRate < 40) {
        // Strong home advantage
        $resultConfidence = 75 + min(10, ($homeWinRate - 60) / 4);
        $resultPrediction = 'Home Win';
        $resultReason     = "Strong home form ({$homeWinRate}% win rate)";
    } elseif ($awayWinRate > 55 && $homeWinRate < 45) {
        // Away team is stronger
        $resultConfidence = 70 + min(10, ($awayWinRate - 55) / 4);
        $resultPrediction = 'Away Win';
        $resultReason     = "Strong away form ({$awayWinRate}% win rate)";
    } else {
        // Close match - check form
        $formDiff = $homeForm['percentage'] - $awayForm['percentage'];

        if ($formDiff > 30) {
            $resultConfidence = 65;
            $resultPrediction = 'Home Win';
            $resultReason     = "Better recent form ({$homeForm['percentage']}% vs {$awayForm['percentage']}%)";
        } elseif ($formDiff < -30) {
            $resultConfidence = 65;
            $resultPrediction = 'Away Win';
            $resultReason     = "Better recent form ({$awayForm['percentage']}% vs {$homeForm['percentage']}%)";
        } else {
            $resultConfidence = 60;
            $resultPrediction = 'Draw';
            $resultReason     = "Close win rates (H:{$homeWinRate}% vs A:{$awayWinRate}%)";
        }
    }

    $resultConfidence = round($resultConfidence);

    $predictions[] = [
        'type'       => '1X2',
        'prediction' => $resultPrediction,
        'confidence' => $resultConfidence,
        'reason'     => $resultReason,
        'odds'       => null,
    ];

    // -------------------------------------------------------
    // Analysis 2: Over/Under 2.5 Goals
    // -------------------------------------------------------
    $homeGoalsFor  = $homeStats['goals']['for']['average']['home'] ?? 0;
    $awayGoalsFor  = $awayStats['goals']['for']['average']['away'] ?? 0;
    $totalAvgGoals = $homeGoalsFor + $awayGoalsFor;

    $ouPrediction = null;
    $ouConfidence = 55;
    $ouReason     = '';

    if ($totalAvgGoals > 3.5) {
        $ouPrediction = 'Over 2.5';
        $ouConfidence = 75;
        $ouReason     = "High-scoring teams (avg {$totalAvgGoals} goals combined)";
    } elseif ($totalAvgGoals > 2.8) {
        $ouPrediction = 'Over 2.5';
        $ouConfidence = 65;
        $ouReason     = "Above average combined goals ({$totalAvgGoals})";
    } elseif ($totalAvgGoals < 2.0) {
        $ouPrediction = 'Under 2.5';
        $ouConfidence = 68;
        $ouReason     = "Low-scoring teams (avg {$totalAvgGoals} goals combined)";
    } else {
        $ouPrediction = 'Under 2.5';
        $ouConfidence = 55;
        $ouReason     = "Moderate scoring ({$totalAvgGoals} avg goals)";
    }

    // Validate with under_over stats if available
    $underOver = $homeStats['goals_under_over'] ?? null;
    if ($underOver && isset($underOver['2.5'])) {
        $overCount  = $underOver['2.5']['over'] ?? 0;
        $underCount = $underOver['2.5']['under'] ?? 0;
        $total      = $overCount + $underCount;
        if ($total > 0) {
            $overPct = ($overCount / $total) * 100;
            if ($overPct > 60 && $ouPrediction === 'Over 2.5') {
                $ouConfidence = min(85, $ouConfidence + 5);
            } elseif ($overPct < 40 && $ouPrediction === 'Under 2.5') {
                $ouConfidence = min(80, $ouConfidence + 5);
            }
        }
    }

    $predictions[] = [
        'type'       => 'Over/Under 2.5',
        'prediction' => $ouPrediction,
        'confidence' => round($ouConfidence),
        'reason'     => $ouReason,
        'odds'       => null,
    ];

    // -------------------------------------------------------
    // Analysis 3: BTTS (Both Teams To Score)
    // -------------------------------------------------------
    $homeAvgFor     = $homeStats['goals']['for']['average']['home'] ?? 0;
    $awayAvgFor     = $awayStats['goals']['for']['average']['away'] ?? 0;
    $homeAvgAgainst = $homeStats['goals']['against']['average']['home'] ?? 0;
    $awayAvgAgainst = $awayStats['goals']['against']['average']['away'] ?? 0;

    $homePlayed     = $homeStats['fixtures']['played']['home'] ?? 0;
    $homeCleanSheet = $homeStats['clean_sheet']['home'] ?? 0;
    $homeCSRate     = $homePlayed > 0 ? ($homeCleanSheet / $homePlayed) * 100 : 0;

    $bttsPrediction = null;
    $bttsConfidence = 55;
    $bttsReason     = '';

    if ($homeAvgFor > 1.2 && $awayAvgFor > 1.2 && $homeAvgAgainst > 0.8 && $awayAvgAgainst > 0.8) {
        $bttsPrediction = 'BTTS Yes';
        $bttsConfidence = 70;
        $bttsReason     = "Both teams score frequently (H:{$homeAvgFor} A:{$awayAvgFor} avg goals)";
    } elseif ($homeCSRate > 50) {
        $bttsPrediction = 'BTTS No';
        $bttsConfidence = 65;
        $bttsReason     = "Strong home defense ({$homeCSRate}% clean sheet rate)";
    } elseif ($homeAvgFor > 1.0 && $awayAvgFor > 1.0) {
        $bttsPrediction = 'BTTS Yes';
        $bttsConfidence = 60;
        $bttsReason     = "Both teams capable of scoring";
    } else {
        $bttsPrediction = 'BTTS No';
        $bttsConfidence = 55;
        $bttsReason     = "One or both teams struggle to score";
    }

    $predictions[] = [
        'type'       => 'BTTS',
        'prediction' => $bttsPrediction,
        'confidence' => round($bttsConfidence),
        'reason'     => $bttsReason,
        'odds'       => null,
    ];

    // -------------------------------------------------------
    // Analysis 4: Odds Validation (boost confidence if odds align)
    // -------------------------------------------------------
    if ($matchOdds) {
        // 1X2 odds
        $homeOdds = getOddsPrice($matchOdds, '1X2', $homeTeam);
        $awayOdds = getOddsPrice($matchOdds, '1X2', $awayTeam);
        $drawOdds = getOddsPrice($matchOdds, '1X2', 'Draw');

        // Boost home win confidence if odds strongly favor home
        if ($homeOdds !== null && $homeOdds < 1.50 && $predictions[0]['prediction'] === 'Home Win') {
            $predictions[0]['confidence'] = min(95, $predictions[0]['confidence'] + 10);
            $predictions[0]['reason']    .= ' + Low odds';
            $predictions[0]['odds']       = $homeOdds;
        } elseif ($homeOdds !== null && $predictions[0]['prediction'] === 'Home Win') {
            $predictions[0]['odds'] = $homeOdds;
        }

        if ($awayOdds !== null && $predictions[0]['prediction'] === 'Away Win') {
            $predictions[0]['odds'] = $awayOdds;
            if ($awayOdds < 1.60) {
                $predictions[0]['confidence'] = min(95, $predictions[0]['confidence'] + 8);
                $predictions[0]['reason']    .= ' + Favorable odds';
            }
        }

        if ($drawOdds !== null && $predictions[0]['prediction'] === 'Draw') {
            $predictions[0]['odds'] = $drawOdds;
        }

        // Over 2.5 odds boost
        $overOdds = getOddsPrice($matchOdds, 'Over/Under 2.5', 'Over');
        if ($overOdds === null) {
            $overOdds = getOddsPrice($matchOdds, 'Over/Under 2.5 Goals', 'Over 2.5');
        }
        if ($overOdds !== null && $overOdds < 1.70 && $predictions[1]['prediction'] === 'Over 2.5') {
            $predictions[1]['confidence'] = min(95, $predictions[1]['confidence'] + 10);
            $predictions[1]['reason']    .= ' + Low over odds';
            $predictions[1]['odds']       = $overOdds;
        } elseif ($overOdds !== null) {
            $predictions[1]['odds'] = $overOdds;
        }

        // BTTS odds boost
        $bttsOdds = getOddsPrice($matchOdds, 'BTTS', 'Yes');
        if ($bttsOdds === null) {
            $bttsOdds = getOddsPrice($matchOdds, 'Both Teams To Score', 'Yes');
        }
        if ($bttsOdds !== null && $bttsOdds < 1.75 && $predictions[2]['prediction'] === 'BTTS Yes') {
            $predictions[2]['confidence'] = min(95, $predictions[2]['confidence'] + 8);
            $predictions[2]['reason']    .= ' + Low BTTS odds';
            $predictions[2]['odds']       = $bttsOdds;
        } elseif ($bttsOdds !== null) {
            $predictions[2]['odds'] = $bttsOdds;
        }
    }

    // -------------------------------------------------------
    // Select the highest confidence prediction as primary
    // -------------------------------------------------------
    usort($predictions, function ($a, $b) {
        return $b['confidence'] - $a['confidence'];
    });

    $best = $predictions[0];

    return [
        'prediction' => $best['prediction'],
        'confidence' => $best['confidence'],
        'odds'       => $best['odds'],
        'reason'     => $best['reason'],
        'details'    => $predictions,
    ];
}
