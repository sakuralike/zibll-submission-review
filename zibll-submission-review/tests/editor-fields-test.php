<?php

if (PHP_SAPI !== 'cli') { exit(1); }
define('ABSPATH', __DIR__ . '/');
define('ZIBLL_FFQTTG_META_KEY', '_zibll_ffqttg_download_resources');

class WP_Error {
    public $code;
    public $message;
    public function __construct($code, $message = '') { $this->code = $code; $this->message = $message; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
}
function is_wp_error($value) { return $value instanceof WP_Error; }
function __($value, $domain = '') { return $value; }
function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
function sanitize_textarea_field($value) { return trim(strip_tags((string) $value)); }
function sanitize_title($value) { return strtolower(str_replace(' ', '-', sanitize_text_field($value))); }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/', '', strtolower($value)); }
function wp_kses_post($value) { return preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $value); }
function esc_url_raw($value, $protocols = null) { return in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), $protocols ?? array('http','https'), true) ? $value : ''; }
function wp_strip_all_tags($value) { return strip_tags($value); }
function wp_slash($value) { return is_array($value) ? array_map('wp_slash',$value) : (is_string($value) ? addslashes($value) : $value); }
function wp_unslash($value) { return is_array($value) ? array_map('wp_unslash',$value) : (is_string($value) ? stripslashes($value) : $value); }
function wp_parse_url($url,$component=-1) { return parse_url($url,$component); }
function current_user_can($cap) { return false; }
function get_current_user_id() { return 2; }
function get_userdata($id) { return in_array((int) $id, array(1, 2), true) ? (object) array('ID' => (int) $id, 'display_name' => 'Author ' . $id) : false; }
function get_post($id) { return (int) $id === 101 ? $GLOBALS['ef_post'] : ((int) $id === 55 ? (object) array('ID'=>55,'post_type'=>'attachment','post_mime_type'=>'image/png','post_status'=>'inherit') : null); }
function get_object_taxonomies($type, $output) { return array('category'=>(object) array('name'=>'category','label'=>'分类','show_ui'=>true,'hierarchical'=>true),'post_tag'=>(object) array('name'=>'post_tag','label'=>'标签','show_ui'=>true,'hierarchical'=>false)); }
function get_terms($args) { return array((object) array('term_id'=>7,'name'=>'One','parent'=>0)); }
function get_term($id, $taxonomy = '') { return (int) $id === 7 ? (object) array('term_id'=>7,'name'=>'One','taxonomy'=>$taxonomy) : null; }
function term_exists($id, $taxonomy) { return (int) $id === 7 ? array('term_id'=>7) : null; }
function wp_get_object_terms($id, $taxonomy, $args = array()) { return ($args['fields'] ?? '') === 'ids' ? ($GLOBALS['ef_terms'][$taxonomy] ?? array(7)) : array((object) array('term_id'=>7,'name'=>'One','parent'=>0)); }
function wp_get_post_categories($id) { return $GLOBALS['ef_terms']['category'] ?? array(7); }
function wp_set_object_terms($id, $terms, $taxonomy, $append = false) { $GLOBALS['ef_terms'][$taxonomy] = $terms; return $terms; }
function get_post_meta($id, $key = '', $single = true) { return $key === '' ? $GLOBALS['ef_meta'] : ($GLOBALS['ef_meta'][$key] ?? ''); }
function metadata_exists($type, $id, $key) { return array_key_exists($key, $GLOBALS['ef_meta']); }
function update_post_meta($id, $key, $value) { if ($key === ($GLOBALS['ef_fail'] ?? '')) { return false; } $GLOBALS['ef_meta'][$key]=wp_unslash($value); return true; }
function delete_post_meta($id, $key) { unset($GLOBALS['ef_meta'][$key]); return true; }
function zib_get_option_meta_keys($type) { return array('subtitle','description','keywords','title','cover_image','show_layout','no_article-navs','article_maxheight_xz','featured_video','featured_video_title','featured_video_episode','featured_slide','thumbnail_url'); }
function zib_get_post_meta($id, $key, $single = true) { return in_array($key,zib_get_option_meta_keys('post_meta'),true) ? (($GLOBALS['ef_cache'] ?? $GLOBALS['ef_meta']['zib_other_data'])[$key] ?? '') : get_post_meta($id,$key,true); }
function zib_update_post_meta($id, $key, $value) { if (in_array($key,zib_get_option_meta_keys('post_meta'),true)) { $aggregate=$GLOBALS['ef_meta']['zib_other_data'];$aggregate[$key]=$value;$written=update_post_meta($id,'zib_other_data',$aggregate);$GLOBALS['ef_cache']=$aggregate;return $written; } return update_post_meta($id,$key,$value); }
function wp_cache_delete($key,$group) { if($key==='post_meta_101' && $group==='zib_option_meta_data'){unset($GLOBALS['ef_cache']);} }
function get_post_thumbnail_id($id) { return (int) get_post_meta($id,'_thumbnail_id',true); }
function get_post_format($id) { return $GLOBALS['ef_format'] ?? false; }
function get_post_format_strings() { return array('standard'=>'标准','video'=>'视频'); }
function set_post_format($id,$format) { $GLOBALS['ef_format']=$format; return true; }
function is_sticky($id) { return !empty($GLOBALS['ef_sticky']); }
function stick_post($id) { $GLOBALS['ef_sticky']=true; }
function unstick_post($id) { $GLOBALS['ef_sticky']=false; }
function get_option($key,$default=false) { return $key === 'active_plugins' ? array('giraffepro/function.php') : $default; }
function get_prefix_style_categories() { return array('sample'=>array('name'=>'Preset','color1'=>'#123456','border_enabled'=>'1','vertical_spacing'=>0,'font_size'=>'14','private_field'=>'ignore')); }
function apply_filters($key,$value) { if($key==='csf_posts_zibpay_sections'){$value[]=array('fields'=>array(array('id'=>'plugin_pay_note','type'=>'text','title'=>'扩展付费备注')));} return $value; }
function zibpay_post_mate_csf_fields() {
    if (isset($_GET['post'])) { $GLOBALS['ef_schema_mutated']=true; }
    return array(
        array('id'=>'pay_type','title'=>'付费模式','type'=>'radio','options'=>array('no'=>'关闭','2'=>'付费下载'),'default'=>'no'),
        array('id'=>'points_price','title'=>'积分','type'=>'number','default'=>999),
        array('id'=>'vip_1_points','title'=>'会员积分','type'=>'number'),
        array('id'=>'pay_modo','title'=>'支付方式','type'=>'select','options'=>array('0'=>'现金','points'=>'积分')),
        array('id'=>'pay_details','title'=>'详情','type'=>'textarea','sanitize'=>false),
        array('id'=>'pay_download','title'=>'资源','type'=>'group','fields'=>array(
            array('id'=>'link','title'=>'地址','type'=>'upload'),
            array('id'=>'copy_val','title'=>'提取码','type'=>'text')
        ))
    );
}
function zibll_ffqttg_visibility_options() { return array('public'=>'公开','logged'=>'登录','vip1'=>'会员','reply'=>'回复','payshow'=>'付费'); }
function zibll_ffqttg_get_settings() { return array('download_max_items'=>5); }
function zibll_ffqttg_normalize_resources($rows,$settings=true) { return $rows; }
if (!defined('ZSR_TEST_LEGACY_FFQTTG')) {
function zibll_ffqttg_resource_source_token($id,$index,$resource) { return hash('sha256',serialize(array($id,$index,$resource))); }
function zibll_ffqttg_resolve_category_rule($categories) { return $GLOBALS['ef_category_rule'] ?? null; }
function zibll_ffqttg_apply_category_rule($resources,$categories,$id) {
    $sources=array();$used=array();
    foreach($GLOBALS['ef_meta'][ZIBLL_FFQTTG_META_KEY] ?? array() as $index=>$row){$sources[zibll_ffqttg_resource_source_token($id,$index,$row)]=$row;}
    $rule=zibll_ffqttg_resolve_category_rule($categories);
    foreach($resources as &$resource){
        $token=$resource['source_token'] ?? '';$source=null;
        if($token!==''){if(!isset($sources[$token])||isset($used[$token])){return new WP_Error('invalid_resource_source');}$source=$sources[$token];$used[$token]=true;}
        if(!$rule||$rule['mode']!=='force'){continue;}
        $original=$source['visibility'] ?? '';
        if(in_array($original,array('reply','payshow'),true)){if($resource['visibility']!==$original){return new WP_Error('category_rule_special_resource');}continue;}
        if($resource['visibility']!==$rule['visibility']){return new WP_Error('category_rule_forced');}
        if($source){$resource['visibility']=$original ?: 'logged';}
    }
    return $resources;
}
}
class WR_Waifu {
    public static function get_all_waifus($args) { return array((object)array('id'=>9,'name'=>'Character')); }
    public static function get_waifu($id) { return (int)$id===9 ? (object)array('id'=>9,'status'=>1) : null; }
}

$ef_post=(object) array('ID'=>101,'post_type'=>'post','post_status'=>'publish','post_title'=>'Original','post_content'=>'<!-- wp:paragraph --><p>Original</p><!-- /wp:paragraph -->','post_excerpt'=>'Excerpt','post_author'=>1,'post_date'=>'2026-11-30 10:00:00','post_name'=>'original','post_password'=>'private-password','comment_status'=>'closed','ping_status'=>'closed');
$ef_meta=array('posts_zibpay'=>array('pay_type'=>'2','pay_modo'=>'points','points_price'=>0,'pay_details'=>'<b>keep</b>','unknown_old'=>'preserve','pay_download'=>array(array('link'=>'https://example.test/file','copy_val'=>'1234','legacy'=>'preserve'))),'zib_other_data'=>array('subtitle'=>'Old subtitle','no_article-navs'=>false,'private_counter'=>37),'_zibll_auth_name'=>'Keep auth','_private'=>'never expose');
if (defined('ZSR_TEST_LEGACY_FFQTTG')) {
    $ef_meta[ZIBLL_FFQTTG_META_KEY]=array(array('url'=>'https://example.test/existing','extract_code'=>'1234','unzip_code'=>'','visibility'=>'logged'));
}
$ef_terms=array('category'=>array(7),'post_tag'=>array());
$ef_schema_mutated=false;
function ef_assert($condition,$message) { if (!$condition) { fwrite(STDERR,"FAIL: $message\n"); exit(1); } }

require dirname(__DIR__) . '/inc/domain/editor-fields.php';
$before=$ef_meta;
$_GET['post']='101';
$schema=zsr_editor_schema($ef_post);
$values=zsr_editor_values($ef_post);
if (defined('ZSR_TEST_LEGACY_FFQTTG')) {
    ef_assert(!function_exists('zibll_ffqttg_resource_source_token') && !function_exists('zibll_ffqttg_apply_category_rule'),'legacy package exposes neither source tokens nor category rules');
    ef_assert($values['ffqttg']['resources']===$ef_meta[ZIBLL_FFQTTG_META_KEY],'existing legacy resources can be read without adding a token');
}
ef_assert(!$GLOBALS['ef_schema_mutated'] && $_GET['post']==='101','schema reads are side effect free');
ef_assert(in_array('plugin_pay_note',array_column($schema[3]['fields'],'id'),true),'payment extensions registered on section filter are editable');
$giraffe_schema=array_column(array_column($schema,null,'id')['giraffe']['fields'],null,'id');
ef_assert($giraffe_schema['_single_prefix_style_id']['presets']['style_sample']===array('_single_prefix_color1'=>'#123456','_single_prefix_border'=>'1','_single_prefix_vertical_spacing'=>0,'_single_prefix_font_size'=>'14'),'prefix preset exposes only supported parameter mappings and preserves zero');
ef_assert($values['pay']['points_price']===0,'stored zero is not overwritten by default');
ef_assert($values['core']['post_password']==='' && $values['core']['password_set']===true,'password is not exposed in editor');
ef_assert(strpos(json_encode($values),'private_counter')===false && strpos(json_encode($values),'never expose')===false,'private internal metadata is not exposed');
ef_assert(!isset($values['pay']['unknown_old']) && !isset($values['pay']['pay_download'][0]['legacy']),'unknown payment root and row fields are excluded from editor payload');
$patch=zsr_validate_editor_patch($ef_post,array('core'=>array('post_title'=>'Changed'),'pay'=>array('points_price'=>25)));
ef_assert(!is_wp_error($patch),'valid partial patch accepted');
$core=zsr_editor_core_patch($ef_post,$patch);
ef_assert($core===array('ID'=>101,'post_title'=>'Changed'),'core save does not rewrite status, comments or unchanged content');
ef_assert(zsr_apply_editor_metadata(101,$patch)===true,'metadata write succeeds');
ef_assert($ef_meta['posts_zibpay']['points_price']==25 && $ef_meta['posts_zibpay']['unknown_old']==='preserve' && $ef_meta['posts_zibpay']['pay_details']==='<b>keep</b>','partial payment save preserves unrelated keys');
ef_assert($ef_meta['zib_other_data']===$before['zib_other_data'],'payment save leaves aggregate data untouched');
$download=zsr_validate_editor_patch($ef_post,array('pay'=>array('pay_download'=>array(array('link'=>'https://example.test/file','copy_val'=>'5678')))));
ef_assert(!is_wp_error($download) && zsr_apply_editor_metadata(101,$download)===true,'existing download row can be edited');
ef_assert($ef_meta['posts_zibpay']['pay_download'][0]['legacy']==='preserve','editing a download row preserves unregistered stored row keys');
$ef_meta['posts_zibpay']['pay_download'][]=array('link'=>'https://example.test/second','copy_val'=>'2222','legacy'=>'second metadata');
$reordered=zsr_validate_editor_patch($ef_post,array('pay'=>array('pay_download'=>array(
    array('link'=>'https://example.test/second','copy_val'=>'edited'),
    array('link'=>'https://example.test/file','copy_val'=>'5678'),
))));
ef_assert(!is_wp_error($reordered) && zsr_apply_editor_metadata(101,$reordered)===true,'download rows can be reordered and edited');
ef_assert($ef_meta['posts_zibpay']['pay_download'][0]['legacy']==='second metadata' && $ef_meta['posts_zibpay']['pay_download'][1]['legacy']==='preserve','unregistered row data follows resource identity during reorder');
ef_assert(is_wp_error(zsr_validate_editor_patch($ef_post,array('core'=>array('post_status'=>'publish')))),'generic save cannot bypass status action');
ef_assert(is_wp_error(zsr_validate_editor_patch($ef_post,array('pay'=>array('unknown_old'=>'attack')))),'unknown fields cannot be written');
ef_assert(is_wp_error(zsr_validate_editor_patch($ef_post,array('taxonomies'=>array('category'=>array(999))))),'invalid taxonomy IDs are rejected');
ef_assert(is_wp_error(zsr_validate_editor_patch($ef_post,array('core'=>array('post_author'=>999)))),'unknown author is rejected');
ef_assert(is_wp_error(zsr_validate_editor_patch($ef_post,array('theme'=>array('cover_image'=>'javascript:alert(1)')))),'unsafe media URL is rejected');
ef_assert(is_wp_error(zsr_validate_editor_patch($ef_post,array('theme'=>array('cover_image'=>'magnet:?xt=test')))),'non web URL is rejected for a theme image');
ef_assert(is_wp_error(zsr_validate_editor_patch($ef_post,array('theme'=>array('cover_image'=>'https://')))),'URL without a host is rejected');
ef_assert(is_wp_error(zsr_validate_editor_patch($ef_post,array('pay'=>array('points_price'=>-1)))),'negative price is rejected');
ef_assert(is_wp_error(zsr_validate_editor_patch($ef_post,array('pay'=>array('points_price'=>array(1))))),'non scalar price is rejected');
$clear=zsr_validate_editor_patch($ef_post,array('theme'=>array('subtitle'=>''),'pay'=>array('pay_download'=>array())));
ef_assert(!is_wp_error($clear) && zsr_apply_editor_metadata(101,$clear)===true,'explicit clear accepted');
ef_assert($ef_meta['zib_other_data']['subtitle']==='' && $ef_meta['posts_zibpay']['pay_download']===array(),'explicit empties clear only selected fields');
$ef_fail='zib_other_data';
ef_assert(is_wp_error(zsr_apply_editor_metadata(101,array('theme'=>array('subtitle'=>'failure')))),'failed metadata write is reported');
$ef_fail='';
$ef_meta['zib_other_data']['untouched_slashes']='C:\\private\\quotes\\"remain';
$ef_cache=$ef_meta['zib_other_data'];
ef_assert(zsr_apply_editor_metadata(101,array('theme'=>array('subtitle'=>'quoted \\"text')) )===true,'slashed theme field saves with cache readback');
ef_assert($ef_meta['zib_other_data']['subtitle']==='quoted \\"text' && $ef_meta['zib_other_data']['untouched_slashes']==='C:\\private\\quotes\\"remain','aggregate update preserves slashes in submitted and unrelated fields');
$ef_meta[ZIBLL_FFQTTG_META_KEY]=array(array('url'=>'https://example.test/paid','extract_code'=>'','unzip_code'=>'','visibility'=>'payshow'));
ef_assert(is_wp_error(zsr_validate_editor_patch($ef_post,array('pay'=>array('pay_type'=>'no')))),'payment cannot be disabled while existing paid resources remain');
$clear_resources=zsr_validate_editor_patch($ef_post,array('pay'=>array('pay_type'=>'no'),'ffqttg'=>array('resources'=>array())));
ef_assert(!is_wp_error($clear_resources),'paid mode can be disabled together with clearing paid resources');
if (defined('ZSR_TEST_LEGACY_FFQTTG')) {
    $original_resources=$ef_meta[ZIBLL_FFQTTG_META_KEY];
    $title_patch=zsr_validate_editor_patch($ef_post,array('core'=>array('post_title'=>'Legacy article title')));
    ef_assert(!is_wp_error($title_patch) && zsr_editor_core_patch($ef_post,$title_patch)===array('ID'=>101,'post_title'=>'Legacy article title'),'normal title editing works with existing legacy resources');
    ef_assert($ef_meta[ZIBLL_FFQTTG_META_KEY]===$original_resources,'reading and title validation do not change legacy resources');
    $resources=zsr_editor_values($ef_post)['ffqttg']['resources'];
    $resources[0]['extract_code']='changed';
    $resource_patch=zsr_validate_editor_patch($ef_post,array('ffqttg'=>array('resources'=>$resources)));
    ef_assert(!is_wp_error($resource_patch) && zsr_apply_editor_metadata(101,$resource_patch)===true,'legacy resource edits validate and save without category helper');
    ef_assert($ef_meta[ZIBLL_FFQTTG_META_KEY][0]['extract_code']==='changed' && !isset($ef_meta[ZIBLL_FFQTTG_META_KEY][0]['source_token']),'legacy resource save preserves requested value without persisting a token');
    $historical=array(array('url'=>$resources[0]['url'],'extract_code'=>'old','unzip_code'=>'','visibility'=>'payshow','source_token'=>'expired'));
    $restored_resources=zsr_editor_restore_resources($ef_post,$historical,array(7));
    ef_assert(!is_wp_error($restored_resources) && $restored_resources[0]['extract_code']==='old' && !isset($restored_resources[0]['source_token']),'legacy revision restores existing resource without source helper');
    $historical[0]['url']='https://example.test/restored';
    $restored_resources=zsr_editor_restore_resources($ef_post,$historical,array(7));
    ef_assert(!is_wp_error($restored_resources) && $restored_resources[0]['url']==='https://example.test/restored' && !isset($restored_resources[0]['source_token']),'legacy revision restores a new resource without category helper');
    $ef_meta['posts_zibpay']['pay_type']='no';
    ef_assert(is_wp_error(zsr_validate_editor_patch($ef_post,array('ffqttg'=>array('resources'=>$resources)))),'legacy paid resource edits still require payment mode');
    $ef_meta['posts_zibpay']['pay_type']='2';
} else {
$resources=zsr_editor_values($ef_post)['ffqttg']['resources'];
$resources[0]['source_token']='invalid-token';
ef_assert(is_wp_error(zsr_validate_editor_patch($ef_post,array('ffqttg'=>array('resources'=>$resources)))),'forged source token is rejected');
$resources=zsr_editor_values($ef_post)['ffqttg']['resources'];
$resources[]=$resources[0];
ef_assert(is_wp_error(zsr_validate_editor_patch($ef_post,array('ffqttg'=>array('resources'=>$resources)))),'duplicate source token is rejected');
$ef_meta[ZIBLL_FFQTTG_META_KEY]=array(array('url'=>'magnet:?xt=urn:btih:abc','extract_code'=>'','unzip_code'=>'','visibility'=>'public'));
$resources=zsr_editor_values($ef_post)['ffqttg']['resources'];
$ef_category_rule=array('mode'=>'force','visibility'=>'logged');
$resource_patch=zsr_validate_editor_patch($ef_post,array('ffqttg'=>array('resources'=>$resources)));
ef_assert(!is_wp_error($resource_patch) && $resource_patch['ffqttg']['resources'][0]['visibility']==='public','unchanged forced resource preserves source permission while applying category rule');
ef_assert(zsr_apply_editor_metadata(101,$resource_patch)===true && !isset($ef_meta[ZIBLL_FFQTTG_META_KEY][0]['source_token']),'resource token is not persisted');
$historical=array(array('url'=>'https://example.test/restored','extract_code'=>'','unzip_code'=>'','visibility'=>'public','source_token'=>'expired'));
$restored_resources=zsr_editor_restore_resources($ef_post,$historical,array(7));
ef_assert(!is_wp_error($restored_resources) && $restored_resources[0]['visibility']==='logged' && empty($restored_resources[0]['source_token']),'restored new resource follows current forced rule and drops historical token');
$current_resources=zsr_editor_values($ef_post)['ffqttg']['resources'];
$restored_resources=zsr_editor_restore_resources($ef_post,$current_resources,array(7));
ef_assert(!is_wp_error($restored_resources) && $restored_resources[0]['visibility']==='public' && $restored_resources[0]['source_token']===$current_resources[0]['source_token'],'restored existing resource uses current source token and source permission');
$ef_meta[ZIBLL_FFQTTG_META_KEY][0]['visibility']='payshow';
$current_resources[0]['visibility']='public';
ef_assert(is_wp_error(zsr_editor_restore_resources($ef_post,$current_resources,array(7))),'restoring resource cannot overwrite currently protected source permission');
$ef_category_rule=null;
}
ef_assert(!is_wp_error(zsr_validate_editor_patch($ef_post,array('waifu'=>array('_wr_waifu_id'=>9)))),'existing character association can be selected');
ef_assert(is_wp_error(zsr_validate_editor_patch($ef_post,array('waifu'=>array('_wr_waifu_id'=>999)))),'invalid character association is rejected');
ef_assert(zsr_apply_editor_metadata(101,array('giraffe'=>array('_page_watermark_enabled'=>'1')) )===true && $ef_meta['_page_watermark_enabled']==='on','watermark switch uses native plugin storage');
$unchanged=zsr_validate_editor_patch($ef_post,array('core'=>array('post_content'=>$ef_post->post_content)));
ef_assert($unchanged['core']['post_content']===$ef_post->post_content,'unchanged block markup is preserved');
$sanitized=zsr_validate_editor_patch($ef_post,array('core'=>array('post_content'=>'<script>x()</script><p>Safe</p>')));
ef_assert(strpos($sanitized['core']['post_content'],'<script')===false,'changed untrusted content is sanitized');
ef_assert(zsr_editor_core_patch($ef_post,array('core'=>array('post_password'=>'')))===array('ID'=>101),'blank password keeps original');
ef_assert(zsr_editor_core_patch($ef_post,array('core'=>array('clear_password'=>true)))['post_password']==='','explicit password clear is honored');
fwrite(STDOUT,"editor fields tests passed\n");
