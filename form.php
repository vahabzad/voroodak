<?php
namespace Voroodak;
defined('ABSPATH') || exit;
add_shortcode('voroodak',function(){
    if (is_user_logged_in()) return '<p>وارد حساب خود شده‌اید.</p>';
    if (!ready()) return '<p>ورود پیامکی هنوز فعال نشده است.</p>';
    wp_enqueue_script('bbl',plugins_url('login.js',__FILE__),[],'1.0.0',true);
    return render_form(settings());
});
function render_form($s) {
    ob_start();
    ?>
    <link rel="stylesheet" href="<?= esc_url(plugins_url('login.css',__FILE__)) ?>?v=1">
    <form class="bbl bbl-<?= esc_attr($s['theme']) ?>" dir="rtl" style="--accent:<?= esc_attr($s['color']) ?>"
          method="post" data-endpoint="<?= esc_url(admin_url('admin-ajax.php')) ?>" data-nonce="<?= esc_attr(wp_create_nonce('bbl_auth')) ?>">
        <div class="bbl-head">
            <img alt="" <?= $s['logo']?'src="'.esc_url($s['logo']).'"':'hidden' ?> style="max-width:128px;max-height:48px">
            <svg <?= $s['logo']?'hidden':'' ?> width="32" height="32" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M16 3 28 8v7c0 7-6 12-12 14C10 27 4 22 4 15V8Z"/><path d="m10 16 4 4 8-9"/></svg>
            <span>مرحله <b>۱</b> از ۲</span>
        </div>
        <h2><?= esc_html($s['title']) ?></h2>
        <div data-phone>
            <p><?= esc_html($s['description']) ?></p>
            <label>شماره موبایل
                <input type="tel" autocomplete="tel" inputmode="tel" dir="ltr" maxlength="24" placeholder="0912 345 6789" required>
            </label>
        </div>
        <div data-pin hidden>
            <p>کد ۶ رقمی به <bdi dir="ltr"></bdi> ارسال شد. <button type="button" data-edit>ویرایش شماره</button></p>
            <label>کد تأیید
                <input type="text" inputmode="numeric" autocomplete="one-time-code" dir="ltr" maxlength="6" placeholder="------" disabled required>
            </label>
            <div class="bbl-line"><span data-time></span><button type="button" data-resend>ارسال دوباره</button></div>
        </div>
        <div role="alert"></div>
        <button type="submit"><?= esc_html($s['button']) ?></button>
        <small <?= $s['terms']?'':'hidden' ?>>با ادامه، <a href="<?= esc_url(home_url($s['terms'])) ?>" target="_blank" rel="noopener">شرایط و قوانین</a> را می‌پذیرید.</small>
        <noscript>برای ورود، جاوااسکریپت مرورگر را فعال کنید.</noscript>
    </form>
    <?php
    return ob_get_clean();
}

