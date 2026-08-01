<?php
/**
 * UKLOOLE — Applicant Video Progress Endpoint
 * Called via fetch() from assessment.php while a training video plays.
 * Only marks a lesson as watched once the player itself reports the
 * viewer reached ~90% of the video without seeking ahead (enforced
 * client-side by the YouTube IFrame API code in assessment.php).
 * Storing the flag server-side (session) means the assessment can't be
 * unlocked just by editing the page — assessment-submit.php re-checks
 * this on the server before grading an applicant attempt.
 */

require_once __DIR__ . '/security.php';
session_start();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
    exit;
}

$raw  = file_get_contents('php://input');
$body = json_decode($raw, true);
if (!is_array($body)) $body = [];

$token     = (string)($body['_csrf'] ?? '');
$lesson_id = (int)($body['lesson_id'] ?? 0);
$watched_pct = (float)($body['watched_pct'] ?? 0);

if (!csrf_check($token)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'invalid_session']);
    exit;
}

if ($lesson_id <= 0 || $watched_pct < 85) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'not_enough_watched']);
    exit;
}

if (!isset($_SESSION['applicant_videos_watched']) || !is_array($_SESSION['applicant_videos_watched'])) {
    $_SESSION['applicant_videos_watched'] = [];
}
$_SESSION['applicant_videos_watched'][$lesson_id] = true;

echo json_encode([
    'ok' => true,
    'watched_count' => count($_SESSION['applicant_videos_watched']),
]);
