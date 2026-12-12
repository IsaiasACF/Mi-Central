<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');

$basePath = dirname(__DIR__, 2);
$cronSecret = getenv('CRON_SECRET') ?: '';
$manualSecret = getenv('JOB_SECRET') ?: '';
$job = $_GET['job'] ?? $_POST['job'] ?? '';
$allowedJobs = [
    'process-reminders',
    'process-recurring-expenses',
    'process-expense-notifications',
    'process-notification-activity',
    'process-discount-collectors',
];
// Vercel Hobby solo ejecuta cada cron una vez al dia, asi que el cron de
// produccion llama a este grupo: corre en orden los workers ligeros que
// trabajan por dia. Los collectors de descuentos quedan fuera porque
// consultan sitios externos; se pueden ejecutar a mano con su propio job.
$jobGroups = [
    'daily' => [
        'process-reminders',
        'process-recurring-expenses',
        'process-expense-notifications',
        'process-notification-activity',
    ],
];

$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$token = '';

if (is_string($authorization) && preg_match('/^Bearer\s+(.*)$/i', trim($authorization), $matches) === 1) {
    $token = trim($matches[1]);
}

$manualSecretFromQuery = is_string($_GET['secret'] ?? null) ? $_GET['secret'] : '';
$manualSecretFromHeader = is_string($_SERVER['HTTP_X_JOB_SECRET'] ?? null) ? $_SERVER['HTTP_X_JOB_SECRET'] : '';

$isAuthorizedForCron = $cronSecret !== '' && $token !== '' && hash_equals($cronSecret, $token);
$isAuthorizedForManual = (
    $manualSecret !== '' && (
        hash_equals($manualSecret, $token)
        || (hash_equals($manualSecret, $manualSecretFromQuery) && $manualSecretFromQuery !== '')
        || (hash_equals($manualSecret, $manualSecretFromHeader) && $manualSecretFromHeader !== '')
    )
);

if (!$isAuthorizedForCron && !$isAuthorizedForManual) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Missing or invalid Authorization token.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit(1);
}

if (!is_string($job) || (!in_array($job, $allowedJobs, true) && !array_key_exists($job, $jobGroups))) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unknown job.', 'allowed_jobs' => array_merge($allowedJobs, array_keys($jobGroups))], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit(1);
}

$steps = $jobGroups[$job] ?? [$job];

foreach ($steps as $step) {
    if (!is_file($basePath . '/workers/' . $step . '.php')) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Job script not found.', 'job' => $step], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit(1);
    }
}

$phpBinary = (string) PHP_BINARY;

if ($phpBinary === '' || !is_file($phpBinary) || !is_executable($phpBinary)) {
    $phpBinary = '/usr/local/bin/php';
}

if (!is_file($phpBinary) || !is_executable($phpBinary)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'PHP CLI binary not found or not executable (PHP_BINARY and /usr/local/bin/php).', 'job' => $job], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit(1);
}

$results = [];
$code = 0;

// Cada paso corre aunque uno anterior falle: un error en gastos no debe
// impedir que salgan los recordatorios ni la agenda del dia.
foreach ($steps as $step) {
    $command = escapeshellarg($phpBinary) . ' ' . escapeshellarg($basePath . '/workers/' . $step . '.php') . ' 2>&1';
    $output = [];
    $stepCode = 0;
    exec($command, $output, $stepCode);

    $results[] = [
        'job' => $step,
        'ok' => $stepCode === 0,
        'exit_code' => $stepCode,
        'output' => trim(implode(PHP_EOL, $output)),
    ];

    if ($stepCode !== 0 && $code === 0) {
        $code = $stepCode;
    }
}

$body = count($results) === 1 && !array_key_exists($job, $jobGroups)
    ? $results[0]
    : [
        'ok' => $code === 0,
        'job' => $job,
        'exit_code' => $code,
        'steps' => $results,
    ];

http_response_code($code === 0 ? 200 : 500);
echo json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
exit($code === 0 ? 0 : 1);
