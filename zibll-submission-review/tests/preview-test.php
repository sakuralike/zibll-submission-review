<?php

if (PHP_SAPI !== 'cli') { exit(1); }

require_once __DIR__ . '/i18n-helpers.php';
define('ABSPATH', __DIR__ . '/');
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

class PvDenied extends RuntimeException
{
    public $status;
    public function __construct($status) { $this->status=$status; parent::__construct('preview denied'); }
}
class PvRender extends RuntimeException {}
class WP_Error {}

$pv_checks=0;
$pv_hooks=array();
function pv_assert($condition,$message) { $GLOBALS['pv_checks']++;if(!$condition){fwrite(STDERR,"FAIL: $message\n");exit(1);} }
function pv_callback_key($callback) { return is_string($callback)?$callback:spl_object_hash($callback); }
function add_filter($hook,$callback,$priority=10,$accepted_args=1)
{
    $GLOBALS['pv_hooks'][$hook][$priority][pv_callback_key($callback)]=array($callback,$accepted_args);
}
function add_action($hook,$callback,$priority=10,$accepted_args=1) { add_filter($hook,$callback,$priority,$accepted_args); }
function remove_filter($hook,$callback,$priority=10) { unset($GLOBALS['pv_hooks'][$hook][$priority][pv_callback_key($callback)]); }
function remove_action($hook,$callback,$priority=10) { remove_filter($hook,$callback,$priority); }
function apply_filters($hook,$value,...$args)
{
    $priorities=$GLOBALS['pv_hooks'][$hook]??array();ksort($priorities);
    foreach($priorities as $callbacks){
        foreach($callbacks as $entry){$value=call_user_func_array($entry[0],array_slice(array_merge(array($value),$args),0,$entry[1]));}
    }
    return $value;
}
function get_metadata_raw($type,$id,$key='',$single=false)
{
    $check=apply_filters('get_'.$type.'_metadata',null,$id,$key,$single,$type);
    if($check!==null){return $single&&is_array($check)?$check[0]:$check;}
    $metadata=$GLOBALS['pv_storage'][$id]??array();
    if($key===''){return $metadata;}
    if(!isset($metadata[$key])){return null;}
    $values=array_map('unserialize',$metadata[$key]);
    return $single?$values[0]:$values;
}
function get_metadata($type,$id,$key='',$single=false)
{
    $value=get_metadata_raw($type,$id,$key,$single);
    return $value===null?($single?'':array()):$value;
}
function get_post_meta($id,$key='',$single=false) { return get_metadata('post',$id,$key,$single); }
function update_post_meta($id,$key,$value)
{
    $check=apply_filters('update_post_metadata',null,$id,$key,$value,'');
    if($check!==null){return (bool)$check;}
    $GLOBALS['pv_storage'][$id][$key]=array(serialize($value));$GLOBALS['pv_writes'][]=array('update',$id,$key);return true;
}
function add_post_meta($id,$key,$value,$unique=false)
{
    $check=apply_filters('add_post_metadata',null,$id,$key,$value,$unique);
    if($check!==null){return $check;}
    $GLOBALS['pv_storage'][$id][$key][]=serialize($value);$GLOBALS['pv_writes'][]=array('add',$id,$key);return 1;
}
function delete_post_meta($id,$key,$value='')
{
    $check=apply_filters('delete_post_metadata',null,$id,$key,$value,false);
    if($check!==null){return (bool)$check;}
    unset($GLOBALS['pv_storage'][$id][$key]);$GLOBALS['pv_writes'][]=array('delete',$id,$key);return true;
}
function get_term($id,$taxonomy) { $term=$GLOBALS['pv_term_catalog'][$id]??null;return $term&&$term->taxonomy===$taxonomy?clone $term:null; }
function get_term_by($field,$value,$taxonomy)
{
    foreach($GLOBALS['pv_term_catalog'] as $term){if($term->taxonomy===$taxonomy&&$term->$field===$value){return clone $term;}}
    return false;
}
function get_the_terms($id,$taxonomy)
{
    $terms=array_map(function($term_id)use($taxonomy){return get_term($term_id,$taxonomy);},$GLOBALS['pv_relationships'][$id][$taxonomy]??array());
    return apply_filters('get_the_terms',$terms?:false,$id,$taxonomy);
}
function wp_get_object_terms($ids,$taxonomies,$args=array())
{
    $ids=array_map('intval',(array)$ids);$taxonomies=(array)$taxonomies;$args=array_replace(array('fields'=>'all'),$args);$result=array();
    foreach($ids as $id){
        foreach($taxonomies as $taxonomy){
            foreach($GLOBALS['pv_relationships'][$id][$taxonomy]??array() as $term_id){
                $term=get_term($term_id,$taxonomy);
                if($args['fields']==='ids'){$result[]=$term->term_id;}
                elseif($args['fields']==='slugs'){$result[]=$term->slug;}
                elseif($args['fields']==='names'){$result[]=$term->name;}
                elseif($args['fields']==='tt_ids'){$result[]=$term->term_taxonomy_id;}
                elseif($args['fields']==='id=>parent'){$result[$term->term_id]=$term->parent;}
                else{if($args['fields']==='all_with_object_id'){$term->object_id=$id;}$result[]=$term;}
            }
        }
    }
    return apply_filters('get_object_terms',$result,$ids,$taxonomies,$args);
}
function wp_get_post_categories($id) { return wp_get_object_terms($id,'category',array('fields'=>'ids')); }
function get_post_format($id)
{
    $slugs=wp_get_object_terms($id,'post_format',array('fields'=>'slugs'));
    return $slugs?str_replace('post-format-','',$slugs[0]):false;
}
function get_current_user_id() { return $GLOBALS['pv_user']; }
function zsr_manager_positive_id($value) { return (is_string($value)||is_int($value))&&preg_match('/^[1-9][0-9]*$/D',(string)$value)?(int)$value:0; }
function zsr_get_managed_post($id) { return $GLOBALS['pv_allowed']&&$id===101?clone $GLOBALS['pv_post']:false; }
function wp_get_post_revision($id) { return $id===201?clone $GLOBALS['pv_revision']:false; }
function wp_verify_nonce($nonce,$action) { return $nonce===$action.':valid'; }
function wp_die($message,$title='',$args=array()) { throw new PvDenied($args['response']??500); }
function nocache_headers() { $GLOBALS['pv_nocache']=true; }
function wp_cache_add_non_persistent_groups($groups) { $GLOBALS['pv_nonpersistent']=array_merge($GLOBALS['pv_nonpersistent'],$groups); }
function wp_cache_set($key,$value,$group) { $GLOBALS['pv_cache'][$group][$key]=$value;return true; }
function setup_postdata($post) {}
function status_header($status) { $GLOBALS['pv_status']=$status; }
function get_single_template() { throw new PvRender('render reached'); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function __return_false() { return false; }

function pv_reset()
{
    $GLOBALS['pv_hooks']=array();$GLOBALS['pv_writes']=array();$GLOBALS['pv_cache']=array();$GLOBALS['pv_nonpersistent']=array();
    $GLOBALS['pv_user']=12;$GLOBALS['pv_allowed']=true;$GLOBALS['pv_nocache']=false;$GLOBALS['pv_status']=null;
    $GLOBALS['pv_post']=(object)array('ID'=>101,'post_type'=>'post','post_status'=>'publish','post_title'=>'Live title','post_content'=>'Live content','post_author'=>99);
    $GLOBALS['pv_revision']=(object)array('ID'=>201,'post_parent'=>101,'post_type'=>'revision');
    $values=array(
        'core'=>array('post_title'=>'Preview title','post_content'=>'Preview content','post_status'=>'private','_thumbnail_id'=>55,'post_format'=>'video'),
        'theme'=>array('subtitle'=>'Preview subtitle','no_article-navs'=>false,'featured_video_episode'=>array(array('title'=>'First','url'=>'https://example.test/1.mp4'),array('title'=>'Second','url'=>'https://example.test/2.mp4'))),
        'pay'=>array('pay_price'=>'8','pay_download'=>array(array('link'=>'https://example.test/file','name'=>'Download'))),
        'ffqttg'=>array('resources'=>array(array('url'=>'magnet:?xt=abc','visibility'=>'logged'),array('url'=>'https://example.test/file2','visibility'=>'public'))),
        'waifu'=>array('_wr_waifu_id'=>0),
        'giraffe'=>array('_single_prefix_text'=>'Preview prefix'),
        'taxonomies'=>array('category'=>array(8),'post_tag'=>array()),
    );
    $GLOBALS['pv_storage']=array(
        101=>array('zib_other_data'=>array(serialize(array('subtitle'=>'Live subtitle','private_counter'=>73))),'posts_zibpay'=>array(serialize(array('pay_price'=>'5','unknown_runtime'=>'keep'))),'views'=>array(serialize('42')),'private'=>array(serialize('Private preserved')),'_wr_waifu_id'=>array(serialize('9'))),
        102=>array('zib_other_data'=>array(serialize(array('subtitle'=>'Other title'))),'views'=>array(serialize('15'))),
        201=>array('_zsr_editor_snapshot'=>array(serialize(array('user_id'=>12,'values'=>$values)))),
    );
    $GLOBALS['pv_term_catalog']=array(
        7=>(object)array('term_id'=>7,'taxonomy'=>'category','slug'=>'live-category','name'=>'Live category','term_taxonomy_id'=>700,'parent'=>0),
        8=>(object)array('term_id'=>8,'taxonomy'=>'category','slug'=>'preview-category','name'=>'Preview category','term_taxonomy_id'=>800,'parent'=>7),
        9=>(object)array('term_id'=>9,'taxonomy'=>'post_tag','slug'=>'live-tag','name'=>'Live tag','term_taxonomy_id'=>900,'parent'=>0),
        31=>(object)array('term_id'=>31,'taxonomy'=>'post_format','slug'=>'post-format-video','name'=>'Video','term_taxonomy_id'=>3100,'parent'=>0),
        32=>(object)array('term_id'=>32,'taxonomy'=>'post_format','slug'=>'post-format-image','name'=>'Image','term_taxonomy_id'=>3200,'parent'=>0),
    );
    $GLOBALS['pv_relationships']=array(101=>array('category'=>array(7),'post_tag'=>array(9),'post_format'=>array(32)),102=>array('category'=>array(7)));
    $GLOBALS['wp_query']=(object)array('query_vars'=>array());
    unset($GLOBALS['zsr_preview_context']);
    $_GET=array('zsr_preview'=>'101','revision'=>'201','_wpnonce'=>'zsr_preview_101_201:valid');
}

require_once dirname(__DIR__) . '/inc/frontend/preview.php';
pv_reset();
$before=$pv_storage;
try { zsr_preview_request(); } catch(PvRender $rendered) {}
pv_assert($pv_status===200 && $pv_nocache && defined('DONOTCACHEPAGE'),'authorized preview reaches render with no-cache response');
pv_assert($GLOBALS['post']->post_title==='Preview title' && $GLOBALS['post']->post_content==='Preview content' && $GLOBALS['post']->post_status==='publish','preview overlays editable content while retaining live status');
pv_assert($pv_post->post_title==='Live title' && $pv_storage===$before,'preparing preview does not mutate original post or database');
pv_assert(in_array('zib_option_meta_data',$pv_nonpersistent,true),'theme preview cache is request-local');
pv_assert($pv_cache['zib_option_meta_data']['post_meta_101']===array('subtitle'=>'Preview subtitle','private_counter'=>73,'no_article-navs'=>false,'featured_video_episode'=>$GLOBALS['zsr_preview_context']['values']['theme']['featured_video_episode']),'theme cache contains complete preview aggregate');

$aggregate=get_post_meta(101,'zib_other_data',true);
pv_assert(is_array($aggregate) && $aggregate['subtitle']==='Preview subtitle' && $aggregate['private_counter']===73,'single aggregate read returns full array and preserves unrelated data');
pv_assert(get_post_meta(101,'zib_other_data',false)===array($aggregate),'multi aggregate read returns one metadata row');
$pay=get_post_meta(101,'posts_zibpay',true);
pv_assert($pay['pay_price']==='8' && $pay['unknown_runtime']==='keep' && count($pay['pay_download'])===1,'payment preview keeps nested list and unedited runtime data');
pv_assert(get_post_meta(101,'posts_zibpay',false)===array($pay),'payment list wrapper matches metadata API');
$resources=$GLOBALS['zsr_preview_context']['values']['ffqttg']['resources'];
pv_assert(get_post_meta(101,'_zibll_ffqttg_download_resources',true)===$resources,'single resource read preserves all rows instead of unwrapping first resource');
pv_assert(get_post_meta(101,'_zibll_ffqttg_download_resources',false)===array($resources),'multi resource read contains full nested list in one metadata row');
pv_assert(count(get_post_meta(101,'featured_video_episode',true))===2,'theme list field preserves all episodes');
pv_assert(get_post_meta(101,'_thumbnail_id',true)===55 && get_post_meta(101,'_wr_waifu_id',true)===0,'preview preserves integer and explicit zero metadata');
pv_assert(get_post_meta(101,'no_article-navs',true)===false && get_post_meta(101,'no_article-navs',false)===array(false),'explicit false metadata is not mistaken for absent override');
pv_assert(get_post_meta(101,'_single_prefix_text',true)==='Preview prefix','plugin metadata uses preview values');
pv_assert(get_post_meta(101,'private',true)==='Private preserved' && get_post_meta(101,'missing',true)==='','unrelated and missing keys retain metadata semantics');
pv_assert(get_post_meta(102,'zib_other_data',true)===array('subtitle'=>'Other title'),'other post aggregate remains unchanged');
$GLOBALS['zsr_preview_context']['values']['ffqttg']['resources']=array();
pv_assert(get_post_meta(101,'_zibll_ffqttg_download_resources',true)===array() && get_post_meta(101,'_zibll_ffqttg_download_resources',false)===array(array()),'empty resource list has correct single and multi values');
pv_assert($pv_storage===$before,'all preview reads leave stored metadata unchanged');

pv_assert(array_column(get_the_terms(101,'category'),'term_id')===array(8),'theme category reads use preview selection');
pv_assert(wp_get_post_categories(101)===array(8),'FFQTTG object-term category reads use preview selection');
pv_assert(wp_get_object_terms(101,'category',array('fields'=>'names'))===array('Preview category'),'object term names preserve requested shape');
pv_assert(wp_get_object_terms(101,'category',array('fields'=>'slugs'))===array('preview-category'),'object term slugs preserve requested shape');
pv_assert(wp_get_object_terms(101,'category',array('fields'=>'tt_ids'))===array(800),'object term taxonomy IDs preserve requested shape');
pv_assert(wp_get_object_terms(101,'category',array('fields'=>'id=>parent'))===array(8=>7),'hierarchical parent map retains term IDs');
$objects=wp_get_object_terms(101,'category',array('fields'=>'all_with_object_id'));
pv_assert(count($objects)===1 && $objects[0]->term_id===8 && $objects[0]->object_id===101,'object-term rows identify preview post');
pv_assert(!isset($pv_term_catalog[8]->object_id),'preview object-term decoration does not mutate shared term');
pv_assert(get_the_terms(101,'post_tag')===array() && wp_get_object_terms(101,'post_tag',array('fields'=>'ids'))===array(),'cleared tags do not fall back to live tags');
pv_assert(get_post_format(101)==='video' && get_the_terms(101,'post_format')[0]->term_id===31,'both article format APIs use selected preview format');
$GLOBALS['zsr_preview_context']['values']['core']['post_format']='standard';
pv_assert(get_post_format(101)===false && get_the_terms(101,'post_format')===array(),'standard format clears stored format in preview');
pv_assert(wp_get_post_categories(102)===array(7) && get_the_terms(102,'category')[0]->term_id===7,'other article taxonomies are unchanged');
pv_assert(wp_get_object_terms(array(101,102),'category',array('fields'=>'ids'))===array(7,7),'multi-article queries retain original relationship semantics');
pv_assert(wp_get_object_terms(101,array('category','post_tag'),array('fields'=>'ids'))===array(7,9),'multi-taxonomy queries are not replaced by one preview taxonomy');

pv_assert(update_post_meta(101,'views','43')===false,'preview blocks view count update');
pv_assert(add_post_meta(101,'new_private','new')===false,'preview blocks new target metadata');
pv_assert(delete_post_meta(101,'private')===false,'preview blocks target metadata deletion');
pv_assert($pv_storage===$before && $pv_writes===array(),'view and plugin metadata remain unchanged after attempted writes');
pv_assert(update_post_meta(102,'views','16')===true && add_post_meta(102,'other_key','value')===1 && delete_post_meta(102,'other_key')===true,'unrelated post writes are not blocked');
pv_assert(get_post_meta(101,'views',true)==='42' && get_post_meta(102,'views',true)==='16','target count remains unchanged while unrelated count can update');
pv_assert(apply_filters('pre_wp_mail',null,array())===false && apply_filters('comments_open',true,101)===false,'preview disables email and new comments');

foreach(array('permission','author','parent','nonce') as $case){
    pv_reset();
    if($case==='permission'){$pv_allowed=false;}
    if($case==='author'){$pv_user=99;}
    if($case==='parent'){$pv_revision->post_parent=102;}
    if($case==='nonce'){$_GET['_wpnonce']=array('malformed');}
    try { zsr_preview_request();pv_assert(false,'invalid preview must fail'); }
    catch(PvDenied $denied){pv_assert($denied->status===403,'preview rejects invalid '.$case);}
    pv_assert(!isset($GLOBALS['zsr_preview_context']) && $pv_writes===array(),'rejected preview never installs overlays or writes data');
}

restore_error_handler();
fwrite(STDOUT,"preview tests passed ({$pv_checks} assertions)\n");
