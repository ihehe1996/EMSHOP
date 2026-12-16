<?php
if (!defined('EM_ROOT')) {
    exit('Access Denied');
}
$pageTitle = '修改密码';
$csrfToken = Csrf::token();

include __DIR__ . '/header.php';
?>

<div class="pwd-page">
    <div class="pwd-scroll">
        <form id="pwdForm" class="pwd-form" autocomplete="off" novalidate>
            <input type="hidden" name="action" value="password">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

            <div class="pwd-section">
                <div class="pwd-section__title"><i class="fa fa-lock"></i> 身份验证</div>
                <div class="pwd-field">
                    <label class="pwd-field__label" for="oldPwd">当前密码<span class="pwd-field__req">*</span></label>
                    <div class="pwd-input-wrap">
                        <i class="fa fa-lock"></i>
                        <input type="password" class="pwd-input" id="oldPwd" name="old_password" autocomplete="current-password" placeholder="请输入当前登录密码">
                        <button type="button" class="pwd-toggle" data-target="oldPwd" aria-label="显示密码"><i class="fa fa-eye"></i></button>
                    </div>
                </div>
            </div>

            <div class="pwd-section">
                <div class="pwd-section__title"><i class="fa fa-key"></i> 设置新密码</div>
                <div class="pwd-field">
                    <label class="pwd-field__label" for="newPwd">新密码<span class="pwd-field__req">*</span></label>
                    <div class="pwd-input-wrap">
                        <i class="fa fa-key"></i>
                        <input type="password" class="pwd-input" id="newPwd" name="new_password" autocomplete="new-password" placeholder="至少 6 位，建议字母与数字组合">
                        <button type="button" class="pwd-toggle" data-target="newPwd" aria-label="显示密码"><i class="fa fa-eye"></i></button>
                    </div>
                </div>

                <div class="pwd-field">
                    <label class="pwd-field__label" for="confirmPwd">确认新密码<span class="pwd-field__req">*</span></label>
                    <div class="pwd-input-wrap">
                        <i class="fa fa-check-circle-o"></i>
                        <input type="password" class="pwd-input" id="confirmPwd" name="confirm_password" autocomplete="new-password" placeholder="请再次输入新密码">
                        <button type="button" class="pwd-toggle" data-target="confirmPwd" aria-label="显示密码"><i class="fa fa-eye"></i></button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <div class="pwd-footer">
        <button type="button" class="pwd-btn pwd-btn--plain" id="cancelBtn">取消</button>
        <button type="button" class="pwd-btn pwd-btn--primary" id="submitBtn"><i class="fa fa-check"></i> 确认修改</button>
    </div>
</div>

<script>
$(function () {
    layui.use(["layer"], function () {
        var layer = layui.layer;

        function showError(inputSel, msg) {
            EmToast.err(msg);
            $(inputSel).focus();
        }

        // 显示 / 隐藏密码
        $(document).on('click.pwd', '.pwd-toggle', function () {
            var $btn = $(this);
            var $input = $('#' + $btn.data('target'));
            var show = $input.attr('type') === 'password';
            $input.attr('type', show ? 'text' : 'password');
            $btn.find('i').toggleClass('fa-eye', !show).toggleClass('fa-eye-slash', show);
            $btn.attr('aria-label', show ? '隐藏密码' : '显示密码');
        });

        // 回车提交
        $('#pwdForm').on('submit', function (e) {
            e.preventDefault();
            $('#submitBtn').trigger('click');
        });

        function doSubmit() {
            var oldPwd = $('#oldPwd').val();
            var newPwd = $('#newPwd').val();
            var confirmPwd = $('#confirmPwd').val();

            if (!oldPwd) { showError('#oldPwd', '请输入当前登录密码'); return; }
            if (!newPwd) { showError('#newPwd', '请输入新密码'); return; }
            if (newPwd.length < 6) { showError('#newPwd', '新密码长度不能少于6位'); return; }
            if (!confirmPwd) { showError('#confirmPwd', '请再次输入新密码'); return; }
            if (newPwd !== confirmPwd) { showError('#confirmPwd', '两次输入的新密码不一致'); return; }

            var $btn = $('#submitBtn');
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> 修改中...');

            $.ajax({
                url: location.pathname,
                type: 'POST',
                data: $('#pwdForm').serialize(),
                dataType: 'json',
                success: function (res) {
                    if (res.code === 200) {
                        var msg = res.msg || '密码修改成功';
                        if (res.data && res.data.csrf_token) {
                            try { parent.updateCsrf(res.data.csrf_token); } catch (e) {}
                        }
                        var index = parent.layer.getFrameIndex(window.name);
                        (window.parent.EmToast || window.EmToast).ok(msg);
                        parent.layer.close(index);
                    } else {
                        EmToast.err(res.msg);
                    }
                },
                error: function () {
                    EmToast.err('网络错误，请重试');
                },
                complete: function () {
                    $btn.prop('disabled', false).html('<i class="fa fa-check"></i> 确认修改');
                }
            });
        }

        $('#submitBtn').on('click', doSubmit);

        $('#cancelBtn').on('click', function () {
            var index = parent.layer.getFrameIndex(window.name);
            parent.layer.close(index);
        });
    });
});
</script>
<?php
include __DIR__ . '/footer.php';
