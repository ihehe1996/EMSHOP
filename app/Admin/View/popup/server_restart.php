<?php

if (!defined('EM_ROOT')) {
    exit('Access Denied');
}

$pageTitle = '需要重启任务服务';

include __DIR__ . '/header.php';
?>

<div class="popup-inner server-restart">
    <div class="server-restart__hero">
        <span class="server-restart__hero-icon"><i class="fa fa-refresh"></i></span>
        <div class="server-restart__hero-text">
            <strong>升级已完成，需重启后台任务服务</strong>
            <span>重启后新代码才会生效，前台访问不受影响。</span>
        </div>
    </div>

    <div class="server-restart__panel">
        <div class="server-restart__label">在宝塔面板重启</div>
        <div class="server-restart__path">
            <span>宝塔面板</span>
            <i class="fa fa-angle-right"></i>
            <span>软件商店</span>
            <i class="fa fa-angle-right"></i>
            <span>已安装</span>
            <i class="fa fa-angle-right"></i>
            <span>进程守护管理器</span>
            <i class="fa fa-angle-right"></i>
            <span class="is-current">设置</span>
        </div>
        <p class="server-restart__desc">找到 EMSHOP 进程（启动命令为 <code>php server</code>），点击「重启」，等待状态变回「运行中」后刷新后台页面。</p>

        <div class="server-restart__divider"></div>

        <div class="server-restart__label">启动命令</div>
        <div class="server-restart__cmd">
            <span class="server-restart__cmd-scene">项目根目录</span>
            <code>php server</code>
        </div>
        <p class="server-restart__desc">PHP 8.2 请使用 <code>php82 server</code>；可用 <code>php -v</code> 查看默认 CLI 版本。</p>
    </div>

    <div class="server-restart__warn">
        <i class="fa fa-info-circle"></i>
        <span>如超过 3 分钟无法启动，请重启服务器解决。</span>
    </div>
</div>

<div class="popup-footer server-restart__footer">
    <a href="https://blog.isspass.com/post/emshop-%E6%8F%90%E7%A4%BA%E9%9C%80%E8%A6%81%E9%87%8D%E5%90%AF%E4%BB%BB%E5%8A%A1%E6%9C%8D%E5%8A%A1%E6%80%8E%E4%B9%88%E5%8A%9E"
       target="_blank" rel="noopener noreferrer" class="server-restart__tutorial">
        <i class="fa fa-book"></i>不会重启？点击查看详细教程！
    </a>
    <button type="button" class="popup-btn popup-btn--primary" id="serverRestartCloseBtn"><i class="fa fa-check mr-5"></i>我知道了</button>
</div>

<style>
.server-restart {
    padding: 16px 16px 0;
    color: #1f2937;
    font-size: 13px;
    line-height: 1.7;
}

.server-restart__hero {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px;
    background: #fff;
    border: 1px solid #e8e8e8;
    border-radius: 4px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
    margin-bottom: 10px;
}
.server-restart__hero-icon {
    width: 36px;
    height: 36px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #4f46e5;
    color: #fff;
    border-radius: 4px;
    font-size: 16px;
}
.server-restart__hero-text strong {
    display: block;
    font-size: 14px;
    font-weight: 600;
    color: #111827;
    line-height: 1.5;
}
.server-restart__hero-text span {
    display: block;
    margin-top: 2px;
    font-size: 13px;
    color: #374151;
}

.server-restart__panel {
    padding: 14px 16px;
    background: #fff;
    border: 1px solid #e8e8e8;
    border-radius: 4px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
    margin-bottom: 10px;
}
.server-restart__label {
    font-size: 12px;
    font-weight: 600;
    color: #374151;
    letter-spacing: 0.5px;
    margin-bottom: 8px;
}
.server-restart__path {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
    font-size: 13px;
    color: #111827;
}
.server-restart__path .fa {
    font-size: 12px;
    color: #94a3b8;
}
.server-restart__path .is-current {
    color: #4338ca;
    font-weight: 600;
}
.server-restart__desc {
    margin: 8px 0 0;
    font-size: 13px;
    color: #374151;
    line-height: 1.7;
}
.server-restart__desc code,
.server-restart__panel code {
    font-family: Menlo, Consolas, Monaco, monospace;
    font-size: 12px;
    color: #111827;
    background: #f3f4f6;
    border-radius: 3px;
    padding: 1px 4px;
}
.server-restart__divider {
    height: 1px;
    background: #f0f2f5;
    margin: 14px 0;
}
.server-restart__cmd {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 12px;
    background: #f9fafb;
    border: 1px solid #e5e7eb;
    border-radius: 4px;
}
.server-restart__cmd-scene {
    flex-shrink: 0;
    font-size: 12px;
    color: #4b5563;
}
.server-restart__cmd code {
    font-size: 13px;
    color: #111827;
    background: transparent;
    padding: 0;
}

.server-restart__warn {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 14px;
    background: #fff7ed;
    border: 1px solid #fed7aa;
    border-radius: 4px;
    font-size: 13px;
    color: #78350f;
    margin-bottom: 10px;
}
.server-restart__warn .fa {
    color: #b45309;
    font-size: 14px;
}

.server-restart__footer {
    justify-content: space-between;
}
.server-restart__tutorial {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    color: #3730a3;
    text-decoration: none;
}
.server-restart__tutorial:hover {
    color: #312e81;
    text-decoration: underline;
}
</style>

<script>
$(function () {
    $('#serverRestartCloseBtn').on('click', function () {
        var idx = parent.layer.getFrameIndex(window.name);
        parent.layer.close(idx);
    });
});
</script>

<?php include __DIR__ . '/footer.php'; ?>
