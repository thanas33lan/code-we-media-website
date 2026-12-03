<?php
/**
 * Picture captcha for the contact form (same idea as the billing software's: no Google, nothing kept until the answer comes).
 * Token = nonce.expiry.HMAC(nonce.expiry|ANSWER) with a secret kept in ~/codewemedia-data/captcha.key.
 * Each token works once (a wrong answer uses it up too) and for CAPTCHA_TTL seconds.
 */
const CAPTCHA_CHARS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';   // no 0/O, 1/I/L
const CAPTCHA_LEN = 5;
const CAPTCHA_TTL = 600;

function cwm_data_dir(): string
{
    $d = dirname(__DIR__, 4) . '/codewemedia-data';   // inc/ → public_html → codewemedia.com → domains → /home/<user>
    if (!is_dir($d)) @mkdir($d, 0700, true);
    return $d;
}

function captcha_secret(): string
{
    $f = cwm_data_dir() . '/captcha.key';
    $k = is_file($f) ? (string) file_get_contents($f) : '';
    if (strlen($k) < 32) { $k = bin2hex(random_bytes(32)); @file_put_contents($f, $k, LOCK_EX); @chmod($f, 0600); }
    return $k;
}

function captcha_sig(string $payload, string $answer): string
{
    return rtrim(strtr(base64_encode(hash_hmac('sha256', $payload . '|' . strtoupper(preg_replace('/\s+/', '', $answer)), captcha_secret(), true)), '+/', '-_'), '=');
}

/** ['token' => …, 'image' => data URI]. */
function captcha_new(?string &$code = null): array
{
    $code = '';
    for ($i = 0; $i < CAPTCHA_LEN; $i++) $code .= CAPTCHA_CHARS[random_int(0, strlen(CAPTCHA_CHARS) - 1)];
    $payload = bin2hex(random_bytes(12)) . '.' . (time() + CAPTCHA_TTL);
    return ['token' => $payload . '.' . captcha_sig($payload, $code), 'image' => 'data:image/png;base64,' . base64_encode(captcha_png($code))];
}

/** True when $answer fits $token; uses the token up either way. */
function captcha_check(string $token, string $answer): bool
{
    $p = explode('.', $token);
    if (count($p) !== 3 || !preg_match('/^[0-9a-f]{24}$/', $p[0]) || !ctype_digit($p[1]) || (int) $p[1] < time()) return false;
    $dir = cwm_data_dir() . '/captcha-used';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    if (random_int(1, 30) === 1) foreach ((array) glob($dir . '/*') as $f) if (@filemtime($f) < time() - CAPTCHA_TTL - 60) @unlink($f);
    $h = @fopen($dir . '/' . $p[0], 'x');   // fails when the file exists = used before
    if ($h === false) return false;
    fclose($h);
    return hash_equals(captcha_sig($p[0] . '.' . $p[1], $answer), $p[2]);
}

function captcha_font(): ?string
{
    $root = dirname(__DIR__);
    foreach ([$root . '/billora/vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf', $root . '/vendhan/vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf',
              '/usr/share/fonts/google-droid-sans-fonts/DroidSans-Bold.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf'] as $f) {
        if (is_file($f)) return $f;
    }
    return null;
}

/** Wavy lines, dots, each letter its own size, angle and colour. */
function captcha_png(string $code): string
{
    $w = 190; $h = 64;
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 244, 249, 253));
    for ($i = 0; $i < 6; $i++) {
        imagesetthickness($im, random_int(1, 2));
        imageline($im, random_int(0, 40), random_int(0, $h), random_int($w - 40, $w), random_int(0, $h), imagecolorallocate($im, random_int(150, 210), random_int(175, 220), random_int(200, 235)));
    }
    for ($i = 0; $i < 260; $i++) imagesetpixel($im, random_int(0, $w - 1), random_int(0, $h - 1), imagecolorallocate($im, random_int(120, 200), random_int(140, 210), random_int(160, 225)));
    $font = captcha_font(); $x = 14;
    foreach (str_split($code) as $ch) {
        $col = imagecolorallocate($im, random_int(0, 40), random_int(40, 100), random_int(120, 195));
        if ($font && function_exists('imagettftext')) imagettftext($im, random_int(23, 28), random_int(-25, 25), $x, random_int(40, 52), $col, $font, $ch);
        else imagestring($im, 5, $x + 4, random_int(18, 30), $ch, $col);
        $x += 34;
    }
    ob_start(); imagepng($im); imagedestroy($im);
    return (string) ob_get_clean();
}
