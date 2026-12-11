<?php
/**
 * The newest Billora app in this folder (Billora-1.8.1.apk, Billora-1.9.0.apk, …): /downloads/billora (and old /downloads/billora.apk links) land here
 * (.htaccess) and is sent on to that file, so the phone saves it with the app name and version.
 * ?info=1 answers {"version": "1.8.1", "file": "…", "size": …, "notes": […]} for pages that show the current version and for
 * the app's own update check (app 1.28+). "What's new" = Billora-<version>.txt next to the APK, one point per line (optional).
 */
$best = null; $bestV = '0';
foreach (glob(__DIR__ . '/Billora-*.apk') ?: [] as $f) {
    if (preg_match('/^Billora-(\d+(?:\.\d+){1,3})\.apk$/', basename($f), $m) && version_compare($m[1], $bestV, '>')) { $best = $f; $bestV = $m[1]; }
}
header('Cache-Control: no-store');
if ($best === null) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit("The app is being updated. Please try again in a few minutes.\n"); }
$url = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'codewemedia.com') . '/downloads/' . rawurlencode(basename($best)) . '?s=' . filesize($best);   // ?s=: a fresh address per upload, so a phone never reuses an old cached answer
if (isset($_GET['info'])) {
    header('Content-Type: application/json'); header('Access-Control-Allow-Origin: *');
    $txt = __DIR__ . '/Billora-' . $bestV . '.txt';
    $notes = is_file($txt) ? array_values(array_filter(array_map(fn($l) => trim($l, " \t-•*"), file($txt, FILE_IGNORE_NEW_LINES) ?: []), 'strlen')) : [];
    echo json_encode(['app' => 'Billora', 'version' => $bestV, 'file' => basename($best), 'url' => $url, 'size' => filesize($best),
                      'notes' => array_slice($notes, 0, 12)], JSON_UNESCAPED_UNICODE);
    exit;
}
header('Location: ' . $url, true, 302);
