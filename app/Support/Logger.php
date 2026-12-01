<?php

declare(strict_types=1);

namespace App\Support;

/**
 * 程序日志（文件）。
 *
 * 落盘规则：
 *   <日志根目录>/YYYY-MM/YYYY-MM-DD.log   —— 按天切文件、按月建目录
 *   默认根目录 <项目根>/content/logs；
 *   可用环境变量 EM_LOG_DIR（.env 或系统环境变量）或同名常量覆盖，
 *   相对路径按项目根解析。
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
 *   - 写入前统一过 LogSanitizer（日志目录在 web 根内，订单号/邮箱/令牌不能落明文）；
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

    /** 单行上限（字节）。堆栈可能很长，截断避免单行失控。 */
    private const MAX_LINE_BYTES = 8192;

    /** 堆栈最多保留的行数 */
    private const MAX_TRACE_LINES = 30;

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
        if (count($trace) > self::MAX_TRACE_LINES) {
            $trace = array_slice($trace, 0, self::MAX_TRACE_LINES);
            $trace[] = '...(truncated)';
        }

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
     * 记录内容：方法 + 主机 + URI -> 状态码、耗时、操作者、是否 Ajax。
     * 不记请求体；URI 会截断并过 LogSanitizer（订单号、邮箱、令牌不落明文）。
     *
     * 用环境变量 EM_LOG_REQUEST=0 / off / false 可整体关闭。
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

        $flag = defined('EM_LOG_REQUEST') ? trim((string) EM_LOG_REQUEST) : self::envValue('EM_LOG_REQUEST');
        if ($flag !== '' && in_array(strtolower($flag), ['0', 'false', 'off', 'no'], true)) {
            return;
        }

        $start = microtime(true);

        register_shutdown_function(static function () use ($start): void {
            try {
                $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
                $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
                $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');

                // 查询串可能很长（回调、筛选参数），截断避免单行失控
                if (strlen($uri) > 300) {
                    $uri = substr($uri, 0, 300) . '...';
                }

                $status = function_exists('http_response_code') ? (int) http_response_code() : 0;

                $context = [
                    'ms'  => round((microtime(true) - $start) * 1000, 1),
                    'uid' => self::requestUser(),
                ];
                if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                    $context['ajax'] = 1;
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
        $adminKey = defined('EM_AUTH_SESSION_KEY') ? (string) EM_AUTH_SESSION_KEY : 'em_admin_auth';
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
     * 今天的日志文件绝对路径（后台查看日志、测试用）。
     */
    public static function currentFile(): string
    {
        return self::fileFor(time());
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

        $cutoff = date('Y-m', strtotime('-' . $months . ' months'));
        $deleted = 0;

        foreach ((array) @scandir($root) as $name) {
            if (!is_string($name) || !preg_match('/^\d{4}-\d{2}$/', $name) || $name >= $cutoff) {
                continue;
            }

            $dir = $root . DIRECTORY_SEPARATOR . $name;
            if (!is_dir($dir) || is_link($dir)) {
                continue;
            }

            foreach ((array) @glob($dir . DIRECTORY_SEPARATOR . '*.log') as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
            if (@rmdir($dir)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * 实际落盘。
     *
     * @param array<string, mixed> $context
     */
    private static function write(string $level, string $message, array $context): void
    {
        try {
            $now = time();
            $file = self::fileFor($now);
            $dir = dirname($file);

            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            if (!is_dir($dir)) {
                // 建不出目录：退回 PHP 错误日志，绝不抛异常
                error_log('[EMSHOP][log] ' . $message);
                return;
            }

            $line = '[' . date('Y-m-d H:i:s', $now) . '] [' . strtoupper($level) . ']'
                . ' [req:' . self::requestId() . ']'
                . ' [' . self::clientIp() . '] '
                . $message;

            if ($context !== []) {
                $json = json_encode(
                    $context,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR
                );
                if (is_string($json) && $json !== '') {
                    $line .= ' ' . $json;
                }
            }

            // 日志目录在 web 根内，访问控制之外还有这道脱敏兜底：
            // 订单号、邮箱、手机号、哈希/令牌都不落明文
            $line = (new LogSanitizer())->sanitize($line);

            if (strlen($line) > self::MAX_LINE_BYTES) {
                $line = mb_strcut($line, 0, self::MAX_LINE_BYTES) . ' ...[truncated]';
            }

            @file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
        } catch (\Throwable $ignore) {
            // 日志失败绝不影响业务
        }
    }

    private static function fileFor(int $timestamp): string
    {
        return self::logDir()
            . DIRECTORY_SEPARATOR . date('Y-m', $timestamp)
            . DIRECTORY_SEPARATOR . date('Y-m-d', $timestamp) . '.log';
    }

    /**
     * 日志根目录。
     *
     * 优先级：EM_LOG_DIR 常量 → 环境变量（.env / 系统环境变量）→ <项目根>/content/logs。
     * 不依赖 config.php，避免为日志改动站点配置文件。
     */
    private static function logDir(): string
    {
        $root = defined('EM_ROOT') ? (string) EM_ROOT : dirname(__DIR__, 2);

        $configured = defined('EM_LOG_DIR') ? trim((string) EM_LOG_DIR) : self::envValue('EM_LOG_DIR');
        if ($configured !== '') {
            $isAbsolute = $configured[0] === '/'
                || $configured[0] === '\\'
                || preg_match('/^[A-Za-z]:[\\\\\/]/', $configured) === 1;

            return rtrim($isAbsolute ? $configured : $root . DIRECTORY_SEPARATOR . $configured, '/\\');
        }

        return rtrim($root, '/\\') . DIRECTORY_SEPARATOR . 'content' . DIRECTORY_SEPARATOR . 'logs';
    }

    private static function minLevel(): string
    {
        $level = defined('EM_LOG_LEVEL') ? (string) EM_LOG_LEVEL : self::envValue('EM_LOG_LEVEL');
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
