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

<div class="popup-inner">
    <div class="form-tips form-tips--warn">
        <strong>请立即更换伪静态配置</strong>
        <p>日志目录可以被直接下载，里面有报错堆栈和请求参数。复制下面的内容，替换掉现在的伪静态配置。</p>
    </div>

    <div class="log-exposed__where">
        <i class="fa fa-server"></i>
        <?= htmlspecialchars($guide['name'], ENT_QUOTES, 'UTF-8') ?> —— <?= htmlspecialchars($guide['where'], ENT_QUOTES, 'UTF-8') ?>
    </div>

    <div class="rewrite-code">
        <button type="button" class="rewrite-code__copy" id="logExposedCopy">
            <i class="fa fa-copy"></i> 复制
        </button>
        <pre><code id="logExposedCode"><?= htmlspecialchars($guide['code'], ENT_QUOTES, 'UTF-8') ?></code></pre>
    </div>
</div>

<div class="popup-footer popup-footer--single">
    <button type="button" class="popup-btn popup-btn--primary" id="logExposedRecheck">
        <i class="fa fa-refresh mr-5"></i>我已完成更换，重新检测
    </button>
</div>

<style>
.form-tips--warn {
    background: #fff7ed;
    border-color: #fed7aa;
    color: #78350f;
}
.form-tips--warn strong {
    color: #9a3412;
    display: block;
    margin-bottom: 6px;
}
.form-tips--warn p {
    margin: 0;
    line-height: 1.6;
}
.log-exposed__where {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 14px 0 8px;
    font-size: 12px;
    color: #6b7280;
}
.log-exposed__where i { color: #6366f1; }
.rewrite-code {
    position: relative;
    background: #1e293b;
    border-radius: 8px;
    overflow: hidden;
}
.rewrite-code pre {
    margin: 0;
    padding: 16px;
    max-height: 320px;
    overflow: auto;
}
.rewrite-code code {
    font-family: Menlo, Consolas, Monaco, monospace;
    font-size: 12px;
    line-height: 1.7;
    color: #e2e8f0;
    white-space: pre;
}
.rewrite-code__copy {
    position: absolute;
    top: 8px;
    right: 8px;
    padding: 4px 10px;
    border: 1px solid rgba(255, 255, 255, .25);
    border-radius: 4px;
    background: rgba(255, 255, 255, .08);
    color: #e2e8f0;
    font-size: 12px;
    cursor: pointer;
}
.rewrite-code__copy:hover { background: rgba(255, 255, 255, .16); }
.rewrite-code__copy.is-done { color: #86efac; border-color: rgba(134, 239, 172, .5); }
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
