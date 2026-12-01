<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-API-Key');

// Handle browser CORS preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// --- CONFIGURATION ---
$API_KEY = '123456789';
$DATA_FILE = __DIR__ . '/data.json';
$HR_THRESHOLD = 100;  // Heart rate above 100 bpm -> "yes"
$HRV_THRESHOLD = 30;  // HRV below 30 ms -> "yes"

// Initialize private storage file if it does not exist yet
if (!file_exists($DATA_FILE)) {
    file_put_contents($DATA_FILE, json_encode([
        'stressdata' => 'no',
        'heart_rate' => null,
        'hrv' => null,
        'updated_at' => null
    ], JSON_PRETTY_PRINT), LOCK_EX);
}

// 1. POST: Receive Apple Health JSON from Health Auto Export
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $incomingKey = $_GET['key'] ?? $_SERVER['HTTP_X_API_KEY'] ?? '';
    if ($incomingKey !== $API_KEY) {
        http_response_code(401);
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }

    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody, true);
    $metrics = $payload['data']['metrics'] ?? $payload['metrics'] ?? [];

    $current = json_decode(file_get_contents($DATA_FILE), true);
    if (!is_array($current)) {
        $current = [
            'stressdata' => 'no',
            'heart_rate' => null,
            'hrv' => null,
            'updated_at' => null
        ];
    }

    foreach ($metrics as $metric) {
        $name = $metric['name'] ?? '';
        $readings = $metric['data'] ?? [];

        if (empty($readings) || !is_array($readings)) {
            continue;
        }

        $latest = end($readings);
        $val = $latest['qty'] ?? $latest['Avg'] ?? $latest['avg'] ?? $latest['value'] ?? null;

        if ($val === null) {
            continue;
        }

        if ($name === 'heart_rate') {
            $current['heart_rate'] = round((float)$val, 1);
            $current['updated_at'] = date('c');
        } elseif ($name === 'heart_rate_variability') {
            $current['hrv'] = round((float)$val, 1);
            $current['updated_at'] = date('c');
        }
    }

    $hr = $current['heart_rate'] ?? null;
    $hrv = $current['hrv'] ?? null;
    $isStressed = ($hr !== null && $hr > $HR_THRESHOLD) || ($hrv !== null && $hrv < $HRV_THRESHOLD);

    $current['stressdata'] = $isStressed ? 'yes' : 'no';

    file_put_contents($DATA_FILE, json_encode($current, JSON_PRETTY_PRINT), LOCK_EX);

    echo json_encode([
        'status' => 'ok',
        'stressdata' => $current['stressdata']
    ]);
    exit;
}

// 2. GET: Publicly echo ONLY the stressdata key and value
$saved = json_decode(file_get_contents($DATA_FILE), true);
echo json_encode([
    'stressdata' => $saved['stressdata'] ?? 'no'
]);