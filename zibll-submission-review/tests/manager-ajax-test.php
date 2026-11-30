<?php

if (PHP_SAPI !== 'cli') { exit(1); }

require_once __DIR__ . '/i18n-helpers.php';
define('ABSPATH', __DIR__ . '/');
define('ZSR_OPTION', 'zsr_options');
define('MB_IN_BYTES', 1048576);

set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

class WP_Error
{
    public $code;
    public $message;
    public $data;
    public function __construct($code, $message = '', $data = null) { $this->code=$code; $this->message=$message; $this->data=$data; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}

class MaResponse extends RuntimeException
{
    public $payload;
    public $status;
    public function __construct($payload, $status) { $this->payload=$payload; $this->status=$status; parent::__construct('response'); }
}

$ma_checks=0;
$ma_hooks=array();
function ma_assert($condition,$message) { $GLOBALS['ma_checks']++; if(!$condition){fwrite(STDERR,"FAIL: $message\n");exit(1);} }
function ma_reset()
{
    $GLOBALS['ma_options']=array('zsr_cap_review'=>array('editor'));
    $GLOBALS['ma_user']=12;
    $GLOBALS['ma_calls']=array();
    $GLOBALS['ma_writes']=array();
    $GLOBALS['ma_results']=array();
    $GLOBALS['ma_term_reads']=array(101=>array(7),102=>array(8));
    $GLOBALS['ma_no_cache']=0;
    $_SERVER['REQUEST_METHOD']='POST';
    $_POST=array('operation'=>'save','post_id'=>'101','_wpnonce'=>'zsr_article_manager:valid','payload'=>'{}');
    $_REQUEST=$_POST;
}

function get_option($key,$default=false) { return $key===ZSR_OPTION?$GLOBALS['ma_options']:$default; }
function get_current_user_id() { return $GLOBALS['ma_user']; }
function get_userdata($id) { return $id>0?(object)array('ID'=>$id,'roles'=>array($id===12?'editor':'subscriber'),'display_name'=>'User '.$id):false; }
function wp_get_current_user() { return get_userdata(get_current_user_id()); }
function wp_roles() { return new class { public function get_names(){return array('editor'=>'Editor','subscriber'=>'Subscriber');} }; }
function get_post($id) { return in_array((int)$id,array(101,102),true)?(object)array('ID'=>(int)$id,'post_type'=>'post','post_status'=>'pending','post_author'=>99):null; }
function is_wp_error($value) { return $value instanceof WP_Error; }
function nocache_headers() { $GLOBALS['ma_no_cache']++; }
function wp_verify_nonce($nonce,$action) { return is_string($nonce)&&$nonce===$action.':valid'; }
function check_ajax_referer($action,$name) { if(!wp_verify_nonce($_REQUEST[$name]??null,$action)){wp_send_json(array('error'=>true,'msg'=>'nonce_invalid'),403);} }
function wp_send_json($payload,$status=200) { throw new MaResponse($payload,$status); }
function wp_send_json_error($payload,$status=200) { wp_send_json(array('success'=>false,'data'=>$payload),$status); }
function wp_send_json_success($payload,$status=200) { wp_send_json(array('success'=>true,'data'=>$payload),$status); }
function wp_slash($value) { return is_array($value)?array_map('wp_slash',$value):(is_string($value)?addslashes($value):$value); }
function wp_unslash($value) { return is_array($value)?array_map('wp_unslash',$value):(is_string($value)?stripslashes($value):$value); }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/','',strtolower($value)); }
function sanitize_text_field($value) { return trim(strip_tags((string)$value)); }
function absint($value) { return abs((int)$value); }
function add_action($name,$callback,$priority=10,$accepted_args=1) { $GLOBALS['ma_hooks'][$name]=$callback; }
function zsr_log($level,$event,$context=array()) {}
function get_taxonomy($name) { return $name==='category'?(object)array('name'=>'category','show_ui'=>true,'object_type'=>array('post')):false; }
function term_exists($id,$taxonomy) { return $taxonomy==='category'&&in_array((int)$id,array(7,8,9),true)?array('term_id'=>(int)$id):null; }
function wp_get_object_terms($id,$taxonomy,$args=array()) { return $GLOBALS['ma_term_reads'][$id]; }
function zsr_get_managed_post($id) { return zsr_get_review_post($id,0,false); }
function zsr_manage_execute($id,$operation,$payload,$version)
{
    $GLOBALS['ma_calls'][]=compact('id','operation','payload','version');
    if(isset($GLOBALS['ma_results'][$id])){return $GLOBALS['ma_results'][$id];}
    $GLOBALS['ma_writes'][]=$id;
    return array('post_id'=>$id,'status'=>'pending','version'=>str_repeat('b',64),'message'=>'saved');
}

require_once dirname(__DIR__) . '/inc/core/options.php';
require_once dirname(__DIR__) . '/inc/core/capabilities.php';
require_once dirname(__DIR__) . '/inc/frontend/review-query.php';
require_once dirname(__DIR__) . '/inc/ajax/submit.php';
require_once dirname(__DIR__) . '/inc/ajax/manager.php';

function ma_run($callback='zsr_ajax_article_manager')
{
    $_REQUEST=$_POST;
    try { $callback(); } catch(MaResponse $response) { return $response; }
    ma_assert(false,'endpoint must terminate in a JSON response');
}
function ma_payload($operation,$payload) { $_POST['operation']=$operation;$_POST['payload']=wp_slash(json_encode($payload)); }
function ma_denied($code,$status=400,$callback='zsr_ajax_article_manager')
{
    $response=ma_run($callback);
    ma_assert($response->status===$status && empty($response->payload['success']) && ($response->payload['data']['code']??'')===$code,'request rejected with '.$code);
    ma_assert($GLOBALS['ma_calls']===array() && $GLOBALS['ma_writes']===array(),'rejected request never reaches article mutation');
    ma_assert($GLOBALS['ma_no_cache']>0,'rejected request is not cacheable');
}

ma_assert(($ma_hooks['wp_ajax_zsr_review']??'')==='zsr_ajax_legacy_manager','legacy review endpoint uses version-aware manager');
foreach(array('zsr_article_manager','zsr_article_media','zsr_review') as $action){
    ma_assert(!isset($ma_hooks['wp_ajax_nopriv_'.$action]),'no guest endpoint registered for '.$action);
}

foreach(array('zsr_ajax_article_manager','zsr_ajax_article_media') as $callback){
    foreach(array(0,99) as $user){ma_reset();$GLOBALS['ma_user']=$user;ma_denied('zsr_forbidden',403,$callback);}
    foreach(array('zsr_enable','zsr_enable_review') as $option){ma_reset();$GLOBALS['ma_options'][$option]=false;ma_denied('zsr_forbidden',403,$callback);}
    foreach(array(null,123,array('bad'),'wrong','zsr_review:valid') as $nonce){
        ma_reset();if($nonce===null){unset($_POST['_wpnonce']);}else{$_POST['_wpnonce']=$nonce;}
        ma_denied('zsr_nonce',403,$callback);
    }
    ma_reset();$_SERVER['REQUEST_METHOD']='GET';ma_denied('zsr_nonce',403,$callback);
}
foreach(array('101junk','-101','0101','0',0,array(101),'99999999999999999999999999') as $id){
    ma_reset();$_POST['post_id']=$id;ma_denied('zsr_post',403);
}
foreach(array(array(),'{','null','42',str_repeat('x',4*MB_IN_BYTES+1)) as $raw){
    ma_reset();$_POST['payload']=$raw;ma_denied('zsr_payload');
}

foreach(array('',str_repeat('a',64)) as $version){
    ma_reset();
    $_POST=array('_wpnonce'=>'zsr_review:valid','post_id'=>'101','method'=>'approve','msg'=>'Review','version'=>$version);
    $GLOBALS['ma_results'][101]=new WP_Error('zsr_conflict','stale version',array('status'=>409));
    $response=ma_run('zsr_ajax_legacy_manager');
    ma_assert(!empty($response->payload['error']) && $response->payload['msg']==='stale version','legacy manager propagates stale version rejection');
    ma_assert(count($GLOBALS['ma_calls'])===1 && $GLOBALS['ma_calls'][0]['version']===$version,'legacy manager forwards caller version without substituting a fresh value');
    ma_assert($GLOBALS['ma_writes']===array(),'legacy stale rejection performs no write');
}
foreach(array(0,99) as $user){
    ma_reset();$GLOBALS['ma_user']=$user;$_POST=array('_wpnonce'=>'zsr_review:valid','post_id'=>'101','method'=>'approve');
    $response=ma_run('zsr_ajax_legacy_manager');
    ma_assert(!empty($response->payload['error']) && $GLOBALS['ma_calls']===array(),'legacy route enforces configured role');
}
ma_reset();$_POST=array('_wpnonce'=>array('wrong'),'post_id'=>'101','method'=>'approve');
$response=ma_run('zsr_ajax_legacy_manager');
ma_assert(!empty($response->payload['error']) && $GLOBALS['ma_calls']===array(),'legacy route rejects malformed nonce before delegation');

$items=array(array('id'=>101,'version'=>str_repeat('a',64)),array('id'=>102,'version'=>str_repeat('b',64)));
foreach(array(
    array('items'=>array($items[0],array('id'=>'102junk')),'method'=>'approve','code'=>'zsr_bulk_id'),
    array('items'=>array($items[0],$items[0]),'method'=>'approve','code'=>'zsr_bulk_id'),
    array('items'=>array_fill(0,51,$items[0]),'method'=>'approve','code'=>'zsr_bulk'),
    array('items'=>$items,'method'=>'delete','code'=>'zsr_bulk'),
    array('items'=>$items,'method'=>'save','patch'=>array('theme'=>array('subtitle'=>'x')),'code'=>'zsr_bulk_fields'),
    array('items'=>$items,'method'=>'save','patch'=>array('core'=>array('post_content'=>'x')),'code'=>'zsr_bulk_fields'),
    array('items'=>$items,'method'=>'save','patch'=>array('taxonomies'=>array('category'=>array(7,999))),'code'=>'zsr_bulk_terms'),
    array('items'=>$items,'method'=>'save','patch'=>array('taxonomies'=>array('category'=>array(array(7)))),'code'=>'zsr_bulk_terms'),
    array('items'=>$items,'method'=>'save','patch'=>array('taxonomies'=>array('private_tax'=>array(7))),'code'=>'zsr_bulk_terms'),
) as $case){
    ma_reset();$code=$case['code'];unset($case['code']);ma_payload('bulk',$case);ma_denied($code);
}
ma_reset();ma_payload('bulk',array('items'=>$items,'method'=>'save','patch'=>array('core'=>array('comment_status'=>'closed'),'taxonomies'=>array('category'=>array(9)))));
$response=ma_run();
ma_assert(!empty($response->payload['success']) && count($GLOBALS['ma_calls'])===2,'valid bulk delegates each selected article once');
ma_assert($GLOBALS['ma_calls'][0]['payload']['patch']['taxonomies']['category']===array(7,9) && $GLOBALS['ma_calls'][1]['payload']['patch']['taxonomies']['category']===array(8,9),'bulk category addition preserves individual article categories');
ma_assert($GLOBALS['ma_calls'][0]['version']===$items[0]['version'] && $GLOBALS['ma_calls'][1]['version']===$items[1]['version'],'bulk preserves each caller article version');
ma_reset();$GLOBALS['ma_results'][102]=new WP_Error('zsr_conflict','stale version');ma_payload('bulk',array('items'=>$items,'method'=>'approve'));
$response=ma_run();
ma_assert($response->payload['data']['results'][0]['ok']===true && $response->payload['data']['results'][1]['ok']===false && $response->payload['data']['results'][1]['code']==='zsr_conflict','bulk reports independent stale result without claiming total success');
ma_assert($GLOBALS['ma_writes']===array(101),'failed bulk article is not recorded as written');

ma_reset();$GLOBALS['ma_term_reads'][102]=new WP_Error('term_read_failed','cannot read terms');ma_payload('bulk',array('items'=>$items,'method'=>'save','patch'=>array('taxonomies'=>array('category'=>array(9)))));
$response=ma_run();
ma_assert($GLOBALS['ma_writes']===array(101),'failed existing category read cannot turn additive edit into replacement');
ma_assert(empty($response->payload['data']['results'][1]['ok']),'failed existing category read is reported for the affected article');

restore_error_handler();
fwrite(STDOUT,"manager AJAX tests passed ({$ma_checks} assertions)\n");
