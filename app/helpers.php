<?php

declare(strict_types=1);

function wb_now(): string
{
    return gmdate('c');
}

function wb_h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function wb_detect_base_path(): string
{
    if (PHP_SAPI === 'cli' && empty($_SERVER['WB_TESTING_BASE_PATH'])) {
        return '';
    }

    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $scriptFile = str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME'] ?? '');
    $scriptFile = preg_replace('#^proxy:(?:unix:[^|]+\|)?fcgi://[^/]+/+#i', '/', $scriptFile) ?? $scriptFile;
    $projectRoot = str_replace('\\', '/', realpath(WB_ROOT) ?: WB_ROOT);

    if ($scriptName === '' || $scriptFile === '' || !str_starts_with($scriptFile, $projectRoot)) {
        $fallback = rtrim(str_replace('\\', '/', dirname($scriptName)), '/.');

        return $fallback === '/' ? '' : $fallback;
    }

    $relative = ltrim(substr($scriptFile, strlen($projectRoot)), '/');
    $relativeSegments = $relative === '' ? [] : explode('/', $relative);
    $scriptSegments = $scriptName === '' ? [] : explode('/', trim($scriptName, '/'));

    if ($relativeSegments === [] || count($scriptSegments) < count($relativeSegments)) {
        $fallback = rtrim(str_replace('\\', '/', dirname($scriptName)), '/.');

        return $fallback === '/' ? '' : $fallback;
    }

    $baseSegments = array_slice($scriptSegments, 0, count($scriptSegments) - count($relativeSegments));
    $basePath = '/' . implode('/', $baseSegments);
    $basePath = rtrim(preg_replace('#/+#', '/', $basePath) ?: '/', '/');

    return $basePath === '/' ? '' : $basePath;
}

function wb_url(string $path = ''): string
{
    $basePath = WB_BASE_PATH;

    if ($path === '' || $path === '/') {
        return $basePath === '' ? '/' : $basePath . '/';
    }

    $normalized = '/' . ltrim($path, '/');

    return ($basePath === '' ? '' : $basePath) . $normalized;
}

function wb_request_origin(): ?string
{
    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));

    if ($host === '') {
        return null;
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';

    return $scheme . '://' . $host;
}

function wb_absolute_url(string $path = '', ?string $origin = null): ?string
{
    $origin ??= wb_request_origin();

    if ($origin === null || $origin === '') {
        return null;
    }

    return rtrim($origin, '/') . wb_url($path);
}

function wb_cookie_path(): string
{
    $base = wb_url('/');

    return $base === '' ? '/' : $base;
}

function wb_storage_path(string $relative = ''): string
{
    $path = WB_STORAGE;

    if ($relative === '') {
        return $path;
    }

    return $path . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative);
}

function wb_request_method(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

function wb_is_json_request(): bool
{
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));

    return str_contains($contentType, 'application/json');
}

function wb_request_data(): array
{
    if (wb_is_json_request()) {
        $payload = json_decode((string) file_get_contents('php://input'), true);

        return is_array($payload) ? $payload : [];
    }

    return $_POST;
}

function wb_json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function wb_error_response(string $message, int $status = 400, array $extra = []): never
{
    wb_json_response([
        'ok' => false,
        'message' => $message,
        'errors' => $extra,
    ], $status);
}

/**
 * @param array<string, mixed> $maintenance
 */
function wb_maintenance_response(array $maintenance, int $status = 503): never
{
    wb_json_response([
        'ok' => false,
        'message' => (string) ($maintenance['message'] ?? WbFileBrowser\MaintenanceMode::defaultMessage()),
        'maintenance' => $maintenance,
    ], $status);
}

function wb_blocked_response(WbFileBrowser\BlockedAccessException $exception, int $status = 403): never
{
    wb_json_response([
        'ok' => false,
        'message' => $exception->getMessage(),
        'blocked' => $exception->payload(),
    ], $status);
}

function wb_redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function wb_countdown_label(int $remainingSeconds): string
{
    $remaining = max(0, $remainingSeconds);
    $hours = (int) floor($remaining / 3600);
    $minutes = (int) floor(($remaining % 3600) / 60);
    $seconds = $remaining % 60;

    if ($hours > 0) {
        return sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds);
    }

    return sprintf('%02d:%02d', $minutes, $seconds);
}

/**
 * @param array<string, mixed> $blocked
 */
function wb_blocked_page(array $blocked): never
{
    $headers = WbFileBrowser\Security::pageHeaders();
    $headers['Content-Security-Policy'] = "default-src 'self'; script-src 'self'; connect-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; media-src 'self' blob:; frame-src 'self' blob:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";

    foreach ($headers as $headerName => $headerValue) {
        header($headerName . ': ' . $headerValue);
    }

    http_response_code(403);
    $blockedUntil = is_string($blocked['blocked_until'] ?? null) ? (string) $blocked['blocked_until'] : '';
    $blockedPermanently = !empty($blocked['blocked_permanently']);
    $blockedUntilTimestamp = $blockedUntil === '' ? 0 : (strtotime($blockedUntil) ?: 0);
    $statusLabel = $blockedPermanently
        ? 'Permanently'
        : ($blockedUntilTimestamp > 0 ? wb_countdown_label($blockedUntilTimestamp - time()) : 'Temporarily');

    echo '<!doctype html><html lang="en"><head>' . wb_page_head('You have been blocked | wb-filebrowser') . '</head><body class="install-shell"><main class="install-layout"><section class="install-card blocked-card"><div class="install-header blocked-card__header"><p class="install-kicker">Blocked</p><h1>You have been blocked</h1><p class="blocked-card__status"' . ($blockedUntilTimestamp > 0 ? ' data-blocked-until-ts="' . $blockedUntilTimestamp . '"' : '') . '>' . wb_h($statusLabel) . '</p></div></section></main><script src="' . wb_h(wb_url('/media/blocked-countdown.js')) . '"></script></body></html>';
    exit;
}

/**
 * @param array<string, mixed> $maintenance
 */
function wb_maintenance_page(array $maintenance): never
{
    WbFileBrowser\Security::sendPageHeaders();
    http_response_code(503);
    $message = trim((string) ($maintenance['message'] ?? '')) !== ''
        ? (string) $maintenance['message']
        : WbFileBrowser\MaintenanceMode::defaultMessage();

    echo '<!doctype html><html lang="en"><head>' . wb_page_head('Maintenance in progress | wb-filebrowser') . '</head><body class="install-shell"><main class="install-layout"><section class="install-card"><div class="install-header"><p class="install-kicker">Maintenance</p><h1>The file browser is temporarily unavailable</h1><p>' . nl2br(wb_h($message), false) . '</p></div></section></main></body></html>';
    exit;
}

function wb_parse_bool(mixed $value): bool
{
    if (is_bool($value)) {
        return $value;
    }

    if (is_int($value)) {
        return $value === 1;
    }

    $normalized = strtolower(trim((string) $value));

    return in_array($normalized, ['1', 'true', 'yes', 'on'], true);
}

function wb_random_token(int $bytes = 16): string
{
    return bin2hex(random_bytes($bytes));
}

function wb_json_html(mixed $value): string
{
    return (string) json_encode(
        $value,
        JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE
        | JSON_HEX_TAG
        | JSON_HEX_AMP
        | JSON_HEX_APOS
        | JSON_HEX_QUOT
    );
}

function wb_bootstrap_script_tag(array $bootstrap): string
{
    return '<script id="wb-bootstrap" type="application/json">' . wb_json_html($bootstrap) . '</script>';
}

function wb_asset_url(string $path): string
{
    // App assets are served with long-lived default caching (browsers and any
    // CDN in front), so every deploy must produce a different URL. The
    // filemtime changes whenever the build output is replaced.
    $version = is_file(dirname(__DIR__) . $path) ? (string) filemtime(dirname(__DIR__) . $path) : '1';

    return wb_url($path . '?v=' . $version);
}

function wb_page_head(string $title): string
{
    $stylesheetPath = dirname(__DIR__) . '/assets/app.css';
    $stylesheetVersion = is_file($stylesheetPath) ? (string) filemtime($stylesheetPath) : '1';

    return implode("\n", [
        '<meta charset="utf-8">',
        '<meta name="viewport" content="width=device-width, initial-scale=1">',
        '<title>' . wb_h($title) . '</title>',
        '<link rel="icon" type="image/webp" href="' . wb_h(wb_url('/media/forum-logo.webp')) . '">',
        '<link rel="stylesheet" href="' . wb_h(wb_url('/assets/app.css?v=' . $stylesheetVersion)) . '">',
    ]);
}

function wb_normalize_name(string $value): string
{
    $value = trim($value);
    $value = preg_replace('/[\x00-\x1F\x7F]/u', '', $value) ?? $value;

    return trim($value);
}

function wb_validate_entry_name(string $value, string $kind = 'item'): string
{
    $name = wb_normalize_name($value);

    if ($name === '') {
        throw new InvalidArgumentException(ucfirst($kind) . ' name is required.');
    }

    if (mb_strlen($name) > 255) {
        throw new InvalidArgumentException(ucfirst($kind) . ' name must be 255 characters or fewer.');
    }

    if (preg_match('#[\\\\/]#', $name)) {
        throw new InvalidArgumentException(ucfirst($kind) . ' name cannot contain path separators.');
    }

    if (in_array($name, ['.', '..'], true)) {
        throw new InvalidArgumentException(ucfirst($kind) . ' name is invalid.');
    }

    return $name;
}

function wb_format_bytes(?int $bytes): string
{
    if ($bytes === null || $bytes < 0) {
        return 'Unknown';
    }

    if ($bytes === 0) {
        return '0 B';
    }

    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $power = min((int) floor(log($bytes, 1024)), count($units) - 1);
    $value = $bytes / (1024 ** $power);

    return sprintf($value >= 10 || $power === 0 ? '%.0f %s' : '%.1f %s', $value, $units[$power]);
}

function wb_relative_time(?string $isoDate): string
{
    if ($isoDate === null || $isoDate === '') {
        return 'Unknown';
    }

    $timestamp = strtotime($isoDate);

    if ($timestamp === false) {
        return $isoDate;
    }

    $delta = time() - $timestamp;
    $future = $delta < 0;
    $delta = abs($delta);

    $units = [
        31536000 => 'year',
        2592000 => 'month',
        604800 => 'week',
        86400 => 'day',
        3600 => 'hour',
        60 => 'minute',
    ];

    foreach ($units as $seconds => $label) {
        if ($delta >= $seconds) {
            $value = (int) floor($delta / $seconds);
            $suffix = $value === 1 ? $label : $label . 's';

            return $future ? "in {$value} {$suffix}" : "{$value} {$suffix} ago";
        }
    }

    return $future ? 'in a moment' : 'just now';
}

/**
 * @return array<int, string>
 */
function wb_text_preview_extensions(): array
{
    static $extensions = [
        'json', 'md', 'markdown', 'xml', 'yml', 'yaml', 'js', 'ts', 'php', 'css', 'html', 'sql',
        'py', 'pyw', 'pyi', 'mjs', 'cjs', 'jsx', 'tsx', 'mts', 'cts', 'phtml', 'java', 'c', 'h',
        'cpp', 'cc', 'cxx', 'hpp', 'hxx', 'cs', 'rs', 'go', 'rb', 'erb', 'sh', 'bash', 'zsh',
        'fish', 'htm', 'xsl', 'xsd', 'vue', 'svelte', 'scss', 'sass', 'less', 'jsonc', 'swift',
        'kt', 'kts', 'lua', 'r', 'toml', 'ini', 'conf', 'cfg', 'env', 'txt', 'log',
        'asm', 's', 'inc', 'z80', 'zig', 'zon', 'clj', 'cljs', 'cljc', 'edn', 'cmake', 'diff',
        'patch', 'erl', 'hrl', 'f', 'f77', 'f90', 'f95', 'f03', 'f08', 'for', 'hs', 'jl',
        'pas', 'pp', 'pl', 'pm', 'ps1', 'psm1', 'psd1', 'proto', 'scm', 'ss', 'v', 'vh',
        'sv', 'svh', 'vhd', 'vhdl', 'wat', 'wast', 'd',
    ];

    return $extensions;
}

function wb_file_extension_badge(string $extension): string
{
    $badge = strtoupper(ltrim(trim($extension), '.'));

    if ($badge === '') {
        return 'FILE';
    }

    return substr($badge, 0, 10);
}

/**
 * @return array{variant: string, icon: string, label: string}
 */
function wb_file_fallback_metadata(string $extension, string $mimeType = ''): array
{
    $extension = strtolower(ltrim(trim($extension), '.'));
    $mimeType = strtolower(trim($mimeType));

    if ($extension === 'firefly') {
        return ['variant' => 'config', 'icon' => 'firefly', 'label' => 'Firefly config'];
    }

    if (in_array($extension, ['i64', 'idb'], true)) {
        return ['variant' => 'database', 'icon' => 'ida', 'label' => 'IDA analysis database'];
    }

    if (in_array($extension, ['db', 'sqlite', 'sqlite3', 'db3'], true)
        || in_array($mimeType, ['application/vnd.sqlite3', 'application/x-sqlite3'], true)) {
        return ['variant' => 'database', 'icon' => 'database', 'label' => 'Database file'];
    }

    // Source and configuration icons do not change text preview behavior.
    foreach ([
        'python' => ['py', 'pyw', 'pyi'],
        'javascript' => ['js', 'mjs', 'cjs', 'jsx'],
        'typescript' => ['ts', 'tsx', 'mts', 'cts'],
        'php' => ['php', 'phtml'],
        'java' => ['java', 'class'],
        'c' => ['c', 'h'],
        'cpp' => ['cpp', 'cc', 'cxx', 'hpp', 'hxx'],
        'csharp' => ['cs'],
        'rust' => ['rs'],
        'go' => ['go'],
        'ruby' => ['rb', 'erb'],
        'shell' => ['sh', 'bash', 'zsh', 'fish'],
        'html' => ['html', 'htm'],
        'css' => ['css', 'scss', 'sass', 'less'],
        'json' => ['json', 'jsonc'],
        'yaml' => ['yaml', 'yml'],
        'xml' => ['xml', 'xsl', 'xsd'],
        'sql' => ['sql'],
        'markdown' => ['md', 'markdown'],
        'swift' => ['swift'],
        'kotlin' => ['kt', 'kts'],
        'lua' => ['lua'],
        'r' => ['r'],
        'vue' => ['vue'],
        'svelte' => ['svelte'],
        'toml' => ['toml'],
        'text' => ['txt', 'log', 'ini', 'conf', 'cfg', 'env'],
    ] as $language => $extensions) {
        if (in_array($extension, $extensions, true)) {
            return ['variant' => 'source', 'icon' => $language, 'label' => strtoupper($extension) . ' source / text file'];
        }
    }

    if (in_array($extension, ['deb', 'rpm', 'apk', 'dmg', 'iso', 'appimage', 'snap', 'flatpak', 'msix', 'wasm'], true)) {
        return ['variant' => 'package', 'icon' => $extension, 'label' => $extension === 'wasm' ? 'WebAssembly module' : 'Installable package'];
    }

    if ($extension === 'jar' || $mimeType === 'application/java-archive') {
        return [
            'variant' => 'jar',
            'icon' => 'jar',
            'label' => 'Java archive',
        ];
    }

    // Specific extensions take priority over MIME types shared by EXE and DLL files.
    if ($extension === 'dll') {
        return ['variant' => 'dll', 'icon' => 'dll', 'label' => 'Windows shared library'];
    }

    if (in_array($extension, ['elf', 'so', 'o', 'a', 'run'], true)
        || in_array($mimeType, ['application/x-elf', 'application/x-executable', 'application/x-pie-executable', 'application/x-sharedlib', 'application/x-object'], true)) {
        return ['variant' => 'linux', 'icon' => 'linux', 'label' => 'Linux binary'];
    }

    foreach ([
        'zip' => ['zip', 'application/zip', 'application/x-zip-compressed'],
        'rar' => ['rar', 'application/vnd.rar', 'application/x-rar-compressed'],
        '7z' => ['7z', 'application/x-7z-compressed'],
    ] as $format => $types) {
        if ($extension === $format || in_array($mimeType, array_slice($types, 1), true)) {
            return ['variant' => 'archive', 'icon' => $format, 'label' => strtoupper($format) . ' archive'];
        }
    }

    if ($extension === 'exe' || in_array($mimeType, ['application/vnd.microsoft.portable-executable', 'application/x-msdownload'], true)) {
        return [
            'variant' => 'exe',
            'icon' => 'exe',
            'label' => 'Windows executable',
        ];
    }

    if (in_array($extension, ['msi', 'bat', 'cmd', 'com', 'scr', 'ps1'], true)) {
        return [
            'variant' => 'executable',
            'icon' => 'executable',
            'label' => 'Executable file',
        ];
    }

    if (
        in_array($extension, ['zip', 'rar', '7z', 'tar', 'gz', 'bz2', 'xz', 'tgz', 'tbz', 'tbz2', 'txz', 'zst', 'tzst', 'lz', 'lzma', 'lz4', 'bz', 'z', 'cab', 'ar', 'cpio'], true)
        || in_array($mimeType, ['application/zip', 'application/x-7z-compressed', 'application/x-rar-compressed', 'application/gzip', 'application/x-tar', 'application/x-bzip2', 'application/x-xz', 'application/zstd', 'application/x-cpio', 'application/vnd.ms-cab-compressed'], true)
    ) {
        return [
            'variant' => 'archive',
            'icon' => 'archive',
            'label' => 'Archive file',
        ];
    }

    if (
        in_array($extension, ['apk', 'dmg', 'pkg', 'iso', 'deb', 'rpm', 'appimage', 'snap', 'flatpak', 'flatpakref', 'msix', 'appx', 'vhd', 'vhdx', 'qcow2', 'img'], true)
        || in_array($mimeType, ['application/vnd.android.package-archive', 'application/x-iso9660-image'], true)
    ) {
        return [
            'variant' => 'package',
            'icon' => 'package',
            'label' => 'Installable package',
        ];
    }

    return [
        'variant' => 'binary',
        'icon' => 'binary',
        'label' => 'Binary file',
    ];
}

/**
 * @return array{
 *   preview_mode: string,
 *   fallback_variant: ?string,
 *   fallback_icon_url: ?string,
 *   fallback_label: ?string
 * }
 */
function wb_embed_media_mime_type(string $extension): ?string
{
    return match (strtolower(trim($extension))) {
        'mp4' => 'video/mp4',
        'm4v' => 'video/mp4',
        'webm' => 'video/webm',
        'mov' => 'video/quicktime',
        'ogv' => 'video/ogg',
        'mp3' => 'audio/mpeg',
        'm4a' => 'audio/mp4',
        'aac' => 'audio/aac',
        'ogg' => 'audio/ogg',
        'oga' => 'audio/ogg',
        'opus' => 'audio/ogg',
        'wav' => 'audio/wav',
        'flac' => 'audio/flac',
        'weba' => 'audio/webm',
        default => null,
    };
}

function wb_file_preview_metadata(string $mimeType, string $extension): array
{
    $mimeType = strtolower(trim($mimeType));
    $extension = strtolower(ltrim(trim($extension), '.'));

    $fileIcon = wb_file_fallback_metadata($extension, $mimeType)['icon'];
    $fileIconPath = dirname(__DIR__) . '/media/file-fallbacks/' . $fileIcon . '.svg';
    $fileIconUrl = wb_url('/media/file-fallbacks/' . $fileIcon . '.svg?v=' . (is_file($fileIconPath) ? filemtime($fileIconPath) : '1'));

    if (str_starts_with($mimeType, 'image/')) {
        return [
            'file_icon_url' => $fileIconUrl,
            'preview_mode' => 'image',
            'fallback_variant' => null,
            'fallback_icon_url' => null,
            'fallback_label' => null,
        ];
    }

    if ($mimeType === 'application/pdf') {
        return [
            'file_icon_url' => $fileIconUrl,
            'preview_mode' => 'pdf',
            'fallback_variant' => null,
            'fallback_icon_url' => null,
            'fallback_label' => null,
        ];
    }

    if (str_starts_with($mimeType, 'video/')) {
        return [
            'file_icon_url' => $fileIconUrl,
            'preview_mode' => 'video',
            'fallback_variant' => null,
            'fallback_icon_url' => null,
            'fallback_label' => null,
        ];
    }

    if (str_starts_with($mimeType, 'audio/')) {
        return [
            'file_icon_url' => $fileIconUrl,
            'preview_mode' => 'audio',
            'fallback_variant' => null,
            'fallback_icon_url' => null,
            'fallback_label' => null,
        ];
    }

    if (str_starts_with($mimeType, 'text/') || in_array($extension, wb_text_preview_extensions(), true)) {
        return [
            'file_icon_url' => $fileIconUrl,
            'preview_mode' => 'text',
            'fallback_variant' => null,
            'fallback_icon_url' => null,
            'fallback_label' => null,
        ];
    }

    $fallback = wb_file_fallback_metadata($extension, $mimeType);
    $fallbackIconName = $fallback['icon'] . '.svg';
    $fallbackIconPath = dirname(__DIR__) . '/media/file-fallbacks/' . $fallbackIconName;
    $fallbackIconVersion = is_file($fallbackIconPath) ? (string) filemtime($fallbackIconPath) : '1';

    return [
        'file_icon_url' => $fileIconUrl,
            'preview_mode' => 'download',
        'fallback_variant' => $fallback['variant'],
        'fallback_icon_url' => wb_url('/media/file-fallbacks/' . $fallbackIconName . '?v=' . $fallbackIconVersion),
        'fallback_label' => $fallback['label'],
    ];
}
