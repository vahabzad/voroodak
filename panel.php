<?php
namespace Voroodak;
defined('ABSPATH') || exit;
$tabs=['gateway'=>['اتصال پیامک','email-alt'],'access'=>['ورود و عضویت','admin-users'],'look'=>['ظاهر و متن','art'],'limits'=>['امنیت','shield'],'import'=>['انتقال کاربران','database-import']];
$tab=isset($tabs[field('tab')])?field('tab'):'gateway';
$count=(int)$wpdb->get_var("SELECT COUNT(DISTINCT user_id) FROM $wpdb->usermeta WHERE meta_key='_bbl_mobile'");
?>
<div class="wrap" id="vdk" dir="rtl" data-tab="<?= esc_attr($tab) ?>">
<header class="vd-header"><div><h1><span class="dashicons dashicons-smartphone"></span> ورودک</h1><p>ورود و عضویت با شماره موبایل</p></div>
<strong class="<?= ready()?'on':'' ?>"><?= ready()?'● فرم فعال است':'○ فرم غیرفعال است' ?></strong></header>
<div class="vd-notices">
<hr class="wp-header-end">
<?php settings_errors('bbl'); ?>
</div>
<?php if (!ready()): ?>
<div class="notice notice-warning inline"><p>فرم ورود خاموش است. پس از آزمایش سرویس، در بخش «ورود و عضویت» گزینه «فعال‌سازی ورود پیامکی» را روشن و ذخیره کنید.</p></div>
<?php elseif ($s['page'] && get_post_status($s['page'])==='publish'): ?>
<p>فرم فقط به مهمانان نمایش داده می‌شود. <a href="<?= esc_url(get_permalink($s['page'])) ?>" target="_blank" rel="noopener">برگه ورود</a> را در پنجره خصوصی مرورگر باز کنید.</p>
<?php endif; ?>
<nav aria-label="تنظیمات ورودک">
<?php foreach($tabs as $id=>[$label,$icon]): ?>
<button type="button" data-open="<?= $id ?>"><span class="dashicons dashicons-<?= $icon ?>"></span><?= esc_html($label) ?></button>
<?php endforeach; ?>
</nav>
<div class="vd-layout"><div>
<form method="post" id="vd-options" autocomplete="off">
<?php wp_nonce_field('bbl_config'); ?>
<input type="hidden" name="tab" value="<?= esc_attr($tab) ?>">
<section data-view="gateway">
<h2>اتصال به کاوه‌نگار</h2>
<fieldset class="vd-methods"><legend>روش ارسال</legend>
<?php foreach ([
    'default'=>['خط پیش‌فرض کاوه‌نگار','متن را در ورودک بنویسید. خط ارسال در حساب کاوه‌نگار تعیین می‌شود.'],
    'custom'=>['خط اختصاصی','متن و شماره خط فرستنده را در ورودک تعیین کنید.'],
    'lookup'=>['الگوی اعتبارسنجی','کاوه‌نگار متن الگوی تأییدشده را ارسال و خط را انتخاب می‌کند.'],
] as $mode=>[$title,$hint]): ?>
<label><input type="radio" name="method" value="<?= esc_attr($mode) ?>" <?php checked($s['method'],$mode); ?>>
<span><?= esc_html($title) ?><small><?= esc_html($hint) ?></small></span></label>
<?php endforeach; ?>
</fieldset>
<?php if (defined('VOROODAK_KAVENEGAR_KEY')): ?>
<p>کلید از wp-config.php خوانده می‌شود.</p>
<?php else: ?>
<label>کلید API<input name="key" dir="ltr" type="password" autocomplete="new-password" placeholder="<?= $s['key']?'کلید ذخیره شده است':'API Key' ?>"></label>
<?php if($s['key']): ?><label><input type="checkbox" name="clear"> حذف کلید ذخیره‌شده</label><?php endif; ?>
<p>برای نگهداری کلید خارج از پایگاه داده از ثابت <code>VOROODAK_KAVENEGAR_KEY</code> استفاده کنید.</p>
<?php endif; ?>
<div data-method="lookup">
<p>در کاوه‌نگار یک الگوی اعتبارسنجی با متغیر <code>%token</code> بسازید.</p>
<label>نام الگوی تأییدشده<input name="template" dir="ltr" value="<?= esc_attr($s['template']) ?>" placeholder="verify"></label>
</div>
<div data-method="custom">
<label>شماره خط اختصاصی<input name="sender" dir="ltr" type="tel" value="<?= esc_attr($s['sender']) ?>" placeholder="1000…"></label>
</div>
<div data-method="default custom">
<label>متن پیامک<textarea name="sms_text" rows="4" dir="auto"><?= esc_textarea($s['sms_text']) ?></textarea></label>
<div class="vd-tokens">
<?php foreach(['{code}'=>'کد ورود (ضروری)','{site}'=>'نام سایت','{seconds}'=>'اعتبار به ثانیه'] as $tag=>$label): ?>
<button type="button" class="button" data-token="<?= esc_attr($tag) ?>"><?= esc_html($label) ?></button>
<?php endforeach; ?>
</div>
<p>برای درج متغیر در متن، روی دکمهٔ آن بزنید.</p>
<div class="vd-sms"><strong>نمونه پیامک</strong><output dir="auto" data-site="<?= esc_attr(wp_specialchars_decode(get_bloginfo('name'),ENT_QUOTES)) ?>"></output></div>
</div>
<a href="https://kavenegar.com/rest.html" target="_blank" rel="noopener">راهنمای سرویس ↗</a>
<?php if($last=get_option('bbl_error')): ?><p>آخرین خطای ارسال عمومی در <?= esc_html(wp_date('Y/m/d H:i',$last[1])) ?><br><?= esc_html(gateway_error($last[0],$last[2] ?? '')) ?></p><?php endif; ?>
</section>
<section data-view="access">
<h2>ورود و عضویت</h2>
<?php foreach (['enabled'=>'فعال‌سازی ورود پیامکی','signup'=>'ساخت حساب مشترک پس از تأیید شماره جدید','remember'=>'حفظ ورود پس از بستن مرورگر'] as $k=>$label): ?>
<label class="vd-switch"><input type="checkbox" name="<?= $k ?>" <?php checked($s[$k]); ?>><?= esc_html($label) ?></label>
<?php endforeach; ?>
<p>تنها حساب‌های با نقش مشترک می‌توانند با پیامک وارد شوند. برای مدیران، ورود اصلی وردپرس در دسترس می‌ماند.</p>
<label>برگه ورود <?php wp_dropdown_pages(['name'=>'page','selected'=>$s['page'],'show_option_none'=>'فقط کد کوتاه','option_none_value'=>0,'echo'=>1]); ?></label>
<p>فرم به انتهای محتوای برگه اضافه می‌شود. در صفحه‌سازها از کد کوتاه استفاده کنید. این برگه را از کش مستثنا کنید.</p>
<label class="vd-switch"><input type="checkbox" name="redirect_login" <?php checked($s['redirect_login']); ?>>هدایت لینک‌های ورود وردپرس به برگه انتخابی</label>
<label>مسیر پیش‌فرض پس از ورود<input dir="ltr" name="destination" value="<?= esc_attr($s['destination']) ?>" placeholder="/account/"></label>
</section>
<section data-view="look">
<h2>هویت بصری</h2>
<input type="hidden" name="logo" value="<?= esc_attr($s['logo']) ?>">
<button class="button" type="button" data-logo>انتخاب نشان از رسانه</button> <button class="button-link" type="button" data-clear>حذف نشان</button>
<div class="vd-grid"><label>حالت نمایش<select name="theme"><option value="dark">تیره</option><option value="light" <?php selected($s['theme'],'light'); ?>>روشن</option></select></label>
<label>رنگ دکمه<input type="color" name="color" value="<?= esc_attr($s['color']) ?>"></label></div>
<?php foreach(['title'=>'عنوان فرم','description'=>'راهنمای شماره موبایل','button'=>'متن دکمه ارسال','terms'=>'مسیر قوانین (اختیاری)'] as $k=>$label): ?>
<label><?= esc_html($label) ?><input dir="auto" name="<?= $k ?>" value="<?= esc_attr($s[$k]) ?>"></label>
<?php endforeach; ?>
<p>مسیرهای سایت را با / شروع کنید. برای پنهان کردن قوانین، مسیر آن را خالی بگذارید.</p>
</section>
<section data-view="limits">
<h2>محدودیت‌ها و هزینه پیامک</h2>
<p>کدهای ۶ رقمی یک‌بارمصرف هستند. فاصله ارسال دوباره را حداکثر برابر با زمان اعتبار کد تنظیم کنید.</p>
<div class="vd-grid">
<?php foreach(LIMITS as $k=>[$label,$min,$max]): ?>
<label><?= esc_html($label) ?><input type="number" dir="ltr" min="<?= $min ?>" max="<?= $max ?>" name="<?= $k ?>" value="<?= (int)$s[$k] ?>"></label>
<?php endforeach; ?>
</div>
<p>درخواست‌های ناموفق نیز در سقف درخواست‌ها محاسبه می‌شوند. در سایت‌های پشت پراکسی، IP واقعی را روی وب‌سرور تنظیم کنید.</p>
</section>
<div class="vd-save"><button class="button button-primary">ذخیره تنظیمات</button><span aria-live="polite"></span></div>
</form>
<section data-view="gateway">
<h2>آزمایش سرویس</h2>
<?php if ($report=get_option('voroodak_test_result')): ?>
<div class="notice inline <?= $report['error']?'notice-error':'notice-success' ?>" role="status">
<p><strong>آخرین بررسی · <?= esc_html(wp_date('Y/m/d H:i',$report['time'])) ?></strong><br><?= esc_html($report['text']) ?></p>
</div>
<?php endif; ?>
<p data-unsaved hidden>قبل از آزمایش، تغییرات بالا را ذخیره کنید.</p>
<p>آزمایش با اطلاعات ذخیره‌شده انجام می‌شود. بررسی اتصال هزینه ندارد.</p>
<form method="post"><?php wp_nonce_field('bbl_config'); ?>
<button class="button" name="check" formnovalidate>بررسی اتصال بدون ارسال پیامک</button>
<label>شماره گیرنده<input dir="ltr" type="tel" name="receptor" placeholder="09xxxxxxxxx" required></label>
<button class="button" name="test">ارسال پیامک آزمایشی</button>
<p>ارسال آزمایشی هزینه دارد. متن طولانی ممکن است چند پیامک حساب شود. کد آزمایشی برای ورود معتبر نیست.</p></form>
</section>
<section data-view="import">
<h2>انتقال از DIGITS</h2>
<p>ورودک تاکنون برای <b><?= esc_html(number_format_i18n($count)) ?></b> حساب شماره ذخیره کرده است.</p>
<p>پیش از حذف دیجیتس، از پایگاه داده پشتیبان بگیرید. این ابزار شماره‌های ایرانی یکتا را که کد کشور و شماره کاملشان تطابق دارد کپی می‌کند. نقش‌ها، رمزها و داده‌های قبلی تغییر نمی‌کنند.</p>
<form method="post"><?php wp_nonce_field('bbl_config'); ?><input type="hidden" name="tab" value="import">
<button class="button button-primary" name="migrate">انتقال شماره‌های سازگار</button></form>
<p>شماره‌هایی که فقط در فیلدهای قابل ویرایش پروفایل ثبت شده‌اند، برای شناسایی حساب استفاده نمی‌شوند.</p>
</section>
</div>
<aside>
<div class="vd-preview"><div class="vd-caption">پیش‌نمایش زنده <button type="button" class="button-link" data-stage>نمایش مرحله دوم</button></div>
<?= render_form($s) ?>
</div>
<section><h2>کد کوتاه فرم</h2><p>این کد را در برگه دلخواه قرار دهید.</p>
<div class="vd-caption"><code dir="ltr">[voroodak]</code><button type="button" class="button" data-copy>کپی کد</button></div></section>
</aside>
</div></div>
