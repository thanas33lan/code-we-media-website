<?php
/**
 * Contact form (index.html #contact-form): keeps every enquiry even when the visitor never presses Send in WhatsApp.
 *   - needs the picture captcha (captcha.php / inc/captcha.php); the page opens WhatsApp only after this says ok
 *   - saved to ~/codewemedia-data/leads.csv (outside public_html, not in git)
 *   - emailed when ~/codewemedia-data/contact.ini has   to = you@example.com
 * The page still opens WhatsApp with the same message (script.js). Answers JSON {ok}.
 */
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit('{"ok":false}'); }

require __DIR__ . '/inc/captcha.php';
$data = cwm_data_dir();   // /home/<user>/codewemedia-data
$ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
$clean = fn(string $k, int $max) => mb_substr(trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) ($_POST[$k] ?? ''))), 0, $max);

// bots: a hidden field people never fill, a picture captcha, and at most 5 accepted enquiries an hour from one address
if ($clean('website', 100) !== '') exit('{"ok":true}');
if (!captcha_check($clean('captcha_token', 200), $clean('captcha', 20))) { http_response_code(422); exit('{"ok":false,"error":"captcha"}'); }
$rate = $data . '/rate.json';
$hits = is_file($rate) ? (json_decode((string) file_get_contents($rate), true) ?: []) : [];
$now = time();
foreach ($hits as $k => $ts) { $hits[$k] = array_values(array_filter((array) $ts, fn($t) => $t > $now - 3600)); if (!$hits[$k]) unset($hits[$k]); }
$key = hash('sha256', $ip);
if (count($hits[$key] ?? []) >= 5) { http_response_code(429); exit('{"ok":false}'); }
$hits[$key][] = $now;
@file_put_contents($rate, json_encode($hits), LOCK_EX);


$f = ['name' => $clean('name', 100), 'phone' => $clean('phone', 30), 'interest' => $clean('interest', 100), 'message' => $clean('message', 2000), 'lang' => $clean('lang', 5)];
if ($f['name'] === '' || $f['phone'] === '' || $f['message'] === '') { http_response_code(422); exit('{"ok":false}'); }

// 1. keep it (CSV; a leading = + - @ is escaped so a spreadsheet never runs it as a formula)
$csv = $data . '/leads.csv';
$new = !is_file($csv);
if ($h = @fopen($csv, 'a')) {
    flock($h, LOCK_EX);
    if ($new) fputcsv($h, ['time', 'name', 'phone', 'interest', 'message', 'language', 'ip']);
    fputcsv($h, array_map(fn($v) => preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, [date('Y-m-d H:i:s'), $f['name'], $f['phone'], $f['interest'], $f['message'], $f['lang'], $ip]));
    flock($h, LOCK_UN); fclose($h);
    @chmod($csv, 0600);
}

// 2. email it
$ini = is_file($data . '/contact.ini') ? (parse_ini_file($data . '/contact.ini') ?: []) : [];
$to = filter_var(trim((string) ($ini['to'] ?? '')), FILTER_VALIDATE_EMAIL);
if ($to) {
    $subject = '=?UTF-8?B?' . base64_encode('New enquiry: ' . $f['name'] . ' · ' . ($f['interest'] ?: 'website')) . '?=';
    $body = "New enquiry from codewemedia.com\n\nName: {$f['name']}\nPhone: {$f['phone']}\nInterested in: {$f['interest']}\n\n{$f['message']}\n\n"
          . "Language on the site: {$f['lang']}\nTime: " . date('d-M-Y H:i') . "\n";
    $headers = "From: CodeWeMedia website <noreply@codewemedia.com>\r\nContent-Type: text/plain; charset=UTF-8\r\nMIME-Version: 1.0";
    @mail($to, $subject, $body, $headers);
}
echo '{"ok":true}';
