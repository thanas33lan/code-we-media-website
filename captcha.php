<?php
// A new captcha picture for the contact form, as JSON {token, image} (inc/captcha.php).
require __DIR__ . '/inc/captcha.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(captcha_new());
