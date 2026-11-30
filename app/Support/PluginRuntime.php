<?php

declare(strict_types=1);

namespace App\Support;

/**
 * 插件运行时加载登记 —— 本次请求实际 include 过哪些插件主文件。
 *
 * 与 PluginModel 的分工：
 *   - PluginModel 读的是「启用名单」（配置 / 数据库），表示"打算启用谁"
 *   - 本类记的是「这次请求真的加载了谁」，表示"实际生效了谁"
 *
 * 两者通常一致。出现偏差的场景：
 *   - 插件在启用名单里，但主文件损坏 / 缺文件 / 加载时抛错 → 名单有、没加载
 *   - 商户后台：入口按主站加载插件，随后才把作用域切成 merchant_X
 *
 * 写入点：init.php 加载插件主文件后、PaymentService 按需 include 支付插件后。
 * 读取点：plugin_loaded()（app/helpers/plugin.php）。
 */
final class PluginRuntime
{
    /**
     * 已成功 include 主文件的插件 slug。
     *
     * @var array<string, true>
     */
    private static array $loaded = [];

    /**
     * 记录某插件主文件已被 include。
     */
    public static function markLoaded(string $name): void
    {
        $name = trim($name);
        if ($name !== '') {
            self::$loaded[$name] = true;
        }
    }

    /**
     * 本次请求是否加载过该插件主文件。
     */
    public static function isLoaded(string $name): bool
    {
        return $name !== '' && isset(self::$loaded[$name]);
    }

    /**
     * 本次请求已加载的插件 slug 列表。
     *
     * @return array<int, string>
     */
    public static function loadedNames(): array
    {
        return array_keys(self::$loaded);
    }
}
