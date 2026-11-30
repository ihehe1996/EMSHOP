<?php

declare(strict_types=1);

/**
 * 插件状态全局函数（plugin_enabled / plugin_installed / plugin_loaded 等）。
 *
 * 与 addAction() / doAction() 同属插件侧的公开 API：插件 / 模板判断启停状态时
 * 调这些函数，不要自己 class_exists() 或直接拼 PluginModel / 作用域。
 *
 * scope 参数省略时取当前请求作用域：
 *   主站 = main，商户站 = merchant_{id}（$GLOBALS['__em_current_scope']）。
 */

if (!function_exists('plugin_enabled')) {
    /**
     * 插件在当前作用域下是否已启用（在显式启用名单里）。
     *
     * 注意：这只回答"商户自己有没有勾选启用"。商户站继承主站的系统插件
     * （支付插件 / 商品类型 / 共享店铺）不在商户名单里，判断"能不能用"
     * 请用 plugin_loaded()。
     *
     * @param string      $name  插件目录名（slug）
     * @param string|null $scope 作用域，省略取当前请求
     */
    function plugin_enabled(string $name, ?string $scope = null): bool
    {
        return app(\App\Model\PluginModel::class)->isEnabled($name, $scope);
    }
}

if (!function_exists('plugin_installed')) {
    /**
     * 插件在当前作用域下是否已安装。
     *
     * 主站 = 磁盘上有插件目录；商户 = 有购买记录。
     *
     * @param string      $name  插件目录名（slug）
     * @param string|null $scope 作用域，省略取当前请求
     */
    function plugin_installed(string $name, ?string $scope = null): bool
    {
        return app(\App\Model\PluginModel::class)->isInstalled($name, $scope);
    }
}

if (!function_exists('plugin_loaded')) {
    /**
     * 本次请求是否真的加载过该插件主文件。
     *
     * 与 plugin_enabled() 的区别：启用名单是"意图"，这里是"结果"。插件文件
     * 损坏、加载报错时会出现"已启用但没加载"。插件要判断自己的类 / 钩子
     * 在当前请求里可不可用时，用这个而不是 class_exists()。
     *
     * @param string $name 插件目录名（slug）
     */
    function plugin_loaded(string $name): bool
    {
        return \App\Support\PluginRuntime::isLoaded($name);
    }
}

if (!function_exists('get_installed_plugins')) {
    /**
     * 当前作用域下已安装的插件 slug 列表。
     *
     * @return array<int, string>
     */
    function get_installed_plugins(?string $scope = null): array
    {
        return app(\App\Model\PluginModel::class)->getInstalledNames($scope);
    }
}

if (!function_exists('get_enabled_plugins')) {
    /**
     * 当前作用域下已启用的插件 slug 列表（显式启用名单）。
     *
     * 需要"运行时实际加载名单"（含商户继承的系统插件）时用
     * app(\App\Model\PluginModel::class)->getRuntimeNames($scope)。
     *
     * @return array<int, string>
     */
    function get_enabled_plugins(?string $scope = null): array
    {
        return app(\App\Model\PluginModel::class)->getEnabledNames($scope);
    }
}
