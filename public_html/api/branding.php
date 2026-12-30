<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/private/portfolio/branding.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET','HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

$asset = $_GET['asset'] ?? 'manifest';
if (!is_string($asset)) {
    http_response_code(404);
    exit;
}
if ($asset === 'manifest') {
    header('Content-Type: application/json; charset=utf-8');
    $logo = branding_info('logo');
    $favicon = branding_info('favicon');
    if ($method !== 'HEAD') echo json_encode([
        'ok' => true,
        'logo' => $logo !== null ? ['version' => $logo['version']] : null,
        'favicon' => $favicon !== null ? ['version' => $favicon['version']] : null,
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

if (!in_array($asset, ['logo','favicon'], true)) {
    http_response_code(404);
    exit;
}
$info = branding_info($asset);
if ($info === null) {
    if ($asset !== 'favicon') {
        http_response_code(404);
        exit;
    }
    $path = dirname(__DIR__) . '/assets/favicon.png';
    if (!is_file($path)) {
        http_response_code(404);
        exit;
    }
    $info = branding_inspect($path, 'favicon');
} else {
    $path = branding_path($asset);
}
$etag = '"' . $asset . '-' . $info['version'] . '"';
header('Content-Type: ' . $info['mime']);
header('Content-Disposition: inline');
header('Cache-Control: public, no-cache, max-age=0, must-revalidate');
header('ETag: ' . $etag);
if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}
header('Content-Length: ' . $info['size']);
if ($method !== 'HEAD') readfile($path);
