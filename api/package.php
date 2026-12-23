<?php

declare(strict_types=1);

function packageApiRespond(int $status, string $message, ?array $data = null): void
{
    http_response_code($status);
    if (class_exists(\Typecho\Response::class, false)) \Typecho\Response::getInstance()->setStatus($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $body = ['success' => $status >= 200 && $status < 300, 'message' => $message];
    if ($data !== null) $body['data'] = $data;
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function packageApiAuthorizationHeader(): string
{
    foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
        if (isset($_SERVER[$key]) && is_string($_SERVER[$key])) return trim($_SERVER[$key]);
    }
    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp((string) $name, 'Authorization') === 0) return trim((string) $value);
        }
    }
    return '';
}

function packageApiRequireToken(\Typecho\Db $db): void
{
    $themeRow = $db->fetchRow($db->select('value')->from('table.options')->where('name = ? AND user = ?', 'theme', 0)->limit(1));
    $theme = trim((string) ($themeRow['value'] ?? ''));
    if ($theme === '') packageApiRespond(503, '当前主题尚未配置');
    $settingsRow = $db->fetchRow($db->select('value')->from('table.options')->where('name = ? AND user = ?', 'theme:' . $theme, 0)->limit(1));
    $settings = json_decode((string) ($settingsRow['value'] ?? ''), true);
    $token = is_array($settings) ? trim((string) ($settings['packageApiToken'] ?? '')) : '';
    if (strlen($token) < 24) packageApiRespond(503, '请先在外观设置中配置取件提醒接口密钥');
    $authorization = packageApiAuthorizationHeader();
    if (strncasecmp($authorization, 'Bearer ', 7) !== 0
        || !hash_equals($token, trim(substr($authorization, 7)))) {
        header('WWW-Authenticate: Bearer');
        packageApiRespond(401, '密钥不正确');
    }
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    packageApiRespond(405, 'Method Not Allowed');
}

try {
    require_once dirname(__DIR__) . '/config.inc.php';
    require_once __DIR__ . '/package-data.php';
    $db = \Typecho\Db::get();
    packageApiRequireToken($db);

    if ($method === 'GET') {
        packageApiRespond(200, 'success', [
            'endpoint' => '/api/package',
            'methods' => ['GET', 'POST'],
            'hint' => 'POST {"text": "短信正文", "received_at": "2026-12-23 14:55:00"}',
        ]);
    }

    if (strpos(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json') === false) {
        packageApiRespond(415, '请使用 application/json');
    }
    $raw = file_get_contents('php://input');
    $payload = json_decode($raw === false ? '' : $raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($payload)) packageApiRespond(400, '请求 JSON 格式错误');

    $text = $payload['text'] ?? null;
    if (!is_string($text) || trim($text) === '') packageApiRespond(400, '缺少参数：text');
    if (mb_strlen($text, 'UTF-8') > 1000) packageApiRespond(400, '短信正文过长');

    $receivedAt = $payload['received_at'] ?? '';
    if (!is_string($receivedAt) || $receivedAt === '') $receivedAt = 'now';
    try {
        $now = new \DateTimeImmutable($receivedAt, new \DateTimeZone('Asia/Shanghai'));
    } catch (\Exception $error) {
        packageApiRespond(400, 'received_at 格式应为 YYYY-MM-DD HH:MM:SS');
    }

    $defaultHours = 6;
    $hoursRaw = $payload['default_hours'] ?? null;
    if ($hoursRaw !== null) {
        if (!is_int($hoursRaw) && !is_float($hoursRaw)) packageApiRespond(400, 'default_hours 必须是数字');
        if ((float) $hoursRaw < 0 || (float) $hoursRaw > 720) packageApiRespond(400, 'default_hours 取值范围为 0 到 720');
        $defaultHours = (int) $hoursRaw;
    }

    $parsed = xiaoguPackageParseSms(trim($text));
    $remindAt = $parsed['code'] === '' && !$parsed['is_package']
        ? ''
        : xiaoguPackageRemindAt($parsed, $now, $defaultHours);

    packageApiRespond(200, 'success', [
        'is_package' => $parsed['is_package'],
        'source' => $parsed['source'],
        'code' => $parsed['code'],
        'location' => $parsed['location'],
        'locker' => $parsed['locker'],
        'deadline' => $parsed['deadline'],
        'remind_at' => $remindAt,
    ]);
} catch (\Throwable $error) {
    error_log('[package-api] ' . $error->getMessage());
    packageApiRespond(500, 'Internal Server Error');
}
