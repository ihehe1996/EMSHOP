<?php

declare(strict_types=1);

if (!defined('EM_ROOT')) {
    exit('Access Denied');
}

$pageTitle = '请立即更换伪静态配置';

/*
 * 按当前 Web 服务器给出要替换的伪静态内容，与站点根目录实际发布的那份保持一致。
 * 站长复制粘贴就能用，不给解释性文字 —— 这个弹窗是拦下来的，不是给人研究用的。
 */
$serverSoftware = strtolower((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''));
if (strpos($serverSoftware, 'iis') !== false) {
    $server = 'iis';
} elseif (strpos($serverSoftware, 'apache') !== false || strpos($serverSoftware, 'litespeed') !== false) {
    $server = 'apache';
} else {
    $server = 'nginx';
}

$guides = [
    'nginx' => [
        'name'  => 'Nginx',
        'file'  => '伪静态规则',
        'where' => '宝塔 → 网站 → 设置 → 伪静态，整段替换后保存',
        'code'  => <<<'CODE'
# 禁止直接访问 .env（开发配置，含数据库密码）
location = /.env {
    return 404;
}

# 程序日志目录禁止直接下载（content/logs/YYYY-MM/YYYY-MM-DD.log）
location ^~ /content/logs/ {
    return 404;
}

location ~* ^/(content|logs|uploads|uploadfile|cache|tmp)/.*\.php(/|$) {
    return 404;
}
location / {
    try_files $uri $uri/ /index.php$is_args$args;
}
CODE,
    ],
    'apache' => [
        'name'  => 'Apache / LiteSpeed',
        'file'  => '.htaccess',
        'where' => '站点根目录的 .htaccess，整份替换',
        'code'  => <<<'CODE'
<IfModule mod_rewrite.c>
    RewriteEngine On

    # 站点装在子目录（如 /shop/）时取消注释并改成实际目录
    # RewriteBase /shop/

    # 禁止直接访问 .env（含数据库密码）
    RewriteRule (^|/)\.env$ - [F,L]

    # 程序日志目录禁止直接下载
    RewriteRule ^content/logs/ - [F,L]

    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule ^ index.php [L]
</IfModule>
CODE,
    ],
    'iis' => [
        'name'  => 'IIS',
        'file'  => 'web.config',
        'where' => '站点根目录的 web.config，整份替换',
        'code'  => <<<'CODE'
<?xml version="1.0" encoding="UTF-8"?>
<configuration>
  <system.webServer>
    <staticContent>
      <remove fileExtension=".webp" />
      <mimeMap fileExtension=".webp" mimeType="image/webp" />
      <remove fileExtension=".log" />
      <mimeMap fileExtension=".log" mimeType="text/plain; charset=utf-8" />
    </staticContent>
    <rewrite>
      <rules>
        <rule name="EMSHOP Deny Logs" stopProcessing="true">
          <match url="^content/logs/" />
          <action type="CustomResponse" statusCode="404" statusReason="Not Found" statusDescription="Not Found" />
        </rule>
        <rule name="EMSHOP Rewrite" stopProcessing="true">
          <match url="^(.*)$" />
          <conditions logicalGrouping="MatchAll">
            <add input="{REQUEST_FILENAME}" matchType="IsFile" negate="true" />
            <add input="{REQUEST_FILENAME}" matchType="IsDirectory" negate="true" />
          </conditions>
          <action type="Rewrite" url="index.php" appendQueryString="true" />
        </rule>
      </rules>
    </rewrite>
  </system.webServer>
</configuration>
CODE,
    ],
];

$guide = $guides[$server];

include __DIR__ . '/header.php';
?>

<div class="popup-inner log-exposed">
    <div class="log-exposed__alert">
        <i class="fa fa-exclamation-triangle log-exposed__alert-icon"></i>
        <div class="log-exposed__alert-body">
            <strong>请立即更换伪静态配置</strong>
            <p>日志目录可以被直接下载，里面有报错堆栈和请求参数。复制下面的内容，替换掉现在的伪静态配置。</p>
        </div>
    </div>

    <div class="log-exposed__where">
        <span class="log-exposed__server">
            <i class="fa fa-server"></i>
            <?= htmlspecialchars($guide['name'], ENT_QUOTES, 'UTF-8') ?>
        </span>
        <span class="log-exposed__path"><?= htmlspecialchars($guide['where'], ENT_QUOTES, 'UTF-8') ?></span>
    </div>

    <div class="log-exposed__code">
        <div class="log-exposed__code-bar">
            <span class="log-exposed__file">
                <i class="fa fa-file-code-o"></i>
                <?= htmlspecialchars($guide['file'], ENT_QUOTES, 'UTF-8') ?>
            </span>
            <button type="button" class="rewrite-code__copy" id="logExposedCopy">
                <i class="fa fa-copy"></i> 复制
            </button>
        </div>
        <pre><code id="logExposedCode"><?= htmlspecialchars($guide['code'], ENT_QUOTES, 'UTF-8') ?></code></pre>
    </div>
</div>

<div class="popup-footer popup-footer--single">
    <button type="button" class="popup-btn popup-btn--primary" id="logExposedRecheck">
        <i class="fa fa-refresh mr-5"></i>我已完成更换，重新检测
    </button>
</div>

<style>
/* 整页固定高度：只有代码区内部滚动，不再出现内外双滚动条 */
.popup-inner.log-exposed {
    display: flex;
    flex-direction: column;
    overflow: hidden;
    padding: 16px 18px 12px;
}

.log-exposed__alert {
    flex-shrink: 0;
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px 14px;
    background: #fff7ed;
    border: 1px solid #fed7aa;
    border-radius: 8px;
    color: #78350f;
}
.log-exposed__alert-icon {
    flex-shrink: 0;
    margin-top: 2px;
    font-size: 16px;
    color: #ea580c;
}
.log-exposed__alert-body {
    min-width: 0;
}
.log-exposed__alert-body strong {
    display: block;
    margin-bottom: 2px;
    font-size: 14px;
    color: #9a3412;
}
.log-exposed__alert-body p {
    margin: 0;
    font-size: 13px;
    line-height: 1.6;
}

.log-exposed__where {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px 8px;
    margin: 12px 2px 8px;
    font-size: 12px;
    color: #6b7280;
}
.log-exposed__server {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 2px 8px;
    background: #eef2ff;
    border-radius: 999px;
    color: #4f46e5;
    font-weight: 500;
}
.log-exposed__path {
    min-width: 0;
    line-height: 1.5;
}

.log-exposed__code {
    flex: 1;
    min-height: 0;
    display: flex;
    flex-direction: column;
    background: #0f172a;
    border: 1px solid #1e293b;
    border-radius: 8px;
    overflow: hidden;
}
.log-exposed__code-bar {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 7px 10px 7px 14px;
    background: #1e293b;
    border-bottom: 1px solid #334155;
}
.log-exposed__file {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 12px;
    color: #94a3b8;
}
.log-exposed__code pre {
    flex: 1;
    min-height: 0;
    margin: 0;
    padding: 12px 14px;
    overflow: auto;
    scrollbar-width: thin;
    scrollbar-color: #475569 transparent;
}
.log-exposed__code pre::-webkit-scrollbar {
    width: 8px;
    height: 8px;
}
.log-exposed__code pre::-webkit-scrollbar-thumb {
    background: #475569;
    border-radius: 4px;
}
.log-exposed__code pre::-webkit-scrollbar-track {
    background: transparent;
}
.log-exposed__code code {
    font-family: Menlo, Consolas, Monaco, monospace;
    font-size: 12px;
    line-height: 1.7;
    color: #e2e8f0;
    white-space: pre;
}

.rewrite-code__copy {
    flex-shrink: 0;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    border: 1px solid rgba(148, 163, 184, .35);
    border-radius: 4px;
    background: rgba(255, 255, 255, .06);
    color: #e2e8f0;
    font-size: 12px;
    line-height: 1.4;
    cursor: pointer;
    transition: background .15s, border-color .15s, color .15s;
}
.rewrite-code__copy:hover {
    background: rgba(255, 255, 255, .14);
    border-color: rgba(148, 163, 184, .6);
}
.rewrite-code__copy.is-done {
    color: #86efac;
    border-color: rgba(134, 239, 172, .5);
}

@media (max-width: 520px) {
    .popup-inner.log-exposed { padding: 12px 12px 10px; }
    .log-exposed__alert { padding: 10px 12px; }
    .log-exposed__code pre { padding: 10px 12px; }
    .log-exposed__code code { font-size: 11.5px; }
}
</style>

<script>
$(function () {
    // 复制：用隐藏 textarea + execCommand，不依赖 navigator.clipboard
    // （没配伪静态的站常常是 http 直连 IP，navigator.clipboard 在非安全上下文不可用）
    $('#logExposedCopy').on('click', function () {
        var $btn = $(this);
        var code = $('#logExposedCode').text();
        var $tmp = $('<textarea>').val(code).css({ position: 'fixed', top: '-1000px' }).appendTo('body');
        $tmp[0].select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (e) {}
        $tmp.remove();
        if (ok) {
            $btn.addClass('is-done').html('<i class="fa fa-check"></i> 已复制');
            setTimeout(function () {
                $btn.removeClass('is-done').html('<i class="fa fa-copy"></i> 复制');
            }, 1600);
        } else {
            (parent.EmToast || window.EmToast).err('复制失败，请手动选中代码复制');
        }
    });

    // 重新检测：交给父页面跑探针，配置生效才会关掉这个窗口
    $('#logExposedRecheck').on('click', function () {
        var $btn = $(this).prop('disabled', true);
        if (typeof parent.emLogProbeRecheck !== 'function') {
            $btn.prop('disabled', false);
            return;
        }
        parent.emLogProbeRecheck(function (ok) {
            $btn.prop('disabled', false);
            if (!ok) {
                (parent.EmToast || window.EmToast).err('日志目录仍可被访问，请确认配置已保存并生效');
            }
        });
    });
});
</script>

<?php include __DIR__ . '/footer.php'; ?>
