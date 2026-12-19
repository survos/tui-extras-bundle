<?php

declare(strict_types=1);

use Survos\A2ui\Form;

function stopRequest(int $code): never
{
    http_response_code($code);
    exit;
}

$dir = getenv('A2UI_DIR');
if ('cli-server' !== PHP_SAPI || !$dir) {
    stopRequest(404);
}
$session = json_decode(file_get_contents($dir.'/session'), true, 16, JSON_THROW_ON_ERROR);
$prefix = '/'.$session['token'].'/';
$uri = $_SERVER['REQUEST_URI'];
if (($_SERVER['HTTP_HOST'] ?? '') !== $session['host'] || !str_starts_with($uri, $prefix)) {
    stopRequest(404);
}
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; img-src 'self' data:; media-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
if ($session['expires'] <= time() || is_file($dir.'/answer')) {
    stopRequest(410);
}
$path = substr($uri, strlen($prefix));
$method = $_SERVER['REQUEST_METHOD'];
if ('GET' === $method && '' !== $path) {
    $assets = [
        'stimulus.js' => [$session['stimulus'], 'text/javascript'],
        'review.js' => [__DIR__.'/review.js', 'text/javascript'],
        'review.css' => [__DIR__.'/review.css', 'text/css'],
    ] + $session['files'];
    if (!isset($assets[$path])) {
        stopRequest(404);
    }
    [$file, $mime] = $assets[$path];
    header('Content-Type: '.$mime);
    $size = filesize($file);
    if (str_starts_with($mime, 'audio/')) {
        header('Accept-Ranges: bytes');
        if (isset($_SERVER['HTTP_RANGE'])) {
            if (!preg_match('/^bytes=([0-9]+)-([0-9]*)$/D', $_SERVER['HTTP_RANGE'], $match)) {
                stopRequest(416);
            }
            $start = (int) $match[1];
            $end = '' === $match[2] ? $size - 1 : min((int) $match[2], $size - 1);
            if ($start > $end) {
                header("Content-Range: bytes */$size");
                stopRequest(416);
            }
            http_response_code(206);
            header("Content-Range: bytes $start-$end/$size");
            header('Content-Length: '.($end - $start + 1));
            stream_copy_to_stream(fopen($file, 'rb'), fopen('php://output', 'wb'), $end - $start + 1, $start);
            exit;
        }
    }
    header('Content-Length: '.$size);
    readfile($file);
    exit;
}

require $session['parser'];
$form = Form::parse($session['json']);
if ('GET' === $method) {
    require __DIR__.'/form.php';
    exit;
}
if ('POST' !== $method || !in_array($path, ['submit', 'cancel'], true)) {
    stopRequest(405);
}
if (($_SERVER['HTTP_ORIGIN'] ?? '') !== 'http://'.$session['host'] || 'application/json' !== ($_SERVER['CONTENT_TYPE'] ?? '')) {
    stopRequest(403);
}
if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 65536) {
    stopRequest(413);
}
$model = null;
if ('submit' === $path) {
    try {
        $model = json_decode(file_get_contents('php://input'), false, 8, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        stopRequest(400);
    }
    if (!$model instanceof stdClass || array_diff_key((array) $model, $form->fields) || null !== $form->firstInvalid((array) $model)) {
        stopRequest(422);
    }
}
if (false === file_put_contents($dir.'/pending', json_encode($model, JSON_THROW_ON_ERROR)) || !rename($dir.'/pending', $dir.'/answer')) {
    stopRequest(500);
}
http_response_code(204);
