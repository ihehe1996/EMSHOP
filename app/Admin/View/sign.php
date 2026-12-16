<?php

/**
 * 后台登录页（{入口}/sign，入口默认 /admin，可由 EM_APP_ADMIN_ENTRY 配置）。
 *
 * 表单由 content/static/admin/js/sign.js 以 AJAX 提交，成功跳后台首页；
 * 控制器对非 AJAX 的 POST 仍按普通表单处理（失败回显错误、成功 302）。
 *
 * @var string $siteName
 * @var string $siteLogo
 * @var string $csrfToken
 * @var string $error
 * @var string $account
 * @var bool   $remember
 */

if (!defined('EM_ROOT')) {
    exit('Access Denied');
}

$siteTitle = $siteName !== '' ? $siteName : 'EMSHOP';
$siteTitleHtml = htmlspecialchars($siteTitle, ENT_QUOTES, 'UTF-8');
$siteLogo = trim((string) ($siteLogo ?? ''));
if ($siteLogo === '') {
    $siteLogo = '/content/static/img/logo.png';
}
$siteLogoHtml = htmlspecialchars($siteLogo, ENT_QUOTES, 'UTF-8');
?><!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>后台登录 - <?= $siteTitleHtml ?></title>
    <link rel="icon" href="<?php echo htmlspecialchars(site_favicon_href(), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="/content/static/lib/layui-v2.13.5/layui/css/layui.css">
    <!-- 全站统一提示（EmToast）样式：必须排在 layui.css 之后才能盖掉它的默认白底 -->
    <link rel="stylesheet" href="/content/static/css/em-toast.css?v=<?= EM_VERSION ?>">
    <link rel="stylesheet" href="/content/static/admin/css/sign.css?v=<?= EM_VERSION ?>">
    <?php doAction('admin_sign_head'); ?>
</head>
<body class="sign-body">
<div class="sign-page">
    <main class="sign-shell">

        <!-- 左：品牌介绍 -->
        <section class="sign-hero">
            <svg class="sign-hero__art" viewBox="0 0 300 250" fill="none" aria-hidden="true">
                <g stroke="rgba(255,255,255,.09)">
                    <rect x="82" y="34" width="190" height="170" rx="5" />
                    <path d="M82 62h190" />
                    <rect x="96" y="79" width="34" height="110" rx="3" />
                    <path d="M104 92h18M104 102h18M104 112h12M104 122h16" />
                    <rect x="142" y="79" width="56" height="46" rx="3" />
                    <rect x="206" y="79" width="52" height="46" rx="3" />
                    <rect x="142" y="136" width="116" height="53" rx="3" />
                </g>
                <rect x="204" y="44" width="10" height="10" rx="2" fill="rgba(129,140,248,.5)" />
                <rect x="220" y="47" width="26" height="4" rx="1" fill="rgba(255,255,255,.12)" />
                <path d="M152 178 L172 162 L190 170 L210 148 L228 156 L246 140"
                      stroke="rgba(129,140,248,.42)" stroke-width="2" />
                <g fill="rgba(255,255,255,.12)">
                    <rect x="152" y="118" width="24" height="4" rx="1" />
                    <rect x="152" y="128" width="14" height="4" rx="1" />
                    <rect x="216" y="118" width="20" height="4" rx="1" />
                    <rect x="104" y="140" width="18" height="4" rx="1" />
                    <rect x="104" y="150" width="14" height="4" rx="1" />
                </g>
            </svg>

            <div class="sign-hero__top">

            <div class="sign-hero__top">
                <div class="sign-brand">
                    <span class="sign-brand__logo"><img src="<?= $siteLogoHtml ?>" alt="<?= $siteTitleHtml ?>"></span>
                    <span class="sign-brand__text">
                        <strong><?= $siteTitleHtml ?></strong>
                        <small>管理后台</small>
                    </span>
                </div>
            </div>

            <div class="sign-hero__main">
                <span class="sign-hero__badge"><i></i> ADMIN CONSOLE</span>
                <h1>高效管理<br>从登录开始</h1>
                <p class="sign-hero__lead">统一管理商品、订单、商户与站点内容，随时掌握经营动态。</p>

                <ul class="sign-hero__features">
                    <li>
                        <span class="sign-hero__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                        </span>
                        <span class="sign-hero__feature-text">
                            <strong>订单与商品</strong>
                            <small>实时处理订单、库存与发货</small>
                        </span>
                    </li>
                    <li>
                        <span class="sign-hero__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18"/><path d="M5 21V7l8-4v18"/><path d="M19 21V11l-6-4"/><path d="M9 9h.01M9 13h.01M9 17h.01"/></svg>
                        </span>
                        <span class="sign-hero__feature-text">
                            <strong>商户与财务</strong>
                            <small>结算、提现与返佣一目了然</small>
                        </span>
                    </li>
                    <li>
                        <span class="sign-hero__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                        </span>
                        <span class="sign-hero__feature-text">
                            <strong>系统与安全</strong>
                            <small>日志审计、权限与站点配置</small>
                        </span>
                    </li>
                </ul>
            </div>

            <div class="sign-hero__bottom">
                <span>&copy; <?= date('Y') ?> <?= $siteTitleHtml ?></span>
                <span class="sign-hero__secure">
                    <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                    安全登录
                </span>
            </div>
        </section>

        <!-- 右：登录表单 -->
        <section class="sign-panel">
            <div class="sign-mobile-brand">
                <img class="sign-mobile-brand__logo" src="<?= $siteLogoHtml ?>" alt="<?= $siteTitleHtml ?>">
                <strong><?= $siteTitleHtml ?></strong>
            </div>

            <div class="sign-card">
                <div class="sign-card__head">
                    <span class="sign-card__eyebrow">管理员入口</span>
                    <h2>欢迎回来</h2>
                    <p>请使用管理员账号登录控制台</p>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="sign-error" role="alert">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v5"/><path d="M12 16h.01"/></svg>
                        <span><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                <?php endif; ?>

                <form id="loginForm" method="post" action="<?= EM_ADMIN_PATH ?>/sign" novalidate>
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

                    <div class="sign-field">
                        <label class="sign-label" for="account">账号</label>
                        <div class="sign-input-wrap">
                            <svg class="sign-input-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            <input type="text" name="account" id="account" class="sign-input"
                                   autocomplete="username" placeholder="账号 / 邮箱 / 手机号"
                                   value="<?= htmlspecialchars($account, ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                    </div>

                    <div class="sign-field">
                        <div class="sign-label-row">
                            <label class="sign-label" for="password">密码</label>
                            <span class="sign-caps" id="capsHint" aria-live="polite" hidden>大写锁定已开启</span>
                        </div>
                        <div class="sign-input-wrap sign-input-wrap--action">
                            <svg class="sign-input-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                            <input type="password" name="password" id="password" class="sign-input"
                                   autocomplete="current-password" placeholder="请输入登录密码" required>
                            <button type="button" class="sign-eye" tabindex="-1" aria-label="显示密码">
                                <svg class="sign-eye__off" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><path d="m1 1 22 22"/></svg>
                                <svg class="sign-eye__on" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                    </div>

                    <div class="sign-options">
                        <label class="sign-check">
                            <input type="checkbox" name="remember" value="1"<?= $remember ? ' checked' : '' ?>>
                            <span class="sign-check__box">
                                <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4 10-10"/></svg>
                            </span>
                            <span>记住登录状态</span>
                        </label>
                    </div>

                    <button type="submit" class="sign-submit" id="signSubmit">
                        <span class="sign-submit__label">登 录</span>
                        <svg class="sign-submit__spinner" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9"/></svg>
                    </button>
                </form>

                <div class="sign-card__hint">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                    仅限授权管理员访问，请勿在公共设备上保存登录状态
                </div>
            </div>

            <a class="sign-home" href="<?= htmlspecialchars(url_home(), ENT_QUOTES, 'UTF-8') ?>">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                返回站点首页
            </a>
        </section>

    </main>
</div>
<script>window.EM_ADMIN_PATH = <?= json_encode(EM_ADMIN_PATH, JSON_UNESCAPED_SLASHES) ?>;</script>
<script src="/content/static/lib/jquery.min.3.5.1.js"></script>
<script>
if (typeof jQuery !== 'undefined' && typeof jQuery.trim !== 'function') {
    jQuery.trim = function (value) {
        return value == null ? '' : String(value).trim();
    };
}
</script>
<script src="/content/static/lib/layui-v2.13.5/layui/layui.js"></script>
<!-- 全站统一提示（EmToast）：登录结果提示走它，和后台其它页面保持一致 -->
<script src="/content/static/js/em-toast.js?v=<?= EM_VERSION ?>"></script>
<script src="/content/static/admin/js/sign.js?v=<?= EM_VERSION ?>"></script>
<?php doAction('admin_sign_footer'); ?>
</body>
</html>
