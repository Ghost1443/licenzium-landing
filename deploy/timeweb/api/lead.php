<?php
/*
 * Приём заявок с лендинга и отправка письмом через SMTP Mail.ru (пароль для внешнего приложения).
 * Для виртуального хостинга Timeweb: только PHP, без внешних библиотек.
 *
 * Настройки лежат вне папки сайта, в ~/licenzium-mail.php:
 *   <?php return ['user' => 'licenzkonsalt@mail.ru', 'password' => '...', 'to' => 'licenzkonsalt@mail.ru',
 *                 'origins' => ['https://licenzium-consalt.ru', ...]];
 * Ответ в формате FormSubmit ({"success": "true"}), поэтому скрипт сайта не меняется.
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
date_default_timezone_set('Europe/Moscow');

function reply(int $code, bool $ok, string $message = ''): never
{
    http_response_code($code);
    echo json_encode(['success' => $ok ? 'true' : 'false', 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function clean(mixed $value, int $limit): string
{
    $s = is_scalar($value) ? (string) $value : '';
    return mb_substr(trim(str_replace("\r", ' ', $s)), 0, $limit);
}

$home = dirname(__DIR__, 2);
/* Веб-PHP на хостинге видит только папку сайта, поэтому настройки лежат рядом: api/config.php
   (закрыт от браузера в api/.htaccess и ничего не выводит). Запасной вариант: файл в домашней папке. */
$cfgFile = is_file(__DIR__ . '/config.php') ? __DIR__ . '/config.php' : $home . '/licenzium-mail.php';
/* PHP-кэш хостинга может держать старую версию настроек: перечитываем файл каждый раз */
if (function_exists('opcache_invalidate')) {
    @opcache_invalidate($cfgFile, true);
}
$cfg = @include $cfgFile;
if (!is_array($cfg) || empty($cfg['user']) || empty($cfg['password'])) {
    reply(503, false, 'mail is not configured');
}
$cfg += ['to' => $cfg['user'], 'host' => 'smtp.mail.ru', 'port' => 465, 'origins' => []];

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    reply(405, false, 'method');
}
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && $cfg['origins'] && !in_array($origin, $cfg['origins'], true)) {
    reply(403, false, 'origin');
}

$raw = file_get_contents('php://input', false, null, 0, 20001);
if ($raw === false || $raw === '' || strlen($raw) > 20000) {
    reply(413, false, 'size');
}
$data = json_decode($raw, true);
if (!is_array($data)) {
    reply(400, false, 'json');
}

/* Не больше 5 заявок за 10 минут с одного адреса */
$ip = $_SERVER['HTTP_X_REAL_IP'] ?? ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
$rlDir = $home . '/.licenzium-rate';
if (!is_dir($rlDir)) {
    @mkdir($rlDir, 0700, true);
}
$rlFile = $rlDir . '/' . md5($ip);
$now = time();
$hits = array_filter(array_map('intval', @file($rlFile, FILE_IGNORE_NEW_LINES) ?: []), fn ($t) => $now - $t < 600);
if (count($hits) >= 5) {
    reply(429, false, 'too many requests');
}
$hits[] = $now;
@file_put_contents($rlFile, implode("\n", $hits), LOCK_EX);

/* Проверка и сборка письма */
$name = clean($data['Имя'] ?? '', 100);
$phone = clean($data['Телефон'] ?? '', 40);
$digits = preg_replace('/\D/', '', $phone);
if ($name === '' || !(strlen($digits) === 10 || (strlen($digits) === 11 && in_array($digits[0], ['7', '8'], true)))) {
    reply(422, false, 'validation');
}
$subject = str_replace("\n", ' ', clean($data['_subject'] ?? 'Заявка с сайта', 150)) ?: 'Заявка с сайта';

$lines = [];
foreach (array_slice($data, 0, 20, true) as $key => $value) {
    $key = str_replace("\n", ' ', clean($key, 60));
    if ($key === '' || $key[0] === '_') {
        continue;
    }
    $value = clean($value, 4000);
    if (str_starts_with($key, 'Коды ФККО')) {
        $value = "\n  " . str_replace('; ', "\n  ", $value);
    }
    $lines[] = $key . ': ' . $value;
}
$lines[] = '';
$lines[] = 'Время: ' . date('d.m.Y H:i');
$body = implode("\r\n", $lines) . "\r\n";

$enc = fn (string $s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
$host = preg_replace('/[^a-z0-9.\-]/i', '', $_SERVER['HTTP_HOST'] ?? 'licenzium-consalt.ru');
$message = implode("\r\n", [
    'Date: ' . date('r'),
    'From: ' . $enc('Сайт Лицензиум-Консалт') . ' <' . $cfg['user'] . '>',
    'To: <' . $cfg['to'] . '>',
    'Subject: ' . $enc($subject),
    'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $host . '>',
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: base64',
    '',
    rtrim(chunk_split(base64_encode($body), 76, "\r\n")),
]);

/* Минимальный SMTP-клиент: SSL, AUTH LOGIN */
function smtp_send(array $cfg, string $message): void
{
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $fp = @stream_socket_client("ssl://{$cfg['host']}:{$cfg['port']}", $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        throw new RuntimeException("connect: $errstr");
    }
    stream_set_timeout($fp, 15);
    $read = function (int $expect) use ($fp): void {
        $resp = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $resp .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        if ((int) substr($resp, 0, 3) !== $expect) {
            throw new RuntimeException("expected $expect, got: " . trim($resp));
        }
    };
    $cmd = function (string $line, int $expect) use ($fp, $read): void {
        fwrite($fp, $line . "\r\n");
        $read($expect);
    };
    try {
        $read(220);
        $cmd('EHLO licenzium-consalt.ru', 250);
        $cmd('AUTH LOGIN', 334);
        $cmd(base64_encode($cfg['user']), 334);
        $cmd(base64_encode($cfg['password']), 235);
        $cmd('MAIL FROM:<' . $cfg['user'] . '>', 250);
        $cmd('RCPT TO:<' . $cfg['to'] . '>', 250);
        $cmd('DATA', 354);
        $data = preg_replace('/^\./m', '..', $message);
        $cmd($data . "\r\n.", 250);
        $cmd('QUIT', 221);
    } finally {
        fclose($fp);
    }
}

try {
    smtp_send($cfg, $message);
} catch (Throwable $e) {
    error_log('licenzium lead: ' . $e->getMessage());
    reply(502, false, 'send failed');
}
reply(200, true, 'sent');
