<?php

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;

$prefix = '/silver-run';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === $prefix) {
    $query = $_SERVER['QUERY_STRING'] ?? '';
    header('Location: '.$prefix.'/'.($query === '' ? '' : '?'.$query), true, 308);
    exit;
}
if (!str_starts_with((string) $path, $prefix.'/')) {
    http_response_code(404);
    exit;
}

$relative = rawurldecode(substr($path, strlen($prefix)));
if (preg_match('#^/(build/assets|assets)/#', $relative)) {
    $public = realpath(__DIR__.'/../public');
    $file = realpath($public.$relative);
    $types = [
        'css' => 'text/css', 'js' => 'text/javascript', 'woff' => 'font/woff',
        'woff2' => 'font/woff2', 'png' => 'image/png', 'webp' => 'image/webp',
        'jpg' => 'image/jpeg', 'ico' => 'image/x-icon', 'svg' => 'image/svg+xml',
    ];
    $type = $file ? ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? null) : null;
    if (!$type || !str_starts_with($file, $public.DIRECTORY_SEPARATOR) || !is_file($file)) {
        http_response_code(404);
        exit;
    }
    (new BinaryFileResponse($file, 200, ['Content-Type' => $type]))->prepare(Request::createFromGlobals())->send();
    exit;
}

$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $prefix.'/index.php';
$_SERVER['SCRIPT_FILENAME'] = __DIR__.'/../public/index.php';
