$(function () {
    const $form = $('#loginForm');
    const $button = $form.find('.sign-submit');
    const $label = $button.find('.sign-submit__label');
    let submitting = false;

    // 桌面端自动聚焦：账号为空聚焦账号，否则聚焦密码；移动端不主动弹键盘
    if (window.matchMedia && window.matchMedia('(min-width: 901px)').matches) {
        const $target = $.trim($('#account').val()) === '' ? $('#account') : $('#password');
        $target.trigger('focus');
    }

    // 密码显示/隐藏
    $('.sign-eye').on('click', function () {
        const $btn = $(this);
        const $input = $btn.siblings('input');
        const visible = $input.attr('type') === 'password';
        $input.attr('type', visible ? 'text' : 'password');
        $btn.toggleClass('is-visible', visible).attr('aria-label', visible ? '隐藏密码' : '显示密码');
        $input.trigger('focus');
    });

    // 大写锁定提示
    const $capsHint = $('#capsHint');
    $('#password').on('keydown keyup', function (e) {
        const ev = e.originalEvent;
        if (!ev || typeof ev.getModifierState !== 'function') return;
        $capsHint.prop('hidden', !ev.getModifierState('CapsLock'));
    }).on('blur', function () {
        $capsHint.prop('hidden', true);
    });

    $form.on('submit', function (event) {
        event.preventDefault();
        if (submitting) return;

        const $account = $('#account');
        const $password = $('#password');
        if ($.trim($account.val()) === '') {
            EmToast.err('请输入管理员账号');
            $account.trigger('focus');
            return;
        }
        if ($password.val() === '') {
            EmToast.err('请输入登录密码');
            $password.trigger('focus');
            return;
        }

        const formData = $form.serializeArray();
        const hasRemember = $form.find('input[name="remember"]').is(':checked');
        if (!hasRemember) {
            formData.push({ name: 'remember', value: '0' });
        }

        submitting = true;
        $button.prop('disabled', true).addClass('is-loading').attr('aria-busy', 'true');
        $label.text('登录中...');

        // 保留当前 URL 的查询串，避免登录后的跳转参数丢失
        $.ajax({
            url: (window.EM_ADMIN_PATH || '/admin') + '/sign' + window.location.search,
            type: 'POST',
            dataType: 'json',
            data: $.param(formData),
        }).done(function (res) {
            if (res.code === 200) {
                EmToast.ok(res.msg || '登录成功');
                window.location.href = res.data.redirect || ((window.EM_ADMIN_PATH || '/admin') + '/home');
                return;
            }

            EmToast.err(res.msg || '登录失败');
        }).fail(function () {
            EmToast.err('请求失败，请稍后重试');
        }).always(function () {
            submitting = false;
            $button.prop('disabled', false).removeClass('is-loading').removeAttr('aria-busy');
            $label.text('登 录');
        });
    });
});
