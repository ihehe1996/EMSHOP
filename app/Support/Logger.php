<?php

declare(strict_types=1);

namespace App\Support;

/**
 * 程序日志（文件）。
 *
 * 落盘规则：
 *   <日志根目录>/YYYY-MM/YYYY-MM-DD.log   —— 按天切文件、按月建目录
 *   默认根目录 <项目根>/logs；
 *   可用环境变量 EM_LOG_DIR（.env 或系统环境变量）或同名常量覆盖，
 *   相对路径按项目根解析。
 *
 * 每条日志一行：时间 / 级别 / req / IP / 消息 / 上下文 JSON，整条写在同一行，
 * 方便 grep、tail，也方便脚本按行解析。
 *
 * 插件日志：统一写在 <日志根目录>/plugins/<插件名>/YYYY-MM/YYYY-MM-DD.log，
 * 由 Logger::pluginLog() 落盘，插件自己不要再往 content/server 等位置写日志文件。
 *
 * 与 em_system_log 的分工：
 *   - 这张表记**业务审计**（谁在后台做了什么），要检索、要挂后台 UI；
 *   - 本类记**程序日志**（报错、未捕获异常、致命错误、运行上下文），
 *     数据库挂了也要能写 —— 所以这里不碰数据库，只写文件。
 *
 * 使用：
 *   Logger::info('订单发货完成', ['order_id' => 5]);
 *   Logger::error('发货回调鉴权失败', ['reason' => 'sign_mismatch']);
 *   Logger::exception($e);               // 带类名、file:line、堆栈
 *   Logger::registerErrorHandlers();     // init.php 里调用一次
 *
 * 设计约束：
 *   - 任何情况下都不抛异常、不影响业务主流程；
 *   - 敏感字段脱敏：密码/密钥/令牌/签名/Cookie/Authorization 等通过字段名识别并替换为 ***，
 *     请求行 URI 里的敏感查询参数同样打码；其余内容原样记录，访问控制由站点负责
 *     （logs 已配 web.config / .htaccess 拦截，直连返回 404）；
 *   - 只做 UTF-8 清洗，不截断长度（便于事后完整还原请求与堆栈）；
 *   - 方法签名对齐 PSR-3 的 debug/info/warning/error + context，
 *     将来换 Monolog 之类的实现，调用点不用改。
 */
final class Logger
{
    /** @var array<string, int> 级别 → 权重 */
    private const LEVELS = [
        'debug'   => 0,
        'info'    => 1,
        'warning' => 2,
        'error'   => 3,
    ];

    /** @var bool 全局处理器是否已注册 */
    private static $handlersRegistered = false;

    /** @var string 当前进程的请求标识（用于把多条日志串起来） */
    private static $requestId = '';

    /**
     * 已由错误处理器记录的错误，用于 shutdown 去重。
     *
     * E_USER_ERROR 这类会终止脚本的错误会先经过 set_error_handler，再在 shutdown
     * 里出现在 error_get_last() 中；不去重就会写两条。
     *
     * @var array{type: int, message: string, file: string, line: int}|null
     */
    private static $lastHandledError;

    public static function debug(string $message, array $context = []): void
    {
        self::log('debug', $message, $context);
    }

    public static function info(string $message, array $context = []): void
    {
        self::log('info', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::log('warning', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::log('error', $message, $context);
    }

    /**
     * 写一条日志。级别低于 EM_LOG_LEVEL（默认 info）的会直接丢弃。
     *
     * @param array<string, mixed> $context
     */
    public static function log(string $level, string $message, array $context = []): void
    {
        $level = strtolower($level);
        if (!isset(self::LEVELS[$level])) {
            $level = 'info';
        }

        if (self::LEVELS[$level] < self::LEVELS[self::minLevel()]) {
            return;
        }

        self::write($level, $message, $context);
    }

    /**
     * 记录异常：类名 + 消息 + file:line + 堆栈。
     */
    public static function exception(\Throwable $e, string $prefix = ''): void
    {
        $message = get_class($e) . ': ' . $e->getMessage();
        if ($prefix !== '') {
            $message = $prefix . ' ' . $message;
        }

        $trace = explode("\n", $e->getTraceAsString());

        self::log('error', $message, [
            'file'  => $e->getFile(),
            'line'  => $e->getLine(),
            'trace' => implode("\n", $trace),
        ]);
    }

    /**
     * 注册全局 PHP 错误 / 未捕获异常 / 致命错误处理器。
     *
     * 只补日志，不改变原有行为：错误处理器返回 false，PHP 默认处理照旧。
     * 应在 init.php 里尽量早调用，才能兜住启动阶段的错误。
     */
    public static function registerErrorHandlers(): void
    {
        if (self::$handlersRegistered) {
            return;
        }
        self::$handlersRegistered = true;

        set_error_handler(static function (int $errno, string $errstr, string $errfile = '', int $errline = 0): bool {
            try {
                // 遵循 error_reporting() 与 @ 抑制：被抑制的错误不落盘
                if ((error_reporting() & $errno) === 0) {
                    return false;
                }

                if (in_array($errno, [E_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                    $level = 'error';
                } elseif (in_array($errno, [E_NOTICE, E_USER_NOTICE, E_DEPRECATED, E_USER_DEPRECATED, E_STRICT], true)) {
                    // 通知/过时用法属于噪音，只在 debug 级别下记录
                    $level = 'debug';
                } else {
                    $level = 'warning';
                }

                self::log($level, self::errorTypeName($errno) . ': ' . $errstr, [
                    'file' => $errfile,
                    'line' => $errline,
                ]);

                self::$lastHandledError = [
                    'type'    => $errno,
                    'message' => $errstr,
                    'file'    => $errfile,
                    'line'    => $errline,
                ];
            } catch (\Throwable $ignore) {
                // 日志失败不改变 PHP 默认处理
            }

            // 继续走 PHP 默认错误处理（写 error_log），保持原有可观测性
            return false;
        });

        set_exception_handler(static function (\Throwable $e): void {
            try {
                self::exception($e, 'Uncaught');
            } catch (\Throwable $ignore) {
            }

            // 保留 PHP 原本写服务器错误日志的行为
            error_log('[EMSHOP] Uncaught ' . get_class($e) . ': ' . $e->getMessage()
                . ' in ' . $e->getFile() . ':' . $e->getLine());

            if (!headers_sent()) {
                http_response_code(500);
            }

            // display_errors 开启（一般是开发环境）时，仍把错误打到页面上
            if (filter_var((string) ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN)) {
                echo 'Fatal error: Uncaught ', get_class($e), ': ', $e->getMessage(), "\n", $e->getTraceAsString();
            }
        });

        register_shutdown_function(static function (): void {
            try {
                $last = error_get_last();
                if (!is_array($last)) {
                    return;
                }

                $fatal = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_RECOVERABLE_ERROR | E_USER_ERROR;
                if (((int) $last['type'] & $fatal) === 0) {
                    return;
                }

                // 同一条错误已经由错误处理器记过（如 E_USER_ERROR），不再重复写
                $handled = self::$lastHandledError;
                if (is_array($handled)
                    && (int) $handled['type'] === (int) $last['type']
                    && $handled['message'] === (string) $last['message']
                    && $handled['file'] === (string) $last['file']
                    && (int) $handled['line'] === (int) $last['line']
                ) {
                    return;
                }

                self::log('error', 'Fatal error: ' . (string) $last['message'], [
                    'file' => (string) $last['file'],
                    'line' => (int) $last['line'],
                ]);
            } catch (\Throwable $ignore) {
            }
        });
    }

    /** @var bool 请求访问日志是否已注册 */
    private static $requestLoggingRegistered = false;

    /**
     * 注册「每个请求记一行」的访问日志。
     *
     * 只在 HTTP 请求下生效（CLI / 常驻 worker 跳过）。在 shutdown 阶段写，
     * 所以能拿到最终状态码和总耗时，未捕获异常也能记到。
     *
     * 记录内容：方法 + 主机 + URI -> 状态码、耗时、操作者、会话指纹、是否 Ajax，
     * 以及请求头、请求参数（GET / POST / JSON body / 上传文件元信息）。
     *
     * 敏感字段（Cookie 整个值、Authorization、password/token/secret/sign 等字段）
     * 一律脱敏为 ***，URI 查询串里的敏感参数同样打码；其余内容不截断。
     * 上传文件只记字段名、文件名、大小、MIME，不记内容。
     *
     * 访问日志及其参数/请求头始终记录，没有开关。
     */
    public static function registerRequestLogging(): void
    {
        if (self::$requestLoggingRegistered) {
            return;
        }
        self::$requestLoggingRegistered = true;

        // CLI / Swoole 等常驻进程不是 HTTP 请求，不记
        if (PHP_SAPI === 'cli') {
            return;
        }

        $start = microtime(true);

        register_shutdown_function(static function () use ($start): void {
            try {
                $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
                $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
                $uri = self::maskUri((string) ($_SERVER['REQUEST_URI'] ?? ''));

                $status = function_exists('http_response_code') ? (int) http_response_code() : 0;

                $context = [
                    'ms'   => round((microtime(true) - $start) * 1000, 1),
                    'uid'  => self::requestUser(),
                    'sess' => self::sessionFingerprint(),
                ];
                if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                    $context['ajax'] = 1;
                }

                $headers = self::requestHeaders();
                if ($headers !== []) {
                    $context['headers'] = $headers;
                }

                $params = self::requestParams();
                if ($params !== []) {
                    $context['params'] = $params;
                }

                self::log('info', $method . ' ' . $host . $uri . ' -> ' . ($status > 0 ? $status : '-'), $context);
            } catch (\Throwable $ignore) {
                // 访问日志失败不影响响应
            }
        });
    }

    /**
     * 当前请求的操作者：后台管理员优先，其次前台用户，都没有记为 guest。
     */
    private static function requestUser(): string
    {
        $adminKey = defined('EM_AUTH_SESSION_KEY') ? (string) constant('EM_AUTH_SESSION_KEY') : 'em_admin_auth';
        $admin = $_SESSION[$adminKey] ?? null;
        if (is_array($admin) && (int) ($admin['id'] ?? 0) > 0) {
            return 'admin:' . (int) $admin['id'];
        }

        $front = $_SESSION['em_front_user'] ?? null;
        if (is_array($front) && (int) ($front['id'] ?? 0) > 0) {
            return 'user:' . (int) $front['id'];
        }

        return 'guest';
    }

    /**
     * 请求所属会话的不可逆指纹，用于在 Cookie 打码后仍能把同一会话的多个请求串起来。
     *
     * 来源优先级：PHP session_id → session cookie 原值 → 游客签名 cookie 原值。
     * 只保留 sha256 前 12 位；原始 session/游客凭据不落盘，也无法从指纹反推。
     * 注意登录/退出会 session_regenerate_id，指纹随之更换（旧会话的请求仍用旧指纹）。
     */
    private static function sessionFingerprint(): string
    {
        $raw = '';
        $sid = session_id();
        if ($sid !== '') {
            $raw = 'sid:' . $sid;
        } else {
            $name = session_name();
            $cookie = $name !== '' ? (string) ($_COOKIE[$name] ?? '') : '';
            if ($cookie !== '') {
                $raw = 'sid:' . $cookie;
            } elseif (!empty($_COOKIE['em_guest_token_v2'])) {
                $raw = 'guest:' . (string) $_COOKIE['em_guest_token_v2'];
            }
        }

        if ($raw === '') {
            return '-';
        }

        return substr(hash('sha256', 'em_reqlog|' . $raw), 0, 12);
    }

    /**
     * 收集本次请求的请求头（Cookie / Authorization 等敏感头已脱敏）。
     *
     * 从 $_SERVER 还原：HTTP_* 转回原始头名，另补 Content-Type / Content-Length。
     * 始终记录。
     *
     * @return array<string, string>
     */
    private static function requestHeaders(): array
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (!is_string($key) || !is_string($value)) {
                continue;
            }

            if (strncmp($key, 'HTTP_', 5) === 0) {
                $name = substr($key, 5);
            } elseif ($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH') {
                $name = $key;
            } else {
                continue;
            }

            // HTTP_USER_AGENT → User-Agent
            $name = ucwords(strtolower(str_replace('_', '-', $name)), '-');
            $lower = strtolower($name);
            if ($lower === 'cookie' || $lower === 'set-cookie') {
                // Cookie 里是会话凭据，整个值不落盘
                $headers[$name] = '***';
            } else {
                $masked = LogSanitizer::maskFields([
                    $name => LogSanitizer::maskAssignments(self::truncateParam($value)),
                ]);
                $headers[$name] = (string) ($masked[$name] ?? '***');
            }

            if (count($headers) >= 40) {
                break;
            }
        }

        return $headers;
    }

    /**
     * 收集本次请求的参数：GET / POST / JSON body / 上传文件元信息。
     *
     * 参数原样记录，不做字段打码、不截断。
     * 文件只记元信息，不读内容。
     *
     * @return array<string, mixed>
     */
    private static function requestParams(): array
    {
        $params = [];

        $get = self::normalizeParams($_GET);
        if ($get !== []) {
            $params['get'] = $get;
        }

        $post = self::normalizeParams($_POST);
        if ($post !== []) {
            $params['post'] = $post;
        }

        // application/json 请求不会填充 $_POST，参数在 php://input 里
        if ($post === []
            && stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false
        ) {
            $raw = self::readRawBody();
            if ($raw !== '') {
                // 非 UTF-8 的请求体（老客户端 GBK、乱码扫描器）会让 json_decode 失败、
                // json_encode 把整段降级成 null，先洗成合法 UTF-8 再处理
                $raw = self::scrubUtf8($raw);
                $decoded = json_decode($raw, true);
                $params['post'] = is_array($decoded)
                    ? self::normalizeParams($decoded)
                    : LogSanitizer::maskAssignments(self::truncateParam($raw));
            }
        }

        $files = self::fileParams();
        if ($files !== []) {
            $params['files'] = $files;
        }

        return $params;
    }

    /**
     * 递归规范化参数：UTF-8 清洗、敏感字段脱敏，不截断。
     *
     * @param array<mixed> $params
     * @return array<mixed>
     */
    private static function normalizeParams(array $params, int $depth = 0): array
    {
        if ($depth > 3) {
            return ['_nested' => 'too_deep'];
        }

        $out = [];
        foreach ($params as $key => $value) {
            $name = self::scrubUtf8((string) $key);

            if (LogSanitizer::isSensitiveKey($name)) {
                $out[$name] = ($value === null || $value === '' || $value === []) ? $value : '***';
                continue;
            }

            if (is_array($value)) {
                $out[$name] = self::normalizeParams($value, $depth + 1);
            } elseif (is_string($value)) {
                $out[$name] = LogSanitizer::maskAssignments(self::truncateParam($value));
            } elseif (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
                $out[$name] = $value;
            } else {
                $out[$name] = '***';
            }
        }

        return $out;
    }

    /**
     * 给 URI 查询串里的敏感参数打码（如 /notify?...&sign=xxx、?token=xxx）。
     *
     * 参数名按 rawurldecode 后匹配敏感字段规则；值统一替换为 ***，路径部分不动。
     */
    private static function maskUri(string $uri): string
    {
        $pos = strpos($uri, '?');
        if ($pos === false) {
            return $uri;
        }

        $path = substr($uri, 0, $pos);
        $query = substr($uri, $pos + 1);
        if ($query === '') {
            return $uri;
        }

        $parts = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            $eq = strpos($pair, '=');
            if ($eq === false) {
                $parts[] = $pair;
                continue;
            }
            $name = substr($pair, 0, $eq);
            $value = substr($pair, $eq + 1);
            if ($value !== '' && LogSanitizer::isSensitiveKey(rawurldecode($name))) {
                $parts[] = $name . '=***';
            } else {
                $parts[] = $pair;
            }
        }

        return $path . '?' . implode('&', $parts);
    }

    /**
     * 单值仅做 UTF-8 清洗，不截断。
     */
    private static function truncateParam(string $value): string
    {
        return self::scrubUtf8($value);
    }

    /**
     * 把非 UTF-8 的字节串洗成合法 UTF-8（非法字节替换为 U+FFFD）。
     *
     * 日志最终要 json_encode，遇到非法 UTF-8 会把整个值降级成 null；
     * 请求参数、异常消息都可能带乱码，写入前统一处理。
     */
    private static function scrubUtf8(string $value): string
    {
        if ($value === '' || mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        if (function_exists('mb_scrub')) {
            return (string) mb_scrub($value, 'UTF-8');
        }

        return (string) mb_convert_encoding($value, 'UTF-8', 'UTF-8');
    }

    /**
     * 递归清洗 context 里的字符串，保证 json_encode 不会因非法 UTF-8 产 null。
     *
     * @param array<mixed> $context
     * @return array<mixed>
     */
    private static function scrubContext(array $context, int $depth = 0): array
    {
        if ($depth > 4) {
            return ['_nested' => 'too_deep'];
        }

        $out = [];
        foreach ($context as $key => $value) {
            $name = is_string($key) ? self::scrubUtf8($key) : $key;

            if (is_string($value)) {
                // 值本身可能是 JSON/查询串文本（如上游报文），同样做一次敏感赋值屏蔽
                $out[$name] = LogSanitizer::maskAssignments(self::scrubUtf8($value));
            } elseif (is_array($value)) {
                $out[$name] = self::scrubContext($value, $depth + 1);
            } else {
                $out[$name] = $value;
            }
        }

        return $out;
    }

    /**
     * 读取原始请求体（仅 JSON 请求用，完整读取）。
     */
    private static function readRawBody(): string
    {
        $fp = @fopen('php://input', 'rb');
        if (!is_resource($fp)) {
            return '';
        }

        $raw = @stream_get_contents($fp);
        @fclose($fp);

        return is_string($raw) ? $raw : '';
    }

    /**
     * 上传文件只记字段名、文件名、大小、MIME —— 不读内容、不记临时路径。
     *
     * @return array<string, array<string, mixed>>
     */
    private static function fileParams(): array
    {
        if (empty($_FILES) || !is_array($_FILES)) {
            return [];
        }

        $out = [];
        foreach ($_FILES as $field => $info) {
            if (!is_array($info)) {
                continue;
            }

            $name = $info['name'] ?? null;
            if (is_array($name)) {
                $out[(string) $field] = ['count' => count($name)];
                continue;
            }

            $out[(string) $field] = [
                'name' => self::truncateParam((string) ($info['name'] ?? '')),
                'size' => (int) ($info['size'] ?? 0),
                'type' => self::truncateParam((string) ($info['type'] ?? '')),
            ];
        }

        return $out;
    }

    /**
     * 今天的日志文件绝对路径（后台查看日志、测试用）。
     */
    public static function currentFile(): string
    {
        return self::fileFor(time());
    }

    /**
     * 日志根目录（插件或其他模块需要拼接自己的子目录时用）。
     */
    public static function directory(): string
    {
        return self::logDir();
    }

    /**
     * 插件日志：写入 <日志根目录>/plugins/<插件名>/YYYY-MM/YYYY-MM-DD.log。
     *
     * 插件统一走这个方法，不要自己往 content/server 或别处写文件。
     * 插件名只保留字母、数字、下划线、短横线；非法字符会丢弃。
     *
     *   Logger::pluginLog('ycy_shared', '同步完成', 'info', ['count' => 3]);
     *
     * @param array<string, mixed> $context
     */
    public static function pluginLog(string $plugin, string $message, string $level = 'info', array $context = []): void
    {
        $plugin = (string) preg_replace('/[^A-Za-z0-9_\-]/', '', $plugin);
        if ($plugin === '') {
            return;
        }

        $level = strtolower($level);
        if (!isset(self::LEVELS[$level])) {
            $level = 'info';
        }
        if (self::LEVELS[$level] < self::LEVELS[self::minLevel()]) {
            return;
        }

        self::write($level, $message, $context, 'plugins/' . $plugin, 'plugin:' . $plugin);
    }

    /**
     * 清理 N 个月之前的日志目录。
     *
     * 只删日志根目录下名字形如 YYYY-MM 的目录，不碰其它文件。
     * 目前不自动触发，由调用方决定时机（例如后台「清理旧日志」）。
     *
     * @return int 删掉的月份目录数
     */
    public static function prune(int $months = 6): int
    {
        if ($months < 1) {
            $months = 1;
        }

        $root = self::logDir();
        if (!is_dir($root)) {
            return 0;
        }

        // 主日志目录 + plugins/<插件名>/ 都按月清理
        $roots = [$root];
        foreach ((array) @glob($root . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) as $pluginDir) {
            if (is_dir($pluginDir) && !is_link($pluginDir)) {
                $roots[] = $pluginDir;
            }
        }

        $cutoff = date('Y-m', strtotime('-' . $months . ' months'));
        $deleted = 0;

        foreach ($roots as $base) {
            foreach ((array) @scandir($base) as $name) {
                if (!is_string($name) || !preg_match('/^\d{4}-\d{2}$/', $name) || $name >= $cutoff) {
                    continue;
                }

                $dir = $base . DIRECTORY_SEPARATOR . $name;
                if (!is_dir($dir) || is_link($dir)) {
                    continue;
                }

                foreach ((array) @glob($dir . DIRECTORY_SEPARATOR . '*') as $file) {
                    // 日志文件 + 同步日志的 .log.gen 世代文件一起删，否则目录删不掉
                    if (is_file($file) && preg_match('/\.log(\.gen)?$/', basename($file))) {
                        @unlink($file);
                    }
                }
                if (@rmdir($dir)) {
                    $deleted++;
                }
            }
        }

        return $deleted;
    }

    /**
     * 实际落盘。
     *
     * @param array<string, mixed> $context
     * @param string $subdir 相对日志根目录的子目录（插件日志用，如 plugins/ycy_shared）
     * @param string $tag    额外标签（插件日志用，如 plugin:ycy_shared）
     */
    private static function write(string $level, string $message, array $context, string $subdir = '', string $tag = ''): void
    {
        try {
            $now = time();
            $file = self::fileFor($now, $subdir);
            $dir = dirname($file);

            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            if (!is_dir($dir)) {
                // 建不出目录：退回 PHP 错误日志，绝不抛异常
                error_log('[EMSHOP][log] ' . $message);
                return;
            }

            // 先清洗非法 UTF-8，再屏蔽消息里的 password=xxx / token: xxx 等敏感赋值
            $safeMessage = LogSanitizer::maskAssignments(self::scrubUtf8($message));

            $line = '[' . date('Y-m-d H:i:s', $now) . '] [' . strtoupper($level) . ']'
                . ($tag !== '' ? ' [' . $tag . ']' : '')
                . ' [req:' . self::requestId() . ']'
                . ' [' . self::clientIp() . '] '
                . $safeMessage;

            if ($context !== []) {
                // 非法 UTF-8 会让 json_encode 把整个值降级成 null，先洗一遍；
                // 再按字段名屏蔽密码/密钥/令牌等敏感上下文。
                $json = json_encode(
                    LogSanitizer::maskFields(self::scrubContext($context)),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR
                );
                if (is_string($json) && $json !== '') {
                    $line .= ' ' . $json;
                }
            }

            @file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
        } catch (\Throwable $ignore) {
            // 日志失败绝不影响业务
        }
    }

    private static function fileFor(int $timestamp, string $subdir = ''): string
    {
        $dir = self::logDir();
        if ($subdir !== '') {
            $dir .= DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, trim($subdir, '/\\'));
        }

        return $dir
            . DIRECTORY_SEPARATOR . date('Y-m', $timestamp)
            . DIRECTORY_SEPARATOR . date('Y-m-d', $timestamp) . '.log';
    }

    /**
     * 日志根目录。
     *
     * 优先级：EM_LOG_DIR 常量 → 环境变量（.env / 系统环境变量）→ <项目根>/logs。
     * 不依赖 config.php，避免为日志改动站点配置文件。
     */
    private static function logDir(): string
    {
        $root = defined('EM_ROOT') ? (string) EM_ROOT : dirname(__DIR__, 2);

        $configured = defined('EM_LOG_DIR') ? trim((string) constant('EM_LOG_DIR')) : self::envValue('EM_LOG_DIR');
        if ($configured !== '') {
            $isAbsolute = $configured[0] === '/'
                || $configured[0] === '\\'
                || preg_match('/^[A-Za-z]:[\\\\\/]/', $configured) === 1;

            return rtrim($isAbsolute ? $configured : $root . DIRECTORY_SEPARATOR . $configured, '/\\');
        }

        return rtrim($root, '/\\') . DIRECTORY_SEPARATOR . 'logs';
    }

    private static function minLevel(): string
    {
        $level = defined('EM_LOG_LEVEL') ? (string) constant('EM_LOG_LEVEL') : self::envValue('EM_LOG_LEVEL');
        $level = strtolower(trim($level));

        return isset(self::LEVELS[$level]) ? $level : 'info';
    }

    /**
     * 读环境变量（与 bootstrap/Env.php 同源：系统环境变量 / $_ENV / $_SERVER）。
     *
     * 这里不直接调用 Env::get —— Logger 要能在脚手架之外单独使用。
     */
    private static function envValue(string $key): string
    {
        if (function_exists('getenv')) {
            $value = getenv($key);
            if ($value !== false) {
                return trim((string) $value);
            }
        }

        foreach ([$_ENV, $_SERVER] as $bag) {
            if (isset($bag[$key]) && is_scalar($bag[$key])) {
                return trim((string) $bag[$key]);
            }
        }

        return '';
    }

    private static function requestId(): string
    {
        if (self::$requestId === '') {
            try {
                self::$requestId = bin2hex(random_bytes(4));
            } catch (\Throwable $e) {
                self::$requestId = substr(md5((string) mt_rand()), 0, 8);
            }
        }

        return self::$requestId;
    }

    private static function clientIp(): string
    {
        // 程序日志只认直连地址，不信任 X-Forwarded-For（那是审计字段才需要折中处理的地方）
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if ($ip === '') {
            return PHP_SAPI === 'cli' ? 'cli' : '-';
        }

        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '-';
    }

    private static function errorTypeName(int $errno): string
    {
        $map = [
            E_ERROR             => 'E_ERROR',
            E_WARNING           => 'E_WARNING',
            E_PARSE             => 'E_PARSE',
            E_NOTICE            => 'E_NOTICE',
            E_CORE_ERROR        => 'E_CORE_ERROR',
            E_CORE_WARNING      => 'E_CORE_WARNING',
            E_COMPILE_ERROR     => 'E_COMPILE_ERROR',
            E_COMPILE_WARNING   => 'E_COMPILE_WARNING',
            E_USER_ERROR        => 'E_USER_ERROR',
            E_USER_WARNING      => 'E_USER_WARNING',
            E_USER_NOTICE       => 'E_USER_NOTICE',
            E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
            E_DEPRECATED        => 'E_DEPRECATED',
            E_USER_DEPRECATED   => 'E_USER_DEPRECATED',
        ];

        if (defined('E_STRICT')) {
            $map[E_STRICT] = 'E_STRICT';
        }

        return $map[$errno] ?? ('E_UNKNOWN(' . $errno . ')');
    }
}
