<?php

declare(strict_types=1);

namespace App\Support;

/**
 * 日志脱敏服务（实例实现）。
 *
 * 无状态。兼容门面见 app/Facade/LogSanitizer.php。
 *
 * 背景：日志文件（content/server/server.log、worker.*.log）落在 web 根内，任何
 * 能访问站点的人都能直接下载。因此日志里不能出现「拿到就能冒充或接管」的东西 ——
 * 尤其是**订单号**：它是游客查单的凭据之一，配合联系方式即可读到订单详情与卡密。
 *
 * 设计原则：只脱敏真正敏感的字段，不把整个日志糊掉 ——
 * 订单 ID、任务 ID 这类内部主键保留（排障要靠它们定位订单），
 * 订单号、联系方式、哈希、令牌、签名、密钥则一律打码。
 *
 * 用法：CliServer::log() 会统一过一遍，调用方不需要各自处理。
 */
final class LogSanitizer
{
    /**
     * 对一条日志消息做脱敏。
     */
    public function sanitize(string $message): string
    {
        if ($message === '') {
            return '';
        }

        // ① 先处理 key=value / key: value 形式的敏感赋值，
        //    否则密码、令牌会原样留下（后续规则认不出它们）
        $message = self::maskAssignments($message);

        // ② 订单号：20 位纯数字（YmdHis + 6 位随机），充值单是 R + 数字
        //    保留前 4 位与后 2 位，中间打码 —— 既不泄露凭据，又能肉眼对上是哪一单
        $message = preg_replace_callback(
            '/\b(R?)(\d{20})\b/',
            static function (array $m): string {
                $digits = $m[2];
                return $m[1] . substr($digits, 0, 4) . str_repeat('*', 14) . substr($digits, -2);
            },
            $message
        ) ?? $message;

        // ③ 邮箱：保留首字符与域名
        $message = preg_replace_callback(
            '/([A-Za-z0-9._%+\-])([A-Za-z0-9._%+\-]*)@([A-Za-z0-9.\-]+\.[A-Za-z]{2,})/',
            static fn(array $m): string => $m[1] . '***@' . $m[3],
            $message
        ) ?? $message;

        // ④ 中国大陆手机号
        $message = preg_replace('/(?<!\d)(1[3-9]\d)\d{4}(\d{4})(?!\d)/', '$1****$2', $message) ?? $message;

        // ⑤ 身份证号（18 位，末位可为 X）
        $message = preg_replace('/(?<!\d)(\d{6})\d{8}(\d{3}[\dXx])(?!\d)/', '$1********$2', $message) ?? $message;

        // ⑥ 长 hex / base64 串：md5/sha 哈希、JWT、各类令牌与签名
        //    阈值取 32，避免误伤正常的短标识
        $message = preg_replace_callback(
            '/\b[A-Fa-f0-9]{32,}\b/',
            static fn(array $m): string => '***(' . strlen($m[0]) . '位哈希)',
            $message
        ) ?? $message;

        return $message;
    }

    /**
     * 把 `password=xxx` / `token: xxx` / `api_key=xxx` 这类赋值里的值打码。
     *
     * 值的匹配要么是带引号的串，要么是不含空白的连续串。
     * 键名允许被引号包住（JSON：`"token":"xxx"`、`'password': 'xxx'`），
     * 否则 Logger 结构化写入的 context 里的密钥会漏网。
     */
    public static function maskAssignments(string $message): string
    {
        $keywords = 'password|passwd|pwd|secret|token|api_key|apikey|private_key|app_secret|sign|signature|card_pwd|key';

        return preg_replace(
            '/("?\b(?:' . $keywords . ')\b"?)(\s*[=:]\s*)(\'[^\']*\'|"[^"]*"|[^\s,;&}]+)/i',
            '$1$2***',
            $message
        ) ?? $message;
    }

    /**
     * 字段名是否属于敏感字段（密码/密钥/令牌/签名/会话/Cookie 等）。
     *
     * 用于日志里的结构化数据：请求头、GET/POST/JSON 参数、Logger 的 context、
     * 系统日志的 detail 等。字段名归一化（小写、- 和空格转 _）后按词边界匹配，
     * 避免把 author / design 这类普通字段误判。
     */
    public static function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower(str_replace(['-', ' ', '.'], '_', $key));
        if ($normalized === '') {
            return false;
        }
        // 公开标识例外：插件 slug 可以出现在日志里用来定位问题
        if ($normalized === 'plugin_key') {
            return false;
        }

        return preg_match(
            '/(?:^|_)(?:pass|passwd|pwd|password|secret|token|cookie|authorization|auth|salt|session|csrf|sign|signature|key|remember|credential)(?:$|_)/i',
            $normalized
        ) === 1;
    }

    /**
     * 递归屏蔽数组里的敏感字段值（替换成 ***，保持数组结构不变）。
     *
     * 敏感字段名命中的整个值（包括数组）都会被替换；空值保持原样，
     * 方便排障时区分「没传」和「传了但被脱敏」。
     *
     * @param mixed $data
     * @return mixed
     */
    public static function maskFields(mixed $data, int $depth = 0): mixed
    {
        if (!is_array($data)) {
            return $data;
        }
        if ($depth > 6) {
            return '***';
        }

        $masked = [];
        foreach ($data as $k => $v) {
            if (is_string($k) && self::isSensitiveKey($k)) {
                $masked[$k] = ($v === null || $v === '' || $v === []) ? $v : '***';
                continue;
            }
            $masked[$k] = is_array($v) ? self::maskFields($v, $depth + 1) : $v;
        }

        return $masked;
    }
}
