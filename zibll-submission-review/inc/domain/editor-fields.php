<?php

if (!defined('ABSPATH')) {
    exit;
}

function zsr_editor_field($id, $title, $type = 'text', $extra = array())
{
    return array_replace(array('id' => $id, 'title' => __($title, 'zib-sub-review'), 'type' => $type, 'options' => array()), $extra);
}

function zsr_editor_normalize_fields($fields)
{
    $result = array();
    foreach ((array) $fields as $field) {
        if (!is_array($field) || empty($field['id']) || !is_string($field['id'])
            || in_array($field['type'] ?? '', array('content', 'submessage', 'heading', 'notice', 'callback'), true)) {
            continue;
        }
        $label = trim(strip_tags((string) ($field['title'] ?? '')));
        if ($label === '') {
            $label = trim(strip_tags((string) ($field['subtitle'] ?? $field['label'] ?? $field['id'])));
        }
        $type = $field['type'] ?? 'text';
        $options = $field['options'] ?? array();
        if (is_string($options) && is_callable($options)) {
            $options = call_user_func($options);
        }
        $choices = array();
        foreach (is_array($options) ? $options : array() as $key => $value) {
            $choices[$key] = is_scalar($value) ? strip_tags((string) $value) : (string) $key;
        }
        $normalized = zsr_editor_field($field['id'], $label, $type, array('options' => $choices));
        foreach (array('default', 'min', 'max', 'step', 'multiple', 'readonly', 'library', 'dependency', 'lookup', 'max_items', 'boolean_value', 'group_title', 'protocols') as $key) {
            if (array_key_exists($key, $field)) {
                $normalized[$key] = $field[$key];
            }
        }
        if ($field['id'] === 'pay_cuont') {
            unset($normalized['default']);
        }
        if (!empty($field['fields'])) {
            $normalized['fields'] = zsr_editor_normalize_fields($field['fields']);
        }
        if ($type === 'link') {
            $normalized['type'] = 'fieldset';
            $normalized['fields'] = array(
                zsr_editor_field('url', '链接地址', 'url'),
                zsr_editor_field('text', '链接文字'),
                zsr_editor_field('target', '打开方式', 'select', array('options' => array('' => '当前页面', '_self' => '当前页面', '_blank' => '新窗口'))),
            );
        }
        if ($type === 'accordion') {
            $normalized['type'] = 'fieldset';
            $normalized['fields'] = array();
            foreach ((array) ($field['accordions'] ?? array()) as $accordion) {
                $normalized['fields'] = array_merge($normalized['fields'], zsr_editor_normalize_fields($accordion['fields'] ?? array()));
            }
        }
        if (($field['sanitize'] ?? null) === false && $type === 'textarea') {
            $normalized['html'] = true;
        }
        $result[] = $normalized;
    }
    return $result;
}

function zsr_editor_theme_schema()
{
    return array(
        zsr_editor_field('subtitle', '副标题'),
        zsr_editor_field('thumbnail_url', '外链特色图像', 'upload', array('library' => 'image')),
        zsr_editor_field('cover_image', '封面图', 'upload', array('library' => 'image')),
        zsr_editor_field('featured_slide', '特色幻灯片', 'gallery'),
        zsr_editor_field('featured_video', '特色视频', 'upload', array('library' => 'video')),
        zsr_editor_field('featured_video_title', '特色视频标题'),
        zsr_editor_field('featured_video_episode', '特色视频剧集', 'group', array('fields' => array(
            zsr_editor_field('title', '剧集标题'), zsr_editor_field('url', '视频地址', 'upload', array('library' => 'video')),
        ))),
        zsr_editor_field('show_layout', '显示布局', 'select', array('options' => array('' => '跟随主题', 'false' => '跟随主题', 'no_sidebar' => '无侧栏', 'sidebar_left' => '侧栏靠左', 'sidebar_right' => '侧栏靠右'))),
        zsr_editor_field('no_article-navs', '不显示目录树', 'switcher'),
        zsr_editor_field('article_maxheight_xz', '限制正文高度', 'switcher'),
        zsr_editor_field('views', '阅读量', 'number', array('min' => 0, 'step' => 1)),
        zsr_editor_field('like', '点赞数', 'number', array('min' => 0, 'step' => 1)),
        zsr_editor_field('title', 'SEO 标题'),
        zsr_editor_field('keywords', 'SEO 关键词'),
        zsr_editor_field('description', 'SEO 描述', 'textarea'),
    );
}

function zsr_editor_giraffe_schema()
{
    if (!function_exists('zib_autpro') && !function_exists('giraffepro_enabled')
        && !in_array('giraffepro/function.php', (array) get_option('active_plugins', array()), true)) {
        return array();
    }
    $fields = array(
        zsr_editor_field('_zibll_auth_enabled', '购买后自动认证', 'switcher'),
        zsr_editor_field('_zibll_auth_name', '认证名称'),
        zsr_editor_field('_zibll_auth_desc', '认证描述'),
        zsr_editor_field('footer_tabbar', '文章属性列表', 'group', array('fields' => array(zsr_editor_field('text', '属性文字')))),
    );
    $property_choices = array('' => '未设置');
    $settings = (array) get_option('zib_autpro', array());
    foreach ((array) ($settings['footer_tabbar'] ?? array()) as $property) {
        $text = $property['text'] ?? (($property['type'] ?? '') === 'yuanchuang' ? '原创' : (($property['type'] ?? '') === 'zhuanzai' ? '转载' : ''));
        if (is_string($text) && $text !== '') {
            $property_choices[$text] = $text;
        }
    }
    $fields[] = zsr_editor_field('article_property', '文章属性', 'select', array('options' => $property_choices));
    $style_choices = array('custom' => '自定义');
    $style_presets = array();
    $style_parameters = array('color1','color2','color3','use_three_colors','border_enabled','border_color','border_width','border_radius','vertical_spacing','horizontal_spacing','text_shadow','shine_intensity','upward_movement','gradient_animation','gradient_speed','font_size','font_size_unit');
    if (function_exists('get_prefix_style_categories')) {
        foreach ((array) get_prefix_style_categories() as $id => $style) {
            $style_choices['style_' . $id] = strip_tags((string) ($style['name'] ?? $id));
            $preset = array();
            foreach ((array) $style as $key => $value) {
                if (in_array($key, $style_parameters, true) && is_scalar($value)) {
                    $preset['_single_prefix_' . ($key === 'border_enabled' ? 'border' : $key)] = $value;
                }
            }
            $style_presets['style_' . $id] = $preset;
        }
    }
    $fields[] = zsr_editor_field('_single_prefix_style_id', '前缀样式', 'select', array('options' => $style_choices, 'presets' => $style_presets));
    $fields[] = zsr_editor_field('_single_prefix_text', '标题前缀文字');
    $fields[] = zsr_editor_field('_single_prefix_font_size_unit', '前缀字号单位', 'select', array('options' => array('px' => 'px', 'em' => 'em')));
    foreach (array('font_size' => array('前缀字号', 8, 30), 'gradient_speed' => array('渐变速度', 5, 30), 'vertical_spacing' => array('上下间距', 0, 1), 'horizontal_spacing' => array('左右间距', 0, 1), 'border_width' => array('边框宽度', 0, 3), 'border_radius' => array('边框圆角', 0, 10), 'text_shadow' => array('文字阴影浓度', 0, 0.5), 'shine_intensity' => array('扫光浓度', 0, 1), 'upward_movement' => array('上移距离', 0, 5)) as $id => $spec) {
        $fields[] = zsr_editor_field('_single_prefix_' . $id, $spec[0], 'number', array('min' => $spec[1], 'max' => $spec[2]));
    }
    foreach (array('color1' => '渐变起始色', 'color2' => '渐变结束色', 'color3' => '渐变中间色', 'border_color' => '边框颜色') as $id => $title) {
        $fields[] = zsr_editor_field('_single_prefix_' . $id, $title, 'color');
    }
    foreach (array('use_three_colors' => '三色渐变', 'gradient_animation' => '动态渐变', 'border' => '显示前缀边框') as $id => $title) {
        $fields[] = zsr_editor_field('_single_prefix_' . $id, $title, 'switcher');
    }
    $fonts = function_exists('get_available_frontend_fonts') ? get_available_frontend_fonts() : array('roboto'=>'Roboto','open-sans'=>'Open Sans','merriweather'=>'Merriweather','lato'=>'Lato','playfair-display'=>'Playfair Display','montserrat'=>'Montserrat','oswald'=>'Oswald','custom'=>'自定义');
    $fields[] = zsr_editor_field('_font_package', '字体包', 'select', array('options' => $fonts));
    $fields[] = zsr_editor_field('_custom_font_url', '字体文件地址', 'url');
    $fields[] = zsr_editor_field('_custom_font_family', '字体名称');
    $fields[] = zsr_editor_field('_custom_font_format', '字体格式', 'select', array('options' => array('truetype'=>'TTF','woff'=>'WOFF','woff2'=>'WOFF2','opentype'=>'OTF')));
    $fields[] = zsr_editor_field('_default_text', '字体预览文字');
    $fields[] = zsr_editor_field('_default_size', '字体大小', 'number', array('min'=>12,'max'=>72));
    $fields[] = zsr_editor_field('_default_color', '字体颜色', 'color');
    $fields[] = zsr_editor_field('_display_font_preview', '显示字体预览', 'switcher');
    $fields[] = zsr_editor_field('_font_attributes', '字体属性', 'group', array('max_items'=>10,'fields'=>array(
        zsr_editor_field('label', '名称'), zsr_editor_field('value', '值'),
        zsr_editor_field('icon', '图标', 'select', array('options'=>array('info-circle'=>'信息','check-circle'=>'验证','copyright'=>'版权','award'=>'奖项','creator'=>'创作者','money-bill'=>'商业','free'=>'免费','star'=>'星级'))),
    )));
    $fields[] = zsr_editor_field('_page_watermark_enabled', '启用文章水印', 'switcher', array('boolean_value'=>'on'));
    $fields[] = zsr_editor_field('_page_watermark_color', '文章水印颜色', 'color');
    for ($i=1; $i<=6; $i++) {
        $fields[] = zsr_editor_field('zib_badge_text_' . $i, '缩略图标签 ' . $i);
        $fields[] = zsr_editor_field('zib_badge_color_' . $i, '缩略图标签颜色 ' . $i, 'color');
    }
    $fields[] = zsr_editor_field('_zb_password_protected', '启用文章密码访问限制', 'switcher');
    return $fields;
}

function zsr_editor_schema($post)
{
    $author_options = array();
    foreach (array_unique(array((int) $post->post_author, get_current_user_id())) as $id) {
        $author = get_userdata($id);
        if ($author) { $author_options[$id] = $author->display_name . ' (#' . $id . ')'; }
    }
    $core = array(
        zsr_editor_field('post_title', '标题'),
        zsr_editor_field('post_content', '正文', 'editor'),
        zsr_editor_field('post_excerpt', '摘要', 'textarea'),
        zsr_editor_field('post_name', '文章别名'),
        zsr_editor_field('post_author', '作者', 'select', array('options'=>$author_options,'lookup'=>'users')),
        zsr_editor_field('post_date', '发布时间', 'datetime'),
        zsr_editor_field('comment_status', '评论', 'select', array('options'=>array('open'=>'开启','closed'=>'关闭'))),
        zsr_editor_field('ping_status', '引用', 'select', array('options'=>array('open'=>'开启','closed'=>'关闭'))),
        zsr_editor_field('post_password', '新文章密码（留空不修改）', 'password'),
        zsr_editor_field('clear_password', '清除文章密码', 'switcher'),
        zsr_editor_field('password_set', '已设置密码', 'switcher', array('readonly'=>true)),
        zsr_editor_field('_thumbnail_id', '特色图片', 'attachment', array('library'=>'image')),
        zsr_editor_field('post_format', '文章格式', 'select', array('options'=>get_post_format_strings())),
        zsr_editor_field('sticky', '置顶', 'switcher'),
    );
    $taxonomies = array();
    foreach (get_object_taxonomies('post', 'objects') as $name => $taxonomy) {
        if (empty($taxonomy->show_ui) || $name === 'post_format') { continue; }
        $options = array();
        $terms = get_terms(array('taxonomy'=>$name,'hide_empty'=>false,'number'=>200));
        if (!is_wp_error($terms)) {
            foreach ($terms as $term) { $options[$term->term_id] = $term->name; }
        }
        $selected = wp_get_object_terms($post->ID, $name);
        if (!is_wp_error($selected)) {
            foreach ($selected as $term) { $options[$term->term_id] = $term->name; }
        }
        $taxonomies[] = zsr_editor_field($name, $taxonomy->label, 'select', array('multiple'=>true,'options'=>$options,'lookup'=>'taxonomy:' . $name));
    }
    $theme = zsr_editor_theme_schema();
    if (class_exists('post_custom_filter') && is_callable(array('post_custom_filter','csf_fields'))) {
        $theme = array_merge($theme, zsr_editor_normalize_fields(post_custom_filter::csf_fields()));
    } elseif (function_exists('zib_get_custom_filter_args')) {
        foreach ((array) zib_get_custom_filter_args() as $filter) {
            $theme[] = zsr_editor_field($filter['key'], $filter['name'] ?: $filter['key'], 'select', array('multiple'=>true,'options'=>$filter['vals']));
        }
    }
    $pay = array();
    if (function_exists('zibpay_post_mate_csf_fields')) {
        $had_post = array_key_exists('post', $_GET);
        $old_post = $had_post ? $_GET['post'] : null;
        try {
            unset($_GET['post']);
            $sections=apply_filters('csf_posts_zibpay_sections',array(array('fields'=>zibpay_post_mate_csf_fields())),null);
            $seen=array();
            foreach((array)$sections as $section) {
                $fields=is_array($section)&&array_key_exists('fields',$section)?$section['fields']:array($section);
                foreach((array)$fields as $field) {
                    if(!is_array($field)||empty($field['id'])||isset($seen[$field['id']])){continue;}
                    $seen[$field['id']]=true;
                    $pay[]=$field;
                }
            }
        }
        finally { if ($had_post) { $_GET['post']=$old_post; } else { unset($_GET['post']); } }
    }
    $schema = array(
        array('id'=>'core','title'=>__('文章信息','zib-sub-review'),'fields'=>$core),
        array('id'=>'taxonomies','title'=>__('分类、标签与专题','zib-sub-review'),'fields'=>$taxonomies),
        array('id'=>'theme','title'=>__('子比文章设置','zib-sub-review'),'fields'=>$theme),
        array('id'=>'pay','title'=>__('付费功能','zib-sub-review'),'fields'=>zsr_editor_normalize_fields($pay)),
    );
    if (!$pay) { $schema[3]['error']=__('主题付费字段未加载，无法编辑此分组。','zib-sub-review'); }
    if (function_exists('zibll_ffqttg_normalize_resources')) {
        $settings = zibll_ffqttg_get_settings();
        $schema[] = array('id'=>'ffqttg','title'=>__('前台资源下载','zib-sub-review'),'fields'=>array(
            zsr_editor_field('resources','资源','group',array('max_items'=>(int)$settings['download_max_items'],'fields'=>array(
                zsr_editor_field('url','资源链接','url',array('protocols'=>array('http','https','magnet','ed2k'))),
                zsr_editor_field('extract_code','提取码'),zsr_editor_field('unzip_code','解压码'),
                zsr_editor_field('visibility','可见权限','select',array('options'=>zibll_ffqttg_visibility_options())),
                zsr_editor_field('source_token','资源标识','hidden'),
            ))),
        ));
    }
    if (class_exists('WR_Waifu') && is_callable(array('WR_Waifu','get_all_waifus'))) {
        $waifu_options = array(''=>'不关联');
        foreach ((array) WR_Waifu::get_all_waifus(array('status'=>1)) as $waifu) {
            if (is_object($waifu)) { $waifu_options[$waifu->id]=$waifu->name; }
        }
        $schema[] = array('id'=>'waifu','title'=>__('关联老婆','zib-sub-review'),'fields'=>array(zsr_editor_field('_wr_waifu_id','关联角色','select',array('options'=>$waifu_options))));
    }
    $giraffe = zsr_editor_giraffe_schema();
    if ($giraffe) { $schema[] = array('id'=>'giraffe','title'=>__('长颈鹿文章设置','zib-sub-review'),'fields'=>$giraffe); }
    return $schema;
}

function zsr_editor_filter_values($fields, $values)
{
    $result = array();
    foreach ($fields as $field) {
        $id=$field['id'];
        if (!array_key_exists($id, $values)) { continue; }
        $value=$values[$id];
        if (isset($field['fields']) && is_array($value)) {
            if (($field['type'] ?? '') === 'group') {
                $value=array_map(function($row) use($field){return zsr_editor_filter_values($field['fields'],is_array($row)?$row:array());},$value);
            } else { $value=zsr_editor_filter_values($field['fields'],$value); }
        }
        $result[$id]=$value;
    }
    return $result;
}

function zsr_editor_values($post)
{
    $result=array();
    foreach (zsr_editor_schema($post) as $section) {
        $id=$section['id'];
        $values=array();
        if ($id==='core') {
            foreach ($section['fields'] as $field) {
                $key=$field['id'];
                if (in_array($key,array('_thumbnail_id','post_format','sticky','post_password','clear_password','password_set'),true)) { continue; }
                $values[$key]=$post->$key ?? '';
            }
            $values['_thumbnail_id']=(int)get_post_thumbnail_id($post->ID);
            $values['post_format']=get_post_format($post->ID) ?: 'standard';
            $values['sticky']=is_sticky($post->ID);
            $values['post_password']='';
            $values['clear_password']=false;
            $values['password_set']=!empty($post->post_password);
        } elseif ($id==='taxonomies') {
            foreach ($section['fields'] as $field) {
                $terms=wp_get_object_terms($post->ID,$field['id'],array('fields'=>'ids'));
                $values[$field['id']]=is_wp_error($terms)?array():array_map('intval',$terms);
            }
        } elseif ($id==='pay') {
            $values=get_post_meta($post->ID,'posts_zibpay',true);
            $values=is_array($values)?$values:array();
            if (!empty($values['pay_download']) && !is_array($values['pay_download']) && function_exists('zibpay_get_post_down_array')) { $values['pay_download']=zibpay_get_post_down_array($values); }
        } elseif ($id==='ffqttg') {
            $resources=get_post_meta($post->ID,ZIBLL_FFQTTG_META_KEY,true);
            $resources=is_array($resources)?$resources:array();
            foreach ($resources as $index=>&$resource) {
                if (is_array($resource) && function_exists('zibll_ffqttg_resource_source_token')) { $resource['source_token']=zibll_ffqttg_resource_source_token($post->ID,$index,$resource); }
            }
            unset($resource);
            $values['resources']=$resources;
        } else {
            $aggregate=get_post_meta($post->ID,'zib_other_data',true);
            $aggregate=is_array($aggregate)?$aggregate:array();
            foreach ($section['fields'] as $field) {
                $key=$field['id'];
                if ($id==='theme' && array_key_exists($key,$aggregate)) {
                    $values[$key]=function_exists('zib_get_post_meta')?zib_get_post_meta($post->ID,$key,true):$aggregate[$key];
                } elseif (metadata_exists('post',$post->ID,$key)) { $values[$key]=get_post_meta($post->ID,$key,true); }
            }
        }
        $result[$id]=zsr_editor_filter_values($section['fields'],$values);
    }
    return $result;
}

function zsr_editor_invalid($path, $message = '')
{
    return new WP_Error('invalid_editor_field', $path . '：' . ($message ?: __('字段值无效。','zib-sub-review')));
}

function zsr_editor_sanitize_field($field, $value, $path, $old = null)
{
    $type=$field['type'] ?? 'text';
    if (is_object($value) || is_resource($value)) { return zsr_editor_invalid($path); }
    if (!is_array($value) && $value===$old) { return $value; }
    if ($type==='group') {
        if (!is_array($value) || count($value)>($field['max_items'] ?? 200)) { return zsr_editor_invalid($path); }
        $result=array();
        foreach (array_values($value) as $index=>$row) {
            if (!is_array($row)) { return zsr_editor_invalid($path); }
            $clean=zsr_editor_sanitize_fields($field['fields'] ?? array(),$row,$path . '.' . $index,is_array($old) && isset($old[$index]) && is_array($old[$index])?$old[$index]:array());
            if (is_wp_error($clean)) { return $clean; }
            $result[]=$clean;
        }
        return $result;
    }
    if ($type==='fieldset') {
        if (!is_array($value)) { return zsr_editor_invalid($path); }
        return zsr_editor_sanitize_fields($field['fields'] ?? array(),$value,$path,is_array($old)?$old:array());
    }
    if (!empty($field['multiple']) || ($type==='checkbox' && !empty($field['options']))) {
        if (!is_array($value) || count($value)>500) { return zsr_editor_invalid($path); }
        $single=$field;unset($single['multiple']);$single['type']='select';
        $result=array();
        foreach ($value as $item) { $clean=zsr_editor_sanitize_field($single,$item,$path);if(is_wp_error($clean)){return $clean;}$result[]=$clean; }
        return array_values(array_unique($result));
    }
    if (is_array($value) && $type!=='gallery') { return zsr_editor_invalid($path); }
    if ($type==='switcher' || ($type==='checkbox' && empty($field['options']))) {
        if (!in_array($value,array(true,false,1,0,'1','0','','on','off'),true)) { return zsr_editor_invalid($path); }
        return in_array($value,array(true,1,'1','on'),true) ? '1' : '0';
    }
    if (in_array($type,array('number','spinner','slider','attachment'),true)) {
        if ($value==='' || $value===null) { return ''; }
        if (!is_scalar($value) || !is_numeric($value) || !is_finite((float)$value)) { return zsr_editor_invalid($path); }
        $number=(float)$value;
        if ((isset($field['min']) && $number<(float)$field['min']) || (isset($field['max']) && $number>(float)$field['max'])) { return zsr_editor_invalid($path); }
        if (($type==='attachment' || ($field['step'] ?? null)===1) && floor($number)!==$number) { return zsr_editor_invalid($path); }
        return $type==='attachment' ? (int)$number : (string)$value;
    }
    if ($type==='gallery') {
        $ids=is_array($value)?$value:preg_split('/\s*,\s*/',(string)$value,-1,PREG_SPLIT_NO_EMPTY);
        $result=array();
        foreach($ids as $id) { if(!is_scalar($id)||!ctype_digit((string)$id)||(int)$id<1){return zsr_editor_invalid($path);} $attachment=get_post((int)$id);if(!$attachment||$attachment->post_type!=='attachment'||strpos($attachment->post_mime_type,'image/')!==0){return zsr_editor_invalid($path);} $result[]=(int)$id; }
        return implode(',',array_unique($result));
    }
    if (in_array($type,array('select','radio','button_set','image_select','palette'),true) && empty($field['lookup'])) {
        if ($value==='' || $value===null) { return ''; }
        if (!array_key_exists((string)$value,$field['options'] ?? array())) { return zsr_editor_invalid($path); }
        return (string)$value;
    }
    if (in_array($type,array('url','upload'),true)) {
        if ($value==='' || $value===false || $value===null) { return ''; }
        if (!is_string($value)) { return zsr_editor_invalid($path); }
        $protocols=$field['protocols'] ?? array('http','https');
        $url=esc_url_raw(trim($value),$protocols);
        if (!$url || !preg_match('/^(https?:\/\/|magnet:\?\S+$|ed2k:\/\/\S+$)/i',$url)) { return zsr_editor_invalid($path); }
        $scheme=strtolower((string)wp_parse_url($url,PHP_URL_SCHEME));
        if(!in_array($scheme,$protocols,true) || (in_array($scheme,array('http','https'),true) && !wp_parse_url($url,PHP_URL_HOST))) { return zsr_editor_invalid($path); }
        return $url;
    }
    if ($type==='datetime') {
        if (!is_string($value)) { return zsr_editor_invalid($path); }
        $value=str_replace('T',' ',$value);
        if (strlen($value)===16) { $value.=':00'; }
        $date=DateTime::createFromFormat('!Y-m-d H:i:s',$value);
        if(!$date || $date->format('Y-m-d H:i:s')!==$value) { return zsr_editor_invalid($path); }
        return $value;
    }
    if ($type==='color') {
        $value=trim((string)$value);
        if ($value==='' || preg_match('/^#[a-f0-9]{3}(?:[a-f0-9]{3})?(?:[a-f0-9]{2})?$/i',$value) || in_array(strtolower($value),array('red','green','blue','white','black','transparent'),true)
            || preg_match('/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}(?:\s*,\s*(?:0|1|0?\.\d+))?\s*\)$/i',$value)) { return $value; }
        return zsr_editor_invalid($path);
    }
    if ($type==='password') { return strlen((string)$value)<=255 ? (string)$value : zsr_editor_invalid($path); }
    if ($type==='editor' || !empty($field['html'])) {
        return current_user_can('unfiltered_html') ? (string)$value : wp_kses_post((string)$value);
    }
    return $type==='textarea' ? sanitize_textarea_field((string)$value) : sanitize_text_field((string)$value);
}

function zsr_editor_sanitize_fields($fields, $patch, $path, $old)
{
    $allowed=array_column($fields,null,'id');
    $result=array();
    foreach($patch as $key=>$value) {
        if(!is_string($key)||!isset($allowed[$key])||!empty($allowed[$key]['readonly'])) { return zsr_editor_invalid($path . '.' . $key,__('字段不允许修改。','zib-sub-review')); }
        $clean=zsr_editor_sanitize_field($allowed[$key],$value,$path . '.' . $key,array_key_exists($key,$old)?$old[$key]:null);
        if(is_wp_error($clean)){return $clean;}
        $result[$key]=$clean;
    }
    return $result;
}

function zsr_validate_editor_patch($post, $patch)
{
    if (!is_object($post) || empty($post->ID) || $post->post_type!=='post' || !is_array($patch)) { return zsr_editor_invalid('post'); }
    $schema=array_column(zsr_editor_schema($post),null,'id');
    $old=zsr_editor_values($post);
    $result=array();
    foreach($patch as $section=>$fields) {
        if(!isset($schema[$section])||!is_array($fields)||!empty($schema[$section]['error'])) {return zsr_editor_invalid((string)$section);}
        $clean=zsr_editor_sanitize_fields($schema[$section]['fields'],$fields,$section,$old[$section] ?? array());
        if(is_wp_error($clean)){return $clean;}
        $result[$section]=$clean;
    }
    foreach($result['taxonomies'] ?? array() as $taxonomy=>$ids) {
        foreach($ids as $id) { if(!ctype_digit((string)$id)||!term_exists((int)$id,$taxonomy)){return zsr_editor_invalid('taxonomies.' . $taxonomy);} }
        $result['taxonomies'][$taxonomy]=array_map('intval',$ids);
    }
    if(isset($result['core']['post_author']) && (!ctype_digit((string)$result['core']['post_author']) || !get_userdata((int)$result['core']['post_author']))) {return zsr_editor_invalid('core.post_author');}
    if(!empty($result['core']['_thumbnail_id'])) {
        $attachment=get_post((int)$result['core']['_thumbnail_id']);
        if(!$attachment||$attachment->post_type!=='attachment'||strpos($attachment->post_mime_type,'image/')!==0) {return zsr_editor_invalid('core._thumbnail_id');}
    }
    foreach(array('points_price','vip_1_points','vip_2_points','pay_price','pay_original_price','vip_1_price','vip_2_price','download_limit_over_price') as $key) {
        if(isset($result['pay'][$key]) && $result['pay'][$key]!=='' && (!is_numeric($result['pay'][$key]) || (float)$result['pay'][$key]<0)) {return zsr_editor_invalid('pay.' . $key);}
    }
    if(isset($result['core']['post_name'])) { $result['core']['post_name']=sanitize_title($result['core']['post_name']); }
    if(isset($result['ffqttg']['resources'])) {
        foreach($result['ffqttg']['resources'] as $resource) {
            if(!empty($resource['source_token']) && !preg_match('/^[a-f0-9]{64}$/',$resource['source_token'])){return zsr_editor_invalid('ffqttg.resources.source_token');}
        }
        $resources=zibll_ffqttg_normalize_resources($result['ffqttg']['resources']);
        if(is_wp_error($resources)){return $resources;}
        $categories=$result['taxonomies']['category'] ?? wp_get_post_categories($post->ID);
        $rule=function_exists('zibll_ffqttg_resolve_category_rule')?zibll_ffqttg_resolve_category_rule($categories):null;
        if($rule && $rule['mode']==='force') {
            $sources=array();
            foreach($old['ffqttg']['resources'] ?? array() as $source){$sources[$source['source_token']]=$source;}
            foreach($resources as &$resource) {
                $source=$sources[$resource['source_token'] ?? ''] ?? null;
                if($source && !in_array($source['visibility'],array('reply','payshow'),true) && $resource['visibility']===$source['visibility']){$resource['visibility']=$rule['visibility'];}
            }
            unset($resource);
        }
        if(function_exists('zibll_ffqttg_apply_category_rule')){$resources=zibll_ffqttg_apply_category_rule($resources,$categories,$post->ID);}
        if(is_wp_error($resources)){return $resources;}
        $result['ffqttg']['resources']=$resources;
    }
    if(isset($result['pay']) || isset($result['ffqttg']['resources'])) {
        $resources=$result['ffqttg']['resources'] ?? ($old['ffqttg']['resources'] ?? array());
        $pay=array_replace(is_array(get_post_meta($post->ID,'posts_zibpay',true))?get_post_meta($post->ID,'posts_zibpay',true):array(),$result['pay'] ?? array());
        foreach($resources as $resource) {if(($resource['visibility'] ?? '')==='payshow' && (empty($pay['pay_type']) || $pay['pay_type']==='no')){return zsr_editor_invalid('ffqttg.resources',__('付费可见资源需要启用文章付费模式。','zib-sub-review'));}}
    }
    return $result;
}

function zsr_editor_core_patch($post, $patch)
{
    $result=array('ID'=>(int)$post->ID);
    foreach($patch['core'] ?? array() as $key=>$value) {
        if(in_array($key,array('_thumbnail_id','post_format','sticky','clear_password','password_set'),true)) {continue;}
        if($key==='post_password' && $value===''){continue;}
        if(in_array($key,array('post_title','post_content','post_excerpt','post_name','post_author','post_date','comment_status','ping_status','post_password'),true)) {$result[$key]=$value;}
    }
    if(in_array($patch['core']['clear_password'] ?? false,array(true,1,'1'),true)) {$result['post_password']='';}
    return $result;
}

function zsr_editor_restore_resources($post, $resources, $categories)
{
    if(!function_exists('zibll_ffqttg_normalize_resources') || !is_array($resources)){return zsr_editor_invalid('ffqttg.resources');}
    $current=get_post_meta($post->ID,ZIBLL_FFQTTG_META_KEY,true);
    $current=is_array($current)?$current:array();
    $rule=function_exists('zibll_ffqttg_resolve_category_rule')?zibll_ffqttg_resolve_category_rule($categories):null;
    $used=array();
    foreach($resources as &$resource) {
        if(!is_array($resource)){return zsr_editor_invalid('ffqttg.resources');}
        unset($resource['source_token']);
        $source=null;
        foreach($current as $index=>$candidate) {
            if(!isset($used[$index]) && is_array($candidate) && !empty($candidate['url']) && $candidate['url']===($resource['url'] ?? null)) {
                if(function_exists('zibll_ffqttg_resource_source_token')){$resource['source_token']=zibll_ffqttg_resource_source_token($post->ID,$index,$candidate);}
                $source=$candidate;
                $used[$index]=true;
                break;
            }
        }
        if($rule && $rule['mode']==='force' && !in_array($source['visibility'] ?? '',array('reply','payshow'),true)){$resource['visibility']=$rule['visibility'];}
    }
    unset($resource);
    $resources=zibll_ffqttg_normalize_resources($resources);
    return is_wp_error($resources) || !function_exists('zibll_ffqttg_apply_category_rule') ? $resources : zibll_ffqttg_apply_category_rule($resources,$categories,$post->ID);
}

function zsr_editor_same_value($a, $b)
{
    if(is_array($a)||is_array($b)){return $a===$b;}
    return (string)$a===(string)$b;
}

function zsr_editor_write_meta($post_id, $key, $value, $theme = false)
{
    if($theme && function_exists('zib_update_post_meta')) {
        $aggregate_keys=function_exists('zib_get_option_meta_keys')?(array)zib_get_option_meta_keys('post_meta'):array();
        if(in_array($key,$aggregate_keys,true)) {
            $aggregate=get_post_meta($post_id,'zib_other_data',true);
            $aggregate=is_array($aggregate)?$aggregate:array();
            $aggregate[$key]=$value;
            update_post_meta($post_id,'zib_other_data',wp_slash($aggregate));
            if(function_exists('wp_cache_delete')) { wp_cache_delete('post_meta_' . $post_id,'zib_option_meta_data'); }
        } else {
            zib_update_post_meta($post_id,$key,wp_slash($value));
        }
        $actual=zib_get_post_meta($post_id,$key,true);
    } else {
        update_post_meta($post_id,$key,wp_slash($value));
        $actual=get_post_meta($post_id,$key,true);
    }
    return zsr_editor_same_value($actual,$value) ? true : new WP_Error('editor_meta_failed',__('文章属性保存失败。','zib-sub-review'));
}

function zsr_editor_merge_fields($fields, $old, $patch)
{
    $result=is_array($old)?$old:array();
    $definitions=array_column($fields,null,'id');
    foreach($patch as $key=>$value) {
        $field=$definitions[$key] ?? array();
        if(($field['type'] ?? '')==='group' && is_array($value)) {
            $rows=array();
            $previous_rows=isset($result[$key]) && is_array($result[$key])?array_values($result[$key]):array();
            $used=array();
            foreach(array_values($value) as $index=>$row) {
                $match=null;
                $identity=false;
                foreach(array('link','url','key') as $identity_key) {
                    if(!isset($row[$identity_key]) || !is_scalar($row[$identity_key]) || $row[$identity_key]===''){continue;}
                    $identity=true;
                    $candidates=array();
                    foreach($previous_rows as $previous_index=>$previous_row) {
                        if(!isset($used[$previous_index]) && is_array($previous_row) && ($previous_row[$identity_key] ?? null)===$row[$identity_key]){$candidates[]=$previous_index;}
                    }
                    if(count($candidates)===1){$match=$candidates[0];break;}
                    if(in_array($index,$candidates,true)){$match=$index;break;}
                }
                if(!$identity && isset($previous_rows[$index]) && !isset($used[$index])){$match=$index;}
                $previous=$match!==null && is_array($previous_rows[$match])?$previous_rows[$match]:array();
                if($match!==null){$used[$match]=true;}
                $rows[]=zsr_editor_merge_fields($field['fields'] ?? array(),$previous,$row);
            }
            $result[$key]=$rows;
        } elseif(($field['type'] ?? '')==='fieldset' && is_array($value)) {
            $result[$key]=zsr_editor_merge_fields($field['fields'] ?? array(),$result[$key] ?? array(),$value);
        } else {$result[$key]=$value;}
    }
    return $result;
}

function zsr_apply_editor_metadata($post_id, $patch)
{
    foreach($patch['taxonomies'] ?? array() as $taxonomy=>$ids) {
        $written=wp_set_object_terms($post_id,array_map('intval',$ids),$taxonomy,false);
        if(is_wp_error($written)){return $written;}
        $actual=wp_get_object_terms($post_id,$taxonomy,array('fields'=>'ids'));
        if(is_wp_error($actual)){return $actual;}
        $actual=array_map('intval',$actual);sort($actual);$expected=array_map('intval',$ids);sort($expected);
        if($actual!==$expected){return new WP_Error('editor_terms_failed',__('分类信息保存失败。','zib-sub-review'));}
    }
    foreach(array('theme','giraffe','waifu') as $section) {
        foreach($patch[$section] ?? array() as $key=>$value) {
            if($key==='_page_watermark_enabled'){$value=in_array($value,array(true,1,'1','on'),true)?'on':'';}
            $written=zsr_editor_write_meta($post_id,$key,$value,$section==='theme');
            if(is_wp_error($written)){return $written;}
        }
    }
    if(isset($patch['pay'])) {
        $old=get_post_meta($post_id,'posts_zibpay',true);$old=is_array($old)?$old:array();
        $schemas=array_column(zsr_editor_schema(get_post($post_id)),null,'id');
        $value=zsr_editor_merge_fields($schemas['pay']['fields'] ?? array(),$old,$patch['pay']);
        $written=zsr_editor_write_meta($post_id,'posts_zibpay',$value);
        if(is_wp_error($written)){return $written;}
    }
    if(isset($patch['ffqttg']['resources'])) {
        $resources=$patch['ffqttg']['resources'];
        foreach($resources as &$resource){unset($resource['source_token']);}unset($resource);
        $written=zsr_editor_write_meta($post_id,ZIBLL_FFQTTG_META_KEY,$resources);
        if(is_wp_error($written)){return $written;}
    }
    if(isset($patch['core']['_thumbnail_id'])) {
        $written=zsr_editor_write_meta($post_id,'_thumbnail_id',(int)$patch['core']['_thumbnail_id']);
        if(is_wp_error($written)){return $written;}
    }
    if(isset($patch['core']['post_format'])) {
        $format=$patch['core']['post_format']==='standard'?'':$patch['core']['post_format'];
        $written=set_post_format($post_id,$format);
        if(is_wp_error($written)|| (get_post_format($post_id) ?: '')!==$format){return new WP_Error('editor_format_failed',__('文章格式保存失败。','zib-sub-review'));}
    }
    if(isset($patch['core']['sticky'])) {
        $sticky=in_array($patch['core']['sticky'],array(true,1,'1'),true);
        if($sticky){stick_post($post_id);}else{unstick_post($post_id);}
        if(is_sticky($post_id)!==$sticky){return new WP_Error('editor_sticky_failed',__('置顶设置保存失败。','zib-sub-review'));}
    }
    return true;
}
