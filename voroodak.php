<?php
/**
 * Plugin Name: ورودک | ورود پیامکی
 * Description: ورود و عضویت یک‌مرحله‌ای با شماره ایران و اعتبارسنجی کاوه‌نگار
 * Version: 1.2.0
 * Requires at least: 5.9
 * Requires PHP: 7.4
 */
namespace Voroodak;
defined('ABSPATH') || exit;

add_filter('plugin_action_links_'.plugin_basename(__FILE__),function($actions){
    if (current_user_can('manage_options')) {
        $link = '<a href="'.esc_url(admin_url('admin.php?page=voroodak')).'">تنظیمات</a>';
        $actions = ['settings'=>$link] + $actions;
    }
    return $actions;
});

const DEFAULTS = [
    'enabled'=>0, 'signup'=>1, 'remember'=>0, 'key'=>'', 'template'=>'',
    'method'=>'default', 'sender'=>'', 'sms_text'=>"کد ورود به {site}: {code}\nاعتبار کد {seconds} ثانیه",
    'ttl'=>120, 'delay'=>60, 'tries'=>5, 'phone_limit'=>5, 'ip_limit'=>20, 'daily'=>300,
    'title'=>'ورود یا عضویت', 'description'=>'شماره موبایل خود را وارد کنید تا کد تأیید برایتان پیامک شود.',
    'color'=>'#245aca', 'theme'=>'dark', 'terms'=>'', 'destination'=>'/',
    'page'=>0, 'redirect_login'=>0, 'logo'=>'', 'button'=>'دریافت کد تأیید'
];

function settings() {
    $saved = get_option('bbl_settings', []);
    $s = array_merge(DEFAULTS, $saved);
    // Preserve the effective delivery mode of older installations.
    if ($s['method']==='direct') $s['method']=$s['sender']===''?'default':'custom';
    if (!isset($saved['method']) && !empty($saved['template'])) $s['method']='lookup';
    if (defined('VOROODAK_KAVENEGAR_KEY')) $s['key'] = VOROODAK_KAVENEGAR_KEY;
    return $s;
}
function sms_error($s) {
    if (!$s['key']) return 'کلید کاوه‌نگار را وارد کنید.';
    if (in_array($s['method'],['default','custom'],true)) {
        if (strpos($s['sms_text'],'{code}')===false) return 'متن پیامک باید شامل {code} باشد.';
        if ($s['method']==='custom' && !preg_match('/^\+?[0-9]+$/D',$s['sender'])) return 'شماره خط اختصاصی را وارد کنید.';
    } elseif ($s['method']!=='lookup' || !$s['template']) return 'نام الگوی تأییدشده را وارد کنید.';
    return '';
}
function ready() {
    $s = settings();
    return $s['enabled'] && !sms_error($s);
}
function table() {
    global $wpdb;
    return $wpdb->prefix.'bbl_state';
}
function migrate_numbers() {
    global $wpdb;
    // Only copy unambiguous full + local Iranian pairs. Never replace a binding.
    $result = $wpdb->query("INSERT INTO $wpdb->usermeta (user_id,meta_key,meta_value)
        SELECT a.user_id,'_bbl_mobile',CONCAT('0',b.meta_value)
        FROM $wpdb->usermeta a JOIN $wpdb->usermeta b ON b.user_id=a.user_id
        JOIN $wpdb->usermeta c ON c.user_id=a.user_id
        LEFT JOIN $wpdb->usermeta old ON old.user_id=a.user_id AND old.meta_key='_bbl_mobile'
        WHERE a.meta_key='digits_phone' AND b.meta_key='digits_phone_no'
          AND c.meta_key='digt_countrycode' AND c.meta_value='+98'
          AND b.meta_value REGEXP '^9[0-9]{9}$' AND a.meta_value=CONCAT('+98',b.meta_value)
          AND old.umeta_id IS NULL
          AND NOT EXISTS (SELECT 1 FROM $wpdb->usermeta other
             WHERE other.user_id=a.user_id AND other.meta_key='digits_phone' AND other.umeta_id<>a.umeta_id)
          AND NOT EXISTS (SELECT 1 FROM $wpdb->usermeta d WHERE d.user_id<>a.user_id
             AND ((d.meta_key='digits_phone' AND d.meta_value=a.meta_value)
               OR (d.meta_key='digits_phone_no' AND d.meta_value=b.meta_value)
               OR (d.meta_key='_bbl_mobile' AND d.meta_value=CONCAT('0',b.meta_value))))
        GROUP BY a.user_id,b.meta_value HAVING COUNT(*)=1");
    if ($result) {
        foreach ($wpdb->get_col("SELECT user_id FROM $wpdb->usermeta WHERE meta_key='_bbl_mobile'") as $id)
            wp_cache_delete($id,'user_meta');
    }
    return $result;
}
register_activation_hook(__FILE__, function(){
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    dbDelta('CREATE TABLE '.table()." (
        id char(64) NOT NULL,
        digest char(64) NOT NULL DEFAULT '',
        hits int unsigned NOT NULL DEFAULT 0,
        expires bigint unsigned NOT NULL,
        PRIMARY KEY  (id),
        KEY expires (expires)
    ) ".$wpdb->get_charset_collate().';');
    if (!wp_next_scheduled('bbl_cleanup')) wp_schedule_event(time()+3600,'hourly','bbl_cleanup');
});
add_action('bbl_cleanup', function(){
    global $wpdb;
    $wpdb->query('DELETE FROM '.table().' WHERE expires < '.time());
});
register_deactivation_hook(__FILE__, function(){ wp_clear_scheduled_hook('bbl_cleanup'); });

function digits($value) {
    return strtr($value,array_combine(preg_split('//u','۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),str_split('01234567890123456789')));
}
function mobile($value) {
    $value = preg_replace('/[\s()-]/','',digits($value));
    return preg_match('/^(?:\+98|0098|98|0)?(9[0-9]{9})$/D',$value,$m) ? '0'.$m[1] : '';
}
function field($name) {
    return isset($_POST[$name]) && is_string($_POST[$name]) ? trim(wp_unslash($_POST[$name])) : '';
}
function signature($value) {
    return hash_hmac('sha256',$value,wp_salt('auth'));
}
function quota($name,$limit,$seconds) {
    global $wpdb;
    $id = signature('quota:'.$name);
    $now = time();
    $sql = 'INSERT INTO '.table().' (id,hits,expires) VALUES (%s,1,%d)
        ON DUPLICATE KEY UPDATE hits=IF(expires<=%d,1,hits+1), expires=IF(expires<=%d,%d,expires)';
    if (!$wpdb->query($wpdb->prepare($sql,$id,$now+$seconds,$now,$now,$now+$seconds))) return false;
    $count = $wpdb->get_var($wpdb->prepare('SELECT hits FROM '.table().' WHERE id=%s',$id));
    return $count !== null && (int)$count <= $limit;
}
function kavenegar($key,$path,$params=null) {
    $url = 'https://api.kavenegar.com/v1/'.rawurlencode($key).$path;
    $args = ['timeout'=>10,'redirection'=>0];
    if ($params===null) {
        $res = wp_remote_get($url,$args);
    } else {
        $args['body'] = $params;
        $res = wp_remote_post($url,$args);
    }
    if (is_wp_error($res)) return ['status'=>-1,'message'=>$res->get_error_message(),'entries'=>null];
    $http = (int)wp_remote_retrieve_response_code($res);
    $body = json_decode(wp_remote_retrieve_body($res),true);
    $status = (int)($body['return']['status'] ?? 0);
    $message = is_string($body['return']['message'] ?? null) ? trim($body['return']['message']) : '';
    if ($status===200 && $http!==200) return ['status'=>-1,'message'=>"HTTP $http",'entries'=>null];
    return ['status'=>$status ?: -1,'message'=>$message ?: ($http && $http!==200 ? "HTTP $http" : ''),'entries'=>$body['entries'] ?? null];
}
function deliver($phone,$code,$s) {
    if ($err=sms_error($s)) return ['status'=>-2,'message'=>$err];
    if ($s['method']!=='lookup') {
        $path='/sms/send.json';
        $text=strtr($s['sms_text'],['{code}'=>$code,'{site}'=>wp_specialchars_decode(get_bloginfo('name'),ENT_QUOTES),'{seconds}'=>(string)$s['ttl']]);
        $text=preg_replace('/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u','',$text) ?? $text;
        $params=['receptor'=>$phone,'message'=>$text];
        if ($s['method']==='custom') $params['sender']=$s['sender'];
    } else {
        $path='/verify/lookup.json';
        $params=['receptor'=>$phone,'template'=>$s['template'],'token'=>$code,'type'=>'sms'];
    }
    return kavenegar($s['key'],$path,$params);
}
function issue($phone,$s,$ip) {
    if (!quota('ip'.$ip,$s['ip_limit'],3600) || !quota('wait'.$phone,1,$s['delay'])
        || !quota('number'.$phone,$s['phone_limit'],3600) || !quota('total',$s['daily'],86400))
        return 'تعداد درخواست‌ها زیاد است. کمی بعد دوباره تلاش کنید.';
    $code = (string)random_int(100000,999999);
    $ticket = bin2hex(random_bytes(24));
    $result = deliver($phone,$code,$s);
    if ($result['status']!==200) {
        update_option('bbl_error',[$result['status'],time(),$result['message']],false);
        return 'ارسال پیامک انجام نشد. کمی بعد دوباره تلاش کنید.';
    }
    global $wpdb;
    if (!$wpdb->replace(table(),['id'=>signature('otp'.$phone),'digest'=>signature($ticket.$phone.$code),
        'hits'=>0,'expires'=>time()+$s['ttl']])) return 'ذخیرهٔ درخواست ممکن نشد.';
    return ['ticket'=>$ticket,'delay'=>$s['delay'],'ttl'=>$s['ttl']];
}

// Never identify a user by an editable profile field. Block ambiguous legacy records.
function account($phone,$signup) {
    global $wpdb;
    $local = substr($phone,1);
    $full = '+98'.$local;
    $ids = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT user_id FROM $wpdb->usermeta
        WHERE meta_key IN ('digits_phone','digits_phone_no','_bbl_mobile')
        AND meta_value IN (%s,%s,%s,%s,%s) LIMIT 2",$phone,$local,$full,'98'.$local,'0098'.$local));
    if ($wpdb->last_error || count($ids)>1) return false;
    if (!$ids) {
        if (!$signup || is_multisite()) return false;
        if (!apply_filters('voroodak_allow_signup',true,$phone)) return false;
        $id = wp_insert_user([
            'user_login'=>'otp_'.bin2hex(random_bytes(10)), 'user_pass'=>wp_generate_password(40),
            'display_name'=>'عضو سایت', 'role'=>'subscriber',
            'meta_input'=>['_bbl_mobile'=>$phone]
        ]);
        if (is_wp_error($id)) return false;
    } else {
        $id = (int)$ids[0];
    }
    $user = get_userdata($id);
    if (!$user || array_values($user->roles)!==['subscriber'] || $user->user_status ||
        is_super_admin($id) || user_can($user,'edit_posts') || user_can($user,'manage_options')) return false;
    $stored = get_user_meta($id,'_bbl_mobile',true);
    if ($stored !== '' && $stored !== $phone) return false;
    if (!$stored && (get_user_meta($id,'digits_phone',true)!==$full ||
        get_user_meta($id,'digits_phone_no',true)!==$local ||
        get_user_meta($id,'digt_countrycode',true)!=='+98')) return false;
    $checked = apply_filters('wp_authenticate_user',$user,'');
    if (!($checked instanceof \WP_User) || $checked->ID!==$user->ID) return false;
    if (!$stored && !add_user_meta($id,'_bbl_mobile',$phone,true)) return false;
    return $user;
}
function verify($phone,$s,$ip) {
    global $wpdb;
    $error = 'کد نادرست یا منقضی شده است. آخرین پیامک را بررسی کنید.';
    $code = digits(field('code'));
    $ticket = field('ticket');
    if (!preg_match('/^[0-9]{6}$/D',$code) || !preg_match('/^[a-f0-9]{48}$/D',$ticket)) return $error;
    if (!quota('verify'.$ip,60,900)) return 'تلاش بیش از حد مجاز است. بعداً امتحان کنید.';
    $key = signature('otp'.$phone);
    $lock = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,2)',$key));
    if ((int)$lock!==1) return 'دوباره تلاش کنید.';
    try {
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM '.table().' WHERE id=%s',$key));
        if (!$row || $row->expires<=time() || $row->hits >= $s['tries']) return $error;
        if (!hash_equals($row->digest,signature($ticket.$phone.$code))) {
            $wpdb->query($wpdb->prepare('UPDATE '.table().' SET hits=hits+1 WHERE id=%s AND digest=%s',$key,$row->digest));
            return $error;
        }
        if ($wpdb->delete(table(),['id'=>$key,'digest'=>$row->digest])!==1) return $error;
        $user = account($phone,$s['signup']);
        if (!$user) return 'ورود پیامکی برای این شماره امکان‌پذیر نیست. با پشتیبانی تماس بگیرید.';
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$key));
    }
    wp_clear_auth_cookie();
    wp_set_current_user($user->ID);
    wp_set_auth_cookie($user->ID,(bool)$s['remember']);
    do_action('wp_login',$user->user_login,$user);
    $fallback = home_url($s['destination']);
    $target = wp_validate_redirect(field('next') ?: $fallback,$fallback);
    return ['url'=>wp_validate_redirect(apply_filters('voroodak_redirect',$target,$user),$fallback)];
}
add_action('wp_ajax_nopriv_bbl_auth',function(){
    if (!ready() || $_SERVER['REQUEST_METHOD']!=='POST' || ($_SERVER['HTTP_X_VOROODAK'] ?? '')!=='1'
        || !check_ajax_referer('bbl_auth','nonce',false)) wp_send_json_error('صفحه را تازه کنید.',403);
    $phone = mobile(field('mobile'));
    if (!$phone) wp_send_json_error('شماره موبایل معتبر وارد کنید.');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $result = field('step')==='send' ? issue($phone,settings(),$ip) : verify($phone,settings(),$ip);
    if (is_string($result)) wp_send_json_error($result);
    wp_send_json_success($result);
});

function login_page() {
    $page=(int)settings()['page'];
    return $page && is_page($page);
}
add_filter('the_content',function($content){
    if (!ready() || !login_page() || !is_main_query() || !in_the_loop() || has_shortcode($content,'voroodak')) return $content;
    return $content."\n\n[voroodak]";
},9);
add_filter('login_url',function($url,$redirect,$reauth){
    $s=settings();
    if (!ready() || !$s['redirect_login'] || !$s['page'] || $reauth || get_post_status($s['page'])!=='publish') return $url;
    $page=get_permalink($s['page']);
    return $redirect ? add_query_arg('redirect_to',rawurlencode($redirect),$page) : $page;
},10,3);
add_action('template_redirect',function(){
    if (ready() && (login_page() || (is_singular() && has_shortcode(get_post_field('post_content',get_queried_object_id()),'voroodak')))) {
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true);
        nocache_headers();
    }
});
require __DIR__.'/form.php';
if (is_admin()) require __DIR__.'/admin.php';

