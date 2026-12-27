<?php
namespace Voroodak;
defined('ABSPATH') || exit;
add_action('admin_menu',function(){
    $hook=add_menu_page('ورودک','ورودک','manage_options','voroodak',__NAMESPACE__.'\panel','dashicons-smartphone',81);
    add_action('load-'.$hook,function(){
        wp_enqueue_media();
        wp_enqueue_style('voroodak-admin',plugins_url('admin.css',__FILE__),[],'1.2.0');
        wp_enqueue_script('voroodak-admin',plugins_url('admin.js',__FILE__),[],'1.2.0',true);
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
    $s['method']=field('method');
    if (!in_array($s['method'],['default','custom','lookup'],true)) return 'روش ارسال را انتخاب کنید.';
    $s['sender']=digits(field('sender'));
    $s['sms_text']=sanitize_textarea_field(field('sms_text'));
    if ($s['enabled'] && sms_error($s)) return sms_error($s);
    if (defined('VOROODAK_KAVENEGAR_KEY')) unset($s['key']);
    if (!update_option('bbl_settings',$s,false) && get_option('bbl_settings')!=$s) return 'ذخیره ممکن نشد.';
    return '';
}
function gateway_error($status,$detail='') {
    $map = [
        401=>'خطای ۴۰۱ · حساب کاوه‌نگار غیرفعال است.',
        403=>'خطای ۴۰۳ · کلید API معتبر نیست.',
        407=>'خطای ۴۰۷ · دسترسی به این متد برای کلید فعال نیست.',
        411=>'خطای ۴۱۱ · شماره گیرنده معتبر نیست.',
        412=>'خطای ۴۱۲ · خط فرستنده نامعتبر است. خط پیش‌فرض حساب کاوه‌نگار را تنظیم کنید یا در حالت «خط اختصاصی» شماره یک خط فعال را وارد کنید.',
        413=>'خطای ۴۱۳ · متن پیامک خالی یا بیش از حد مجاز طولانی است.',
        416=>'خطای ۴۱۶ · IP خروجی سرور وردپرس در فهرست مجاز کاوه‌نگار نیست. تنظیمات دسترسی کلید را بررسی کنید.',
        418=>'خطای ۴۱۸ · اعتبار حساب کاوه‌نگار کافی نیست.',
        422=>'خطای ۴۲۲ · متن پیامک شامل کاراکتر نامناسب است.',
        424=>'خطای ۴۲۴ · الگو در این حساب پیدا نشد. نام دقیق الگوی تأییدشده را وارد کنید.',
        426=>'خطای ۴۲۶ · استفاده از این روش نیازمند سرویس پیشرفته در کاوه‌نگار است.',
        427=>'خطای ۴۲۷ · دسترسی این حساب به خط فرستنده را بررسی کنید.',
    ];
    if ($status===-2 && $detail!=='') return $detail;
    $text = $map[$status] ?? ($status===-1?'ارتباط با کاوه‌نگار برقرار نشد.':'کد خطای کاوه‌نگار '.(int)$status);
    return $detail!=='' ? $text.' (پاسخ سرویس: '.$detail.')' : $text;
}
function check_connection($s) {
    if (!$s['key']) return ['error'=>'ابتدا کلید را ذخیره کنید.'];
    $check_sender=$s['method']==='default';
    $endpoint=$check_sender?'config':'info';
    $res=kavenegar($s['key'],'/account/'.$endpoint.'.json');
    if ($res['status']!==200) return ['error'=>gateway_error($res['status'],$res['message'])];
    $entries=$res['entries'];
    $config=is_array($entries) && isset($entries[0]) && is_array($entries[0]) ? $entries[0] : (is_array($entries) ? $entries : []);
    if ($check_sender && empty($config['defaultsender'])) {
        return ['error'=>'اتصال به کاوه‌نگار برقرار است، اما در تنظیمات حساب کاوه‌نگار خط پیش‌فرض (defaultsender) خالی است. در پنل کاوه‌نگار یک خط پیش‌فرض تنظیم کنید، یا شماره خط را در حالت «خط اختصاصی» وارد کنید، یا از «الگوی اعتبارسنجی» استفاده کنید.'];
    }
    if ($err=sms_error($s)) return ['error'=>$err];
    $msg='اتصال به حساب برقرار است.';
    if ($check_sender) $msg.=' خط پیش‌فرض حساب: '.$config['defaultsender'].' ·';
    return ['error'=>'','message'=>$msg.' برای تأیید نهایی، پیامک آزمایشی بفرستید.'];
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
            $check=check_connection($s);
            $error=$check['error'];
            $message=$check['message'] ?? '';
        } elseif (isset($_POST['test'])) {
            $s=settings();
            $phone=mobile(field('receptor'));
            $error=sms_error($s) ?: 'شماره گیرنده را بررسی کنید.';
            if ($phone && !sms_error($s)) {
                $error='در یک دقیقه حداکثر ۵ پیامک آزمایشی می‌توان فرستاد.';
                if (quota('admin-test',5,60)) {
                    $result=deliver($phone,(string)random_int(100000,999999),$s);
                    $error=$result['status']===200?'':gateway_error($result['status'],$result['message']);
                    $message='کاوه‌نگار درخواست آزمایشی را پذیرفت. دریافت پیامک را روی گوشی بررسی کنید.';
                }
            }
        } else $error=save_settings();
        if (isset($_POST['check']) || isset($_POST['test'])) {
            $report=['text'=>$error ?: $message,'error'=>(bool)$error,'time'=>time()];
            update_option('voroodak_test_result',$report,false);
        }
        add_settings_error('bbl','result',esc_html($error ?: $message),$error?'error':'success');
    }
    $s=settings();
    require __DIR__.'/panel.php';
}
