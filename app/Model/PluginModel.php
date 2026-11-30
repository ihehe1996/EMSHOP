<?php

declare(strict_types=1);

namespace App\Model;





/**
 * 插件数据模型(字符串启用列表版)。
 *
 * 设计原则:磁盘是真理,启用列表是字符串。
 *   - 元数据(title/version/author/category/icon/setting_file/...)全部 parseHeader 实时读
 *   - 主站启用列表 → em_config.enabled_plugins(逗号分隔 slug)
 *   - 商户启用列表 → em_merchant.enabled_plugins(每商户独立的逗号分隔 slug)
 *   - 商户已购清单 → em_app_purchase(由 AppPurchaseModel 维护,与启用解耦)
 *   - "已装"判定:主站 = 磁盘有目录;商户 = AppPurchaseModel::isPurchased
 *
 * scope 约定:
 *   'main'          → 主站作用域(走 Config::get/set)
 *   'merchant_{id}' → 商户 id 对应的独立作用域(走 em_merchant.enabled_plugins)
 *
 * 物理插件文件(content/plugin/xxx)在全站共享一份。
 */
final class PluginModel extends Model
{
    /**
     * 主站后台应用商店的分类(id => 名称)。
     *
     * ⚠️ 这里的 id 是**服务端**分类表的 id：app/Admin/View/appstore.php 渲染成分类 tab，
     * 原样作为 category_id 传给 app-list 接口，所以必须与服务端的 categories 一致，
     * 本地不能自己编号（曾经本地 1 是"支付插件"、服务端 1 是"模板主题"，分类筛选全错）。
     *
     * 名称另有用途：本地插件归类是拿 parseHeader 的 Category 去比对 SYSTEM_PLUGINS 的
     * **名称**（见 getEnabled / isSystemPlugin），所以这些名称不要改，改了插件分类就失效。
     *
     * 「未归类」(id=0) 与「已购买」不在这里，它们是各视图里额外硬编码的 tab。
     */
    public const MAIN_PLUGIN_CATEGORIES = [
        1  => '模板主题',
        2  => '支付插件',
        10 => '商品类型',
        11 => '共享店铺',
        12 => '功能扩展',
        13 => '消息通知',
        14 => '系统美化',
        15 => '营销工具',
    ];

    /**
     * 分站(主站为分站采购)应用商店可见的分类(id => 名称)。
     *
     * 与主站同一套服务端 id，但排除分站用不上的四类：模板主题 / 支付插件 /
     * 商品类型 / 共享店铺 —— 这些属于商城底层能力，由主站统一管理，分站不能独立装启停。
     */
    public const MERCHANT_PLUGIN_CATEGORIES = [
        12 => '功能扩展',
        13 => '消息通知',
        14 => '系统美化',
        15 => '营销工具',
    ];

    /**
     * 系统级插件分类(id => 名称)。
     *
     * 这几个分类属于商城底层能力(支付通道/商品类型/共享店铺),由主站统一管理启停,
     * 商户站不能独立装/启停 —— init.php 加载商户 scope 时,会按主站启用名单中
     * category 命中本常量的部分自动注入,商户继承使用。
     *
     * id 与 MAIN_PLUGIN_CATEGORIES 的 category id 对齐（键本身不参与逻辑，
     * 比对一律用名称，见 getEnabled()；对齐只是为了让两处读起来一致）。
     */
    public const SYSTEM_PLUGINS = [
        2  => '支付插件',
        10 => '商品类型',
        11 => '共享店铺',
    ];

    /** 主站启用列表的 config key */
    private const MAIN_ENABLED_KEY = 'enabled_plugins';

    private string $pluginRoot;
    private string $merchantTable;

    public function __construct()
    {
        parent::__construct();
        $this->pluginRoot    = EM_ROOT . '/content/plugin';
        $this->merchantTable = $this->db->prefix() . 'merchant';
    }

    // -----------------------------------------------------------------
    // 磁盘:扫描 / 解析头部 / 路径辅助
    // -----------------------------------------------------------------

    /**
     * 扫描插件目录,返回磁盘上的所有插件 + parseHeader 元数据。
     *
     * 磁盘文件全站共享,不按 scope 隔离;由启用列表决定"在哪个 scope 下启用"。
     *
     * @return array<string, array<string, mixed>> 以 name 为 key
     */
    public function scanPlugins(): array
    {
        $plugins = [];
        if (!is_dir($this->pluginRoot)) return $plugins;

        $entries = scandir($this->pluginRoot) ?: [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $dir = $this->pluginRoot . '/' . $entry;
            if (!is_dir($dir)) continue;
            $mainFile = $dir . '/' . $entry . '.php';
            if (!is_file($mainFile)) continue;

            $header = $this->parseHeader($mainFile);
            if ($header === null) continue;

            $header['name']      = $entry;
            $header['main_file'] = $entry . '.php';
            // 顺手探测 setting/show/icon/preview(这些信息让调用方不必重复扫盘)
            if (is_file($dir . '/' . $entry . '_setting.php')) $header['setting_file'] = $entry . '_setting.php';
            if (is_file($dir . '/' . $entry . '_show.php'))    $header['show_file']    = $entry . '_show.php';
            if (is_file($dir . '/icon.png'))                   $header['icon']         = '/content/plugin/' . $entry . '/icon.png';
            elseif (is_file($dir . '/icon.gif'))               $header['icon']         = '/content/plugin/' . $entry . '/icon.gif';
            if (is_file($dir . '/preview.jpg'))                $header['preview']      = '/content/plugin/' . $entry . '/preview.jpg';

            $plugins[$entry] = $header;
        }
        return $plugins;
    }

    /**
     * 解析插件主文件头部注释。
     *
     * @return array<string, mixed>|null
     */
    public function parseHeader(string $pluginFile): ?array
    {
        if (!is_file($pluginFile) || !is_readable($pluginFile)) return null;
        $fp = fopen($pluginFile, 'r');
        if ($fp === false) return null;

        $header = [
            'name' => '', 'title' => '', 'version' => '1.0.0',
            'author' => '', 'author_url' => '',
            'description' => '', 'category' => '',
            'icon' => '', 'preview' => '',
            'setting_file' => '', 'show_file' => '',
        ];

        $inComment = false;
        $headerBeforeBlock = $header;

        while (($line = fgets($fp)) !== false) {
            $line = rtrim($line);
            if (preg_match('/^\s*\/\*\*\s*$/', $line)) {
                $inComment = true;
                $headerBeforeBlock = $header;   // 记录进入本块前的状态
                continue;
            }
            if ($inComment && preg_match('/^\s*\*\/\s*$/', $line)) {
                $inComment = false;
                // 头部元数据只认**文件开头那个真正提供了字段的 docblock**。
                //
                // 原先靠「遇到 <?php 才 break」来收尾，可插件文件往往只有开头一个
                // <?php，这个条件永不触发 —— 扫描一直走到文件末尾，于是正文里任何一个
                // /** ... Category: 支付插件 ... */ 的注释块都会覆盖头部声明，
                // 把普通插件冒名成 SYSTEM_PLUGIN（主站统一启停、强制继承到所有商户站）。
                if ($header !== $headerBeforeBlock) {
                    break;
                }
                continue;
            }

            if ($inComment) {
                $line = preg_replace('/^\s*\*\s*/', '', $line);
                $line = trim($line);

                if (preg_match('/^Plugin\s+Name:\s*(.+)$/i', $line, $m)) { $header['title'] = trim($m[1]); continue; }
                if (preg_match('/^Version:\s*(.+)$/i', $line, $m))      { $header['version'] = trim($m[1]); continue; }
                if (preg_match('/^Plugin\s+URL:\s*(.+)$/i', $line, $m)) { $header['author_url'] = trim($m[1]); continue; }
                if (preg_match('/^Description:\s*(.+)$/i', $line, $m))  { $header['description'] = trim($m[1]); continue; }
                if (preg_match('/^Author:\s*(.+)$/i', $line, $m))       { $header['author'] = trim($m[1]); continue; }
                if (preg_match('/^Author\s+URL:\s*(.+)$/i', $line, $m)) { $header['author_url'] = trim($m[1]); continue; }
                if (preg_match('/^Category:\s*(.+)$/i', $line, $m))     { $header['category'] = trim($m[1]); continue; }
                // @标签写法兼容
                if (preg_match('/^@(?:PluginName|Title)\s+(.+)$/i', $line, $m)) {
                    if ($header['title'] === '') $header['title'] = trim($m[1]); continue;
                }
                if (preg_match('/^@Version\s+(.+)$/i', $line, $m))     { $header['version'] = trim($m[1]); continue; }
                if (preg_match('/^@Author(?:URL)?\s+(.+)$/i', $line, $m)) {
                    if (stripos($line, '@AuthorURL') === 0) $header['author_url'] = trim($m[1]);
                    else                                    $header['author']     = trim($m[1]);
                    continue;
                }
                if (preg_match('/^@Description\s+(.+)$/i', $line, $m)) { $header['description'] = trim($m[1]); continue; }
                if (preg_match('/^@Category\s+(.+)$/i', $line, $m))    { $header['category'] = trim($m[1]); continue; }
            }

            if (!$inComment && preg_match('/^\s*<\?php\s/', $line)) break;
        }
        fclose($fp);

        if ($header['title'] === '' && $header['name'] === '') return null;
        return $header;
    }

    /**
     * 磁盘上是否存在该插件目录 + 主文件。
     */
    public function existsOnDisk(string $name): bool
    {
        if ($name === '' || !preg_match('/^[a-zA-Z0-9_\-]+$/', $name)) return false;
        $dir = $this->pluginRoot . '/' . $name;
        return is_dir($dir) && is_file($dir . '/' . $name . '.php');
    }

    // -----------------------------------------------------------------
    // 启用列表存取(scope 维度)
    // -----------------------------------------------------------------

    /**
     * 取指定 scope 下已启用的插件名列表。
     *
     * scope 省略时取当前请求作用域（见 currentScope()）。
     *
     * @return array<int, string>
     */
    public function getEnabledNames(?string $scope = null): array
    {
        $raw = $this->readEnabledRaw($this->resolveScope($scope));
        if ($raw === '') return [];
        $names = array_map('trim', explode(',', $raw));
        return array_values(array_filter($names, fn ($n) => $n !== ''));
    }

    /**
     * 读启用列表的原始字符串(给内部用)。
     */
    private function readEnabledRaw(string $scope): string
    {
        if ($scope === 'main') {
            return (string) $this->config->get(self::MAIN_ENABLED_KEY, '');
        }
        $merchantId = $this->parseMerchantScope($scope);
        if ($merchantId <= 0) return '';
        $row = $this->db->fetchOne(
            'SELECT `enabled_plugins` FROM `' . $this->merchantTable . '` WHERE `id` = ? LIMIT 1',
            [$merchantId]
        );
        return $row !== null ? (string) ($row['enabled_plugins'] ?? '') : '';
    }

    /**
     * 写启用列表。自动去重,保持插入顺序,排除空字符串。
     *
     * @param array<int, string> $names
     */
    private function writeEnabledNames(string $scope, array $names): void
    {
        // 去重并清白
        $clean = [];
        foreach ($names as $n) {
            $n = trim((string) $n);
            if ($n === '') continue;
            $clean[$n] = true;
        }
        $value = implode(',', array_keys($clean));

        if ($scope === 'main') {
            $this->config->set(self::MAIN_ENABLED_KEY, $value);
            return;
        }
        $merchantId = $this->parseMerchantScope($scope);
        if ($merchantId <= 0) {
            throw new \InvalidArgumentException('非法 scope: ' . $scope);
        }
        $this->db->execute(
            'UPDATE `' . $this->merchantTable . '` SET `enabled_plugins` = ? WHERE `id` = ? LIMIT 1',
            [$value, $merchantId]
        );
    }

    /**
     * 'merchant_42' → 42;非商户 scope 返回 0。
     */
    private function parseMerchantScope(string $scope): int
    {
        if (strncmp($scope, 'merchant_', 9) !== 0) return 0;
        $id = (int) substr($scope, 9);
        return $id > 0 ? $id : 0;
    }

    /**
     * 当前请求的作用域标识：主站 = 'main'，商户站 = 'merchant_{id}'。
     *
     * 作用域由请求入口写入 $GLOBALS['__em_current_scope']；CLI、安装向导等
     * 没有入口上下文的场景按主站处理。插件判断启停不用自己读这个全局，
     * 直接省略 isEnabled() / isInstalled() 的 scope 参数即可。
     */
    public function currentScope(): string
    {
        $scope = trim((string) ($GLOBALS['__em_current_scope'] ?? 'main'));
        if ($scope === 'main') return 'main';
        return $this->parseMerchantScope($scope) > 0 ? $scope : 'main';
    }

    /**
     * scope 参数缺省（null / 空串）时回落到 currentScope()。
     */
    private function resolveScope(?string $scope): string
    {
        $scope = $scope === null ? '' : trim($scope);
        return $scope === '' ? $this->currentScope() : $scope;
    }

    // -----------------------------------------------------------------
    // 启停 / 状态
    // -----------------------------------------------------------------

    /**
     * 启用插件:加入 scope 的 enabled 列表(已启用则 no-op)。
     *
     * 主站:磁盘有就能启用(lazy);
     * 商户:调用方要先确保商户已购(AppPurchaseModel::isPurchased),本方法不再校验,
     *       磁盘缺失才返回 false。
     */
    public function enable(string $name, string $scope): bool
    {
        if (!$this->existsOnDisk($name)) return false;

        $names = $this->getEnabledNames($scope);
        if (in_array($name, $names, true)) return true; // 已启用,no-op
        $names[] = $name;
        $this->writeEnabledNames($scope, $names);
        return true;
    }

    /**
     * 禁用插件:从 scope 的 enabled 列表剔除(本来就不在则 no-op)。
     */
    public function disable(string $name, string $scope): bool
    {
        $names = $this->getEnabledNames($scope);
        if (!in_array($name, $names, true)) return true; // 本来就不在
        $names = array_values(array_filter($names, fn ($n) => $n !== $name));
        $this->writeEnabledNames($scope, $names);
        return true;
    }

    /**
     * 卸载插件:语义上等同于 disable —— 把 slug 从 enabled 列表剔除。
     *
     * 与 disable 的区别在调用方上下文:
     *   - disable:暂停使用,callback_rm 不跑、Storage 不清,随时可再启用
     *   - uninstall:调用方在前后会调插件 callback_rm + 清 Storage,清理插件私有数据
     *
     * 本方法只负责修改启用列表;callback_rm / Storage 清理由后台插件页处理。
     */
    public function uninstall(string $name, string $scope): bool
    {
        return $this->disable($name, $scope);
    }

    /**
     * 该插件在指定 scope 下是否启用(在 enabled 列表里)。
     *
     * scope 省略时取当前请求作用域。这里只看**显式启用名单**：商户站继承
     * 主站的系统插件（支付 / 商品类型 / 共享店铺）不在商户自己的名单里，
     * 那种场景用 getRuntimeNames() 或 plugin_loaded() 判断。
     */
    public function isEnabled(string $name, ?string $scope = null): bool
    {
        return in_array($name, $this->getEnabledNames($scope), true);
    }

    /**
     * 该插件在指定 scope 下是否"已安装"。
     *
     * 主站:磁盘有目录视为已装;
     * 商户:em_app_purchase 有 (merchant_id, app_code, 'plugin') 记录视为已装。
     */
    public function isInstalled(string $name, ?string $scope = null): bool
    {
        $scope = $this->resolveScope($scope);
        if ($scope === 'main') {
            return $this->existsOnDisk($name);
        }
        $merchantId = $this->parseMerchantScope($scope);
        if ($merchantId <= 0) return false;
        return app(\App\Model\AppPurchaseModel::class)->isPurchased($merchantId, $name, 'plugin');
    }

    // -----------------------------------------------------------------
    // 列表 API
    // -----------------------------------------------------------------

    /**
     * 该 scope 下"已安装"的插件名列表（一次取全，等价于逐个调 isInstalled）。
     *
     * 主站：磁盘上有目录即已装（磁盘是真理）
     * 商户：em_app_purchase 有 (merchant_id, app_code, 'plugin') 记录即已装
     *
     * 这里只回答"装没装"；启用状态看 getEnabledNames() / scanWithStatus()。
     *
     * @return array<int, string>
     */
    public function getInstalledNames(?string $scope = null): array
    {
        $scope = $this->resolveScope($scope);
        if ($scope === 'main') {
            return array_keys($this->scanPlugins());
        }
        $merchantId = $this->parseMerchantScope($scope);
        if ($merchantId <= 0) return [];
        return app(\App\Model\AppPurchaseModel::class)->purchasedCodes($merchantId, 'plugin');
    }

    /**
     * 列表 API:扫磁盘 + 标注启用状态(给后台插件页用)。
     *
     * 返回每条 = 磁盘 header + is_enabled。
     *
     * @return array<string, array<string, mixed>>
     */
    public function scanWithStatus(string $scope): array
    {
        $disk = $this->scanPlugins();
        if ($disk === []) return [];

        $enabledSet = array_flip($this->getEnabledNames($scope));
        foreach ($disk as $name => &$info) {
            $info['is_enabled'] = isset($enabledSet[$name]);
        }
        unset($info);
        return $disk;
    }

    // -----------------------------------------------------------------
    // 启用名单 / runtime / 按分类筛(走 parseHeader)
    // -----------------------------------------------------------------

    /**
     * init.php 用的运行时加载名单。
     *
     * 主站:返回 scope='main' 启用的所有插件
     * 商户:返回 scope='merchant_X' 启用的 + 主站启用且 header.category 命中 SYSTEM_PLUGINS 的
     *
     * SYSTEM_PLUGINS 过滤靠 parseHeader(磁盘元数据);
     * SYSTEM_PLUGINS 插件通常仅 3-5 个,parseHeader 开销可忽略。
     *
     * @return array<int, string>
     */
    public function getRuntimeNames(string $scope): array
    {
        if ($scope === 'main') {
            return $this->getEnabledNames('main');
        }

        $merchantEnabled = $this->getEnabledNames($scope);
        $mainEnabled     = $this->getEnabledNames('main');
        $systemInherited = [];
        foreach ($mainEnabled as $n) {
            $header = $this->parseHeader($this->pluginRoot . '/' . $n . '/' . $n . '.php');
            // 主站启用的插件中,category 命中 SYSTEM_PLUGINS 的部分由商户继承使用
            if ($header && in_array((string) ($header['category'] ?? ''), self::SYSTEM_PLUGINS, true)) {
                $systemInherited[] = $n;
            }
        }
        return array_values(array_unique(array_merge($merchantEnabled, $systemInherited)));
    }

    /**
     * 取指定 scope + 指定分类下的启用插件(给 PaymentService 等用)。
     *
     * 不依赖 DB.category(已删),改为 PHP 侧过滤 parseHeader 的 category 字段。
     *
     * @return array<int, array{name:string, main_file:string}>
     */
    public function getEnabledByCategory(string $category, string $scope): array
    {
        $enabled = $this->getEnabledNames($scope);
        $result = [];
        foreach ($enabled as $n) {
            $header = $this->parseHeader($this->pluginRoot . '/' . $n . '/' . $n . '.php');
            if ($header && (string) ($header['category'] ?? '') === $category) {
                $result[] = ['name' => $n, 'main_file' => $n . '.php'];
            }
        }
        return $result;
    }

}
