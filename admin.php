<?php
namespace Voroodak;
defined('ABSPATH') || exit;
add_action('admin_menu',function(){
    $hook=add_menu_page('ورودک','ورودک','manage_options','voroodak',__NAMESPACE__.'\panel','dashicons-smartphone',81);
    add_action('load-'.$hook,function(){
        wp_enqueue_media();
        wp_enqueue_style('voroodak-admin',plugins_url('admin.css',__FILE__),[],'1.1.0');
        wp_enqueue_script('voroodak-admin',plugins_url('admin.js',__FILE__),[],'1.1.0',true);
    });
});
const LIMITS = [
    'ttl'=>['اعتبار کد (ثانیه)',60,300],
    'delay'=>['فاصله ارسال (ثانیه)',30,300],
    'tries'=>['فرصت ورود هر کد',1,8],
    'phone_limit'=>['سقف ساعتی هر شماره',1,15],
    'ip_limit'=>['سقف ساعتی هر IP',1,500],
    'daily'=>['سقف درخواست در ۲۴ ساعت',1,20000],
];
function save_settings() {
    $s=settings();
    foreach (['enabled','signup','remember','redirect_login'] as $name) $s[$name]=(int)isset($_POST[$name]);
    foreach (LIMITS as $name=>[$label,$min,$max]) {
        $s[$name]=max($min,min($max,(int)digits(field($name))));
    }
    if ($s['delay']>$s['ttl']) return 'فاصله ارسال نباید بیشتر از اعتبار کد باشد.';
    if (!defined('VOROODAK_KAVENEGAR_KEY')) {
        if (field('key')) $s['key']=sanitize_text_field(field('key'));
        if (isset($_POST['clear'])) $s['key']='';
    }
    foreach (['template','title','description','button'] as $name) $s[$name]=sanitize_text_field(field($name));
    foreach (['terms','destination'] as $name) {
        $path = field($name);
        if ($path && (!preg_match('~^/(?!/)~',$path) || strpos($path,'\\')!==false)) return 'مسیر داخلی را با یک / شروع کنید.';
        $s[$name]=sanitize_text_field($path);
    }
    $s['theme']=field('theme')==='light'?'light':'dark';
    $s['page']=absint(field('page'));
    $s['logo']=esc_url_raw(field('logo'),['https','http']);
    if (!$s['button']) $s['button']=DEFAULTS['button'];
    if ($s['redirect_login'] && (!$s['page'] || get_post_status($s['page'])!=='publish')) return 'برای تغییر لینک ورود، یک برگه منتشرشده انتخاب کنید.';
    $s['color']=sanitize_hex_color(field('color')) ?: DEFAULTS['color'];
    if (!$s['title']) return 'عنوان فرم را وارد کنید.';
    $s['method']=field('method')==='direct'?'direct':'lookup';
    $s['sender']=digits(field('sender'));
    $s['sms_text']=sanitize_textarea_field(field('sms_text'));
    if ($s['enabled'] && sms_error($s)) return sms_error($s);
    if (defined('VOROODAK_KAVENEGAR_KEY')) unset($s['key']);
    if (!update_option('bbl_settings',$s,false) && get_option('bbl_settings')!=$s) return 'ذخیره ممکن نشد.';
    return '';
}
function gateway_error($status) {
    if ($status===412) return 'خطای ۴۱۲ · شماره خط فرستنده معتبر نیست.';
    if ($status===416) return 'خطای ۴۱۶ · IP خروجی سرور وردپرس در فهرست مجاز کاوه‌نگار نیست. تنظیمات دسترسی کلید را بررسی کنید.';
    return $status===-1?'ارتباط با کاوه‌نگار برقرار نشد.':'کد خطای کاوه‌نگار '.(int)$status;
}
function panel() {
    global $wpdb;
    if (!current_user_can('manage_options')) return;
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        check_admin_referer('bbl_config');
        $message='تنظیمات ذخیره شد.';
        if (isset($_POST['migrate'])) {
            $count=migrate_numbers();
            $error=$count===false?'انتقال انجام نشد. ساختار پایگاه داده را بررسی کنید.':'';
            $message=sprintf('%d شماره تازه منتقل شد. اطلاعات قبلی محفوظ است.',(int)$count);
        } elseif (isset($_POST['check'])) {
            $s=settings();
            $error='ابتدا کلید را ذخیره کنید.';
            if ($s['key']) {
                $response=wp_remote_post('https://api.kavenegar.com/v1/'.rawurlencode($s['key']).'/account/info.json',['redirection'=>0,'timeout'=>10]);
                $data=json_decode(wp_remote_retrieve_body($response),true);
                $status=(int)($data['return']['status'] ?? -1);
                $error=$status===200?'':gateway_error($status);
                $message='ارتباط با حساب کاوه‌نگار برقرار است. هنوز ارسال پیامک آزمایش نشده است.';
            }
        } elseif (isset($_POST['test'])) {
            $s=settings();
            $phone=mobile(field('receptor'));
            $error=sms_error($s) ?: 'شماره گیرنده را بررسی کنید.';
            if ($phone && !sms_error($s)) {
                $error='برای ارسال آزمایشی یک دقیقه صبر کنید.';
                if (quota('admin-test',1,60)) {
                    $status=deliver($phone,(string)random_int(100000,999999),$s);
                    $error=$status===200?'':gateway_error($status);
                    $message='کاوه‌نگار درخواست آزمایشی را پذیرفت. دریافت پیامک را روی گوشی بررسی کنید.';
                }
            }
        } else $error=save_settings();
        add_settings_error('bbl','result',esc_html($error ?: $message),$error?'error':'success');
    }
    $s=settings();
    require __DIR__.'/panel.php';
}
