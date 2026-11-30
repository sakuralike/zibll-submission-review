(function ($) {
  'use strict';

  function t(text) { return (window.zsrManagerI18n || {})[text] || text; }
  function format(text) {
    var args = Array.prototype.slice.call(arguments, 1), next = 0;
    return t(text).replace(/%(?:(\d+)\$)?[sd]/g, function (match, index) { return String(args[index ? Number(index) - 1 : next++]); });
  }
  var operations = {save: t('保存修改'), approve: t('通过审核'), reject: t('驳回'), return: t('退回'), publish: t('立即发布'), schedule: t('定时发布'), unpublish: t('下架为待审核'), trash: t('移入回收站'), restore: t('还原为草稿'), draft: t('转为草稿'), private: t('设为私密')};
  var states = {draft: t('草稿'), pending: t('待审核'), publish: t('已发布'), future: t('定时发布'), private: t('私密'), trash: t('回收站')};
  function copy(value) { return value === undefined ? undefined : JSON.parse(JSON.stringify(value)); }
  function equal(a, b) { return JSON.stringify(a) === JSON.stringify(b); }
  function notice(box, message, bad) { box.text(message).toggleClass('c-red', !!bad).attr('role', bad ? 'alert' : 'status'); }
  function request(box, operation, payload, postId) {
    return $.ajax({
      url: box.attr('data-url'), method: 'POST', dataType: 'json',
      data: {action: 'zsr_article_manager', _wpnonce: box.attr('data-nonce'), post_id: postId || box.attr('data-post-id') || '', operation: operation, payload: JSON.stringify(payload || {})}
    }).then(function (result) {
      if (!result || !result.success) return $.Deferred().reject({responseJSON: result}).promise();
      return result.data;
    });
  }
  function errorText(error) {
    var data = error && error.responseJSON && error.responseJSON.data;
    return (data && (data.message || data.msg)) || t('操作未完成，请检查连接后重试。');
  }
  function resultNotice(box, result) {
    var warnings = (result.warnings || []).map(function (item) { return typeof item === 'string' ? item : item.message || ''; }).filter(Boolean);
    Object.keys(result.notifications || {}).forEach(function (channel) {
      var status = result.notifications[channel].status;
      if (status === 'failed' || status === 'skipped') warnings.push(format('%s通知未发送，操作已保存，请勿重复提交', channel === 'msg' ? t('站内信') : t('邮件')));
    });
    notice(box, (result.message || t('操作已完成。')) + (warnings.length ? ' ' + warnings.join(t('；')) : ''), warnings.length > 0);
  }
  function optionsOf(field) {
    var options = field.options || {};
    return Object.keys(options).map(function (key) {
      var option = options[key];
      if (option && typeof option === 'object') return {id: option.id !== undefined ? option.id : key, text: option.text || option.label || option.name || key};
      return {id: key, text: String(option)};
    });
  }

  $(function () {
    $('.zsr-manager-list').each(function () {
      var box = $(this), feedback = box.find('.zsr-manager-feedback');
      box.find('.zsr-select-page').on('change', function () { box.find('.zsr-select-post').prop('checked', this.checked); });
      box.find('.zsr-bulk-method').on('change', function () { box.find('.zsr-bulk-fields').prop('hidden', this.value !== 'save'); });
      box.find('.zsr-bulk-submit').on('click', function () {
        var button = $(this), method = box.find('.zsr-bulk-method').val();
        var items = box.find('.zsr-select-post:checked').map(function () { return {id: this.value, version: $(this).attr('data-version')}; }).get();
        if (!items.length) { notice(feedback, t('请先勾选文章。'), true); return; }
        var patch = {};
        if (method === 'save') {
          box.find('[data-bulk-field]').each(function () {
            if (this.value === '') return;
            patch.core = patch.core || {};
            patch.core[$(this).attr('data-bulk-field')] = this.value;
          });
          box.find('[data-bulk-taxonomy]').each(function () {
            if (!this.value.trim()) return;
            patch.taxonomies = patch.taxonomies || {};
            patch.taxonomies[$(this).attr('data-bulk-taxonomy')] = this.value.split(/[,\s，]+/).filter(Boolean).map(Number);
          });
          if (!Object.keys(patch).length) { notice(feedback, t('请选择要修改的字段。'), true); return; }
        }
        if (!window.confirm(format('确定对 %1$d 篇文章执行“%2$s”？', items.length, operations[method] || method))) return;
        button.prop('disabled', true);
        notice(feedback, t('正在逐篇处理…'));
        request(box, 'bulk', {items: items, method: method, patch: patch, message: box.find('.zsr-bulk-message').val()}).done(function (result) {
          var success = 0;
          result.results.forEach(function (item) {
            var row = box.find('.zsr-article-row[data-post-id="' + item.post_id + '"]');
            if (item.ok) resultNotice(row.find('.zsr-row-result'), item);
            else notice(row.find('.zsr-row-result'), item.message || t('未完成'), true);
            if (item.ok) {
              success++;
              row.find('.zsr-select-post').prop('checked', false).attr('data-version', item.version);
              row.find('.zsr-status').text(states[item.status] || item.status);
            }
          });
          notice(feedback, format('已完成 %1$d 篇，未完成 %2$d 篇。刷新列表可查看最新计数。', success, result.results.length - success), success !== result.results.length);
        }).fail(function (error) { notice(feedback, errorText(error), true); }).always(function () { button.prop('disabled', false); });
      });
    });

    var box = $('#zsr-editor');
    if (!box.length) return;
    var feedback = $('#zsr-editor-feedback'), form = $('#zsr-editor-form'), fieldsBox = $('#zsr-editor-fields');
    var current = null, controls = {}, baselineContent = '', dirty = false, busy = false, loaded = false, lockLost = false, suppressChanges = false;
    var mediaCallback = null, mediaPage = 1, mediaBusy = false;
    var contentArea = $('#zsr_article_content');
    var dialog = document.getElementById('zsr-media-dialog');
    function content() {
      var editor = window.tinymce && window.tinymce.get('zsr_article_content');
      return editor && !editor.isHidden() ? editor.getContent() : contentArea.val();
    }
    function setContent(value) {
      contentArea.val(value || '');
      var editor = window.tinymce && window.tinymce.get('zsr_article_content');
      if (editor) {
        editor.setContent(value || '');
        if (/<!--\s+wp:/.test(value || '') && window.switchEditors) window.switchEditors.go('zsr_article_content', 'html');
      }
      baselineContent = value || '';
    }
    function changed() {
      if (!loaded || suppressChanges) return;
      dirty = true;
      $('#zsr-autosave-state').text(t('有未保存的修改'));
    }
    function writing(active) {
      busy = active;
      var readonly = active || lockLost || (current && current.post.status === 'trash');
      form.find('input,select,textarea,button').prop('disabled', readonly);
      $('#zsr-status-actions button').prop('disabled', active || lockLost);
      var editor = window.tinymce && window.tinymce.get('zsr_article_content');
      if (editor && editor.initialized) editor.setMode(readonly ? 'readonly' : 'design');
    }
    contentArea.on('input', changed);
    $(document).on('tinymce-editor-init', function (event, editor) {
      if (editor.id === 'zsr_article_content') editor.on('change input undo redo', changed);
    });
    function buildControl(field, value, path, section) {
      var initial = copy(value), type = field.type || 'text', input, reader, id = 'zsr-field-' + path.replace(/[^a-zA-Z0-9_-]/g, '-');
      var hasOptions = field.options && typeof field.options === 'object' && Object.keys(field.options).length > 0;
      var labelText = $('<div>').html(field.title || field.subtitle || field.label || field.id).text().trim() || field.id;
      var wrapper = $('<div>', {'class': 'zsr-edit-field', 'data-field-path': path});
      var label = $('<label>', {'for': id}).text(labelText).appendTo(wrapper);
      if (type === 'hidden') {
        wrapper.prop('hidden', true);
        return {element: wrapper, read: function () { return copy(initial); }};
      }
      if (field.readonly || type === 'readonly') {
        $('<div>', {'class': 'muted-2-color'}).text(value === undefined || value === '' ? t('未设置') : (typeof value === 'boolean' ? (value ? t('是') : t('否')) : typeof value === 'object' ? JSON.stringify(value) : String(value))).appendTo(wrapper);
        return {element: wrapper, read: function () { return copy(initial); }};
      }
      if (type === 'group' || type === 'repeater') {
        var list = $('<div>', {'class': 'zsr-edit-repeater'}).appendTo(wrapper), rows = [];
        label.removeAttr('for');
        function row(item) {
          var old = item && typeof item === 'object' ? copy(item) : {};
          var details = $('<details>', {'class': 'zsr-detail-group zsr-detail-nested', open: true}).appendTo(list);
          $('<summary>').text(labelText + ' ' + (rows.length + 1)).appendTo(details);
          var inner = $('<div>', {'class': 'zsr-detail-group-body'}).appendTo(details), children = {};
          (field.fields || []).forEach(function (child) {
            if (!child.id) return;
            children[child.id] = buildControl(child, old[child.id], path + '-' + rows.length + '-' + child.id, section);
            inner.append(children[child.id].element);
          });
          var entry = {read: function () {
            var result = copy(old);
            Object.keys(children).forEach(function (key) { var next = children[key].read(); if (next !== undefined) result[key] = next; });
            return result;
          }};
          var buttons = $('<div>', {'class': 'zsr-editor-actions'}).appendTo(inner);
          $('<button>', {type: 'button', 'class': 'but radius'}).text(t('上移')).appendTo(buttons).on('click', function () {
            var index = rows.indexOf(entry); if (index > 0) { var other = rows[index - 1]; rows[index - 1] = entry; rows[index] = other; details.prev().before(details); changed(); }
          });
          $('<button>', {type: 'button', 'class': 'but c-red radius'}).text(t('删除此项')).appendTo(buttons).on('click', function () {
            rows.splice(rows.indexOf(entry), 1); details.remove(); changed();
          });
          rows.push(entry);
        }
        (Array.isArray(value) ? value : []).forEach(row);
        $('<button>', {type: 'button', 'class': 'but c-blue radius'}).text(format('添加%s', labelText)).appendTo(wrapper).on('click', function () { row({}); changed(); });
        reader = function () { return rows.map(function (item) { return item.read(); }); };
      } else if (type === 'fieldset' || type === 'link') {
        var sub = {}, previous = value && typeof value === 'object' ? copy(value) : {};
        label.removeAttr('for');
        var children = type === 'link' ? [{id: 'url', title: t('链接地址'), type: 'text'}, {id: 'text', title: t('链接文字'), type: 'text'}, {id: 'target', title: t('打开方式'), type: 'select', options: {'': t('当前窗口'), '_blank': t('新窗口')}}] : field.fields || [];
        children.forEach(function (child) { if (!child.id) return; sub[child.id] = buildControl(child, previous[child.id], path + '-' + child.id, section); wrapper.append(sub[child.id].element); });
        reader = function () { var result = copy(previous); Object.keys(sub).forEach(function (key) { var next = sub[key].read(); if (next !== undefined) result[key] = next; }); return result; };
      } else if (type === 'switcher' || (type === 'checkbox' && !hasOptions)) {
        input = $('<input>', {type: 'checkbox', id: id}).prop('checked', value === true || value === 1 || value === '1' || value === 'on').appendTo(wrapper);
        reader = function () { return input.prop('checked'); };
      } else if (hasOptions || type === 'select' || type === 'radio' || type === 'checkbox' || type === 'image_select' || type === 'button_set') {
        var multiple = !!field.multiple || type === 'checkbox' || section === 'taxonomies';
        input = $('<select>', {id: id, 'class': 'form-control'}).prop('multiple', multiple).appendTo(wrapper);
        if (!multiple) $('<option>', {value: ''}).text(t('请选择')).appendTo(input);
        optionsOf(field).forEach(function (option) { $('<option>', {value: option.id}).text(option.text).appendTo(input); });
        var selected = multiple ? (Array.isArray(value) ? value.map(String) : []) : String(value === undefined || value === null ? '' : value);
        (Array.isArray(selected) ? selected : [selected]).forEach(function (val) { if (val && !input.find('option').filter(function () { return this.value === val; }).length) $('<option>', {value: val}).text(val).appendTo(input); });
        input.val(selected);
        reader = function () { return multiple ? input.val() || [] : input.val(); };
      } else {
        var multiline = ['textarea', 'wp_editor', 'code_editor'].indexOf(type) >= 0 || /details|extra_hide|description/.test(field.id);
        input = multiline ? $('<textarea>', {rows: 4}) : $('<input>', {type: ['number', 'spinner', 'attachment'].indexOf(type) >= 0 ? 'number' : type === 'password' ? 'password' : type === 'datetime' ? 'datetime-local' : 'text'});
        input.attr({id: id, 'class': 'form-control'}).val(value === undefined || value === null ? '' : typeof value === 'object' ? JSON.stringify(value) : String(value)).appendTo(wrapper);
        if (input.attr('type') === 'number') input.attr('step', type === 'attachment' ? '1' : 'any');
        if (type === 'datetime') input.val(String(value || '').replace(' ', 'T').slice(0, 16));
        reader = function () { return input.val(); };
        if (type === 'upload' || type === 'media' || type === 'gallery' || type === 'attachment' || field.id === '_thumbnail_id') {
          $('<button>', {type: 'button', 'class': 'but radius c-blue'}).text(t('选择媒体')).appendTo(wrapper).on('click', function () {
            openMedia(function (attachment) {
              input.val(type === 'gallery' ? (input.val() ? input.val() + ',' : '') + attachment.id : type === 'attachment' || field.id === '_thumbnail_id' ? attachment.id : attachment.url).trigger('input');
            });
          });
        }
      }
      if (input) {
        input.on('input change', changed);
        if (field.presets) input.on('change', function () {
          var preset = field.presets[input.val()] || {};
          Object.keys(preset).forEach(function (key) {
            var control = controls[section] && controls[section][key];
            if (control && control.write) control.write(preset[key]);
          });
          changed();
        });
      }
      if (section === 'taxonomies' || (section === 'core' && field.id === 'post_author')) {
        var tools = $('<div>', {'class': 'zsr-field-tools'}).appendTo(wrapper);
        var search = $('<input>', {type: 'search', 'class': 'form-control', 'aria-label': format('搜索%s', labelText), placeholder: t('输入名称搜索')}).appendTo(tools);
        $('<button>', {type: 'button', 'class': 'but radius'}).text(t('搜索')).appendTo(tools).on('click', function () {
          request(box, 'lookup', {type: section === 'core' ? 'author' : field.id, search: search.val()}).done(function (data) {
            data.items.forEach(function (item) { if (!input.find('option').filter(function () { return this.value === String(item.id); }).length) $('<option>', {value: item.id}).text(item.text).appendTo(input); });
            notice(feedback, format('已找到 %d 个匹配项，请在下拉列表中选择。', data.items.length));
          }).fail(function (error) { notice(feedback, errorText(error), true); });
        });
        if (section === 'taxonomies' && ['category', 'post_tag', 'topics'].indexOf(field.id) >= 0) {
          [t('新增'), t('重命名选中项')].forEach(function (text, index) {
            $('<button>', {type: 'button', 'class': 'but radius'}).text(text).appendTo(tools).on('click', function () {
              var name = window.prompt(format('请输入%s名称', labelText)); if (!name || !name.trim()) return;
              var selected = input.val(), id = index ? (Array.isArray(selected) ? selected[0] : selected) : 0;
              if (index && !id) { notice(feedback, t('请先选择一个条目。'), true); return; }
              request(box, 'term', {taxonomy: field.id, id: id || 0, name: name}).done(function (result) {
                var option = input.find('option').filter(function () { return this.value === String(result.id); });
                if (!option.length) option = $('<option>', {value: result.id}).appendTo(input);
                option.text(result.text).prop('selected', true); changed(); notice(feedback, t('分类条目已保存。'));
              }).fail(function (error) { notice(feedback, errorText(error), true); });
            });
          });
        }
      }
      return {element: wrapper, read: reader, write: function (next) {
        if (!input) return;
        if (input.attr('type') === 'checkbox') input.prop('checked', next === true || next === 1 || next === '1' || next === 'on');
        else input.val(next === undefined || next === null ? '' : next);
      }};
    }
    function patch() {
      var result = {};
      Object.keys(controls).forEach(function (section) {
        Object.keys(controls[section]).forEach(function (key) {
          var control = controls[section][key], next = control.read();
          if (!equal(next, control.start)) {
            result[section] = result[section] || {};
            result[section][key] = next;
          }
        });
      });
      var body = content();
      if (body !== baselineContent) { result.core = result.core || {}; result.core.post_content = body; }
      return result;
    }
    function render(data) {
      suppressChanges = true; current = data; controls = {}; fieldsBox.empty();
      data.sections.forEach(function (section) {
        var details = $('<details>', {'class': 'zsr-detail-group'}).prop('open', section.id === 'core').appendTo(fieldsBox);
        $('<summary>').text(section.title).appendTo(details);
        var body = $('<div>', {'class': 'zsr-detail-group-body zsr-editor-grid'}).appendTo(details);
        controls[section.id] = {};
        if (section.error) $('<p>', {'class': 'c-red', role: 'alert'}).text(section.error).appendTo(body);
        (section.fields || []).forEach(function (field) {
          if (!field.id || (section.id === 'core' && field.id === 'post_content')) return;
          var control = buildControl(field, data.values[section.id] && data.values[section.id][field.id], section.id + '-' + field.id, section.id);
          control.start = copy(control.read()); controls[section.id][field.id] = control; body.append(control.element);
        });
      });
      setContent((data.values.core || {}).post_content);
      $('#zsr-editor-state').text(states[data.post.status] || data.post.status);
      $('#zsr-schedule-date').val((data.post.date || '').replace(' ', 'T').slice(0, 16));
      $('#zsr-status-actions').empty();
      (data.actions || []).forEach(function (method) {
        if (method === 'save') return;
        $('<button>', {type: 'button', 'class': 'but radius ' + (['unpublish', 'trash', 'reject'].indexOf(method) >= 0 ? 'c-red' : 'c-blue'), 'data-operation': method}).text(operations[method] || method).appendTo('#zsr-status-actions').on('click', function () { act(method); });
      });
      $('#zsr-save-article').prop('disabled', data.post.status === 'trash' || (data.actions || []).indexOf('save') < 0 || lockLost);
      $('#zsr-preview-article').prop('disabled', data.post.status === 'trash' || lockLost);
      form.find('input,select,textarea').prop('disabled', data.post.status === 'trash');
      $('#zsr-revision-list').empty();
      (data.revisions || []).forEach(function (revision) {
        var row = $('<div>', {'class': 'zsr-revision-row'}).appendTo('#zsr-revision-list');
        $('<span>').text((revision.date || '') + ' · ' + (revision.author || '') + (revision.autosave ? ' · ' + t('自动保存') : '')).appendTo(row);
        $('<button>', {type: 'button', 'class': 'but radius', disabled: data.post.status === 'trash'}).text(t('恢复此版本')).appendTo(row).on('click', function () {
          if (busy || !window.confirm(t('恢复此版本的内容和设置？当前发布状态保持不变。'))) return;
          writing(true);
          request(box, 'restore_revision', {revision_id: revision.id, version: current.version}).then(function (result) { dirty = false; return load().then(function () { resultNotice(feedback, result); }); }).fail(function (error) { notice(feedback, errorText(error), true); }).always(function () { writing(false); });
        });
      });
      dirty = false; loaded = true; suppressChanges = false;
    }
    function load() {
      return request(box, 'read').done(function (data) { render(data); notice(feedback, t('文章已读取。')); }).fail(function (error) { notice(feedback, errorText(error), true); });
    }
    function act(method) {
      if (busy || lockLost || !current) return;
      if (Object.keys(patch()).length) { notice(feedback, t('请先保存或撤销编辑内容，再执行状态操作。'), true); return; }
      if (!window.confirm(format('确定执行“%s”？', operations[method] || method))) return;
      writing(true);
      request(box, method, {version: current.version, message: $('#zsr-action-message').val(), date: $('#zsr-schedule-date').val().replace('T', ' ') + ':00'}).then(function (data) {
        return load().then(function () { resultNotice(feedback, data); });
      }).fail(function (error) { notice(feedback, errorText(error), true); }).always(function () { writing(false); });
    }
    form.on('submit', function (event) {
      event.preventDefault(); if (busy || lockLost || !current) return;
      var changes = patch(); if (!Object.keys(changes).length) { notice(feedback, t('没有需要保存的修改。')); return; }
      writing(true); notice(feedback, t('正在保存…'));
      request(box, 'save', {patch: changes, version: current.version}).then(function (data) {
        dirty = false; return load().then(function () { resultNotice(feedback, data); });
      }).fail(function (error) { notice(feedback, format('%s 未保存内容仍保留在当前页面。', errorText(error)), true); }).always(function () { writing(false); });
    });
    $('#zsr-preview-article').on('click', function () {
      if (busy || lockLost || !current) return;
      var preview = window.open('about:blank', '_blank');
      if (preview) preview.opener = null;
      busy = true;
      request(box, 'preview', {patch: patch(), version: current.version}).done(function (data) {
        if (preview) preview.location.href = data.url;
        else $('<a>', {href: data.url, target: '_blank', rel: 'noopener noreferrer'}).text(t('打开预览')).appendTo(feedback.empty());
      }).fail(function (error) { if (preview) preview.close(); notice(feedback, errorText(error), true); }).always(function () { busy = false; });
    });
    function mediaQuery(reset) {
      if (mediaBusy) return;
      if (reset) { mediaPage = 1; $('#zsr-media-grid').empty(); }
      mediaBusy = true; $('#zsr-media-feedback').text(t('读取媒体中…'));
      $.post(box.attr('data-url'), {action: 'zsr_article_media', mode: 'query', post_id: box.attr('data-post-id'), _wpnonce: box.attr('data-nonce'), query: {s: $('#zsr-media-search').val(), paged: mediaPage}}).done(function (result) {
        if (!result.success) { $('#zsr-media-feedback').text(errorText({responseJSON: result})); return; }
        result.data.forEach(function (attachment) {
          var button = $('<button>', {type: 'button', 'class': 'zsr-media-item'});
          if (attachment.type === 'image') $('<img>', {src: attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url, alt: '', loading: 'lazy'}).appendTo(button);
          $('<span>').text(attachment.title || attachment.filename || ('#' + attachment.id)).appendTo(button);
          button.appendTo('#zsr-media-grid').on('click', function () { dialog.close(); if (mediaCallback) mediaCallback(attachment); });
        });
        $('#zsr-media-next').prop('disabled', result.data.length < 40);
        $('#zsr-media-feedback').text(result.data.length ? '' : t('没有更多媒体。')); mediaPage++;
      }).fail(function (error) { $('#zsr-media-feedback').text(errorText(error)); }).always(function () { mediaBusy = false; });
    }
    function openMedia(callback) { mediaCallback = callback; if (dialog.showModal) dialog.showModal(); else dialog.setAttribute('open', ''); mediaQuery(true); }
    function insertMedia(attachment) {
      var escapedUrl = $('<div>').text(attachment.url).html().replace(/"/g, '&quot;');
      var html = attachment.type === 'image' ? '<img src="' + escapedUrl + '" alt="">' : '<a href="' + escapedUrl + '">' + $('<div>').text(attachment.title || attachment.filename || t('附件')).html() + '</a>';
      var editor = window.tinymce && window.tinymce.get('zsr_article_content');
      if (editor && !editor.isHidden()) editor.insertContent(html);
      else { var area = contentArea[0]; var begin = area.selectionStart || area.value.length; area.value = area.value.slice(0, begin) + html + area.value.slice(area.selectionEnd || begin); }
      changed();
    }
    $('#zsr-insert-media').on('click', function () { openMedia(insertMedia); });
    $('#zsr-media-search-button').on('click', function () { mediaQuery(true); });
    $('#zsr-media-next').on('click', function () { mediaQuery(false); });
    $('#zsr-upload-media').on('change', function () {
      if (!this.files.length) return;
      var data = new FormData();
      data.append('action', 'zsr_article_media'); data.append('mode', 'upload'); data.append('post_id', box.attr('data-post-id'));
      data.append('_wpnonce', box.attr('data-nonce')); data.append('async-upload', this.files[0]);
      var file = this; file.disabled = true; notice(feedback, t('正在上传附件…'));
      $.ajax({url: box.attr('data-url'), method: 'POST', data: data, processData: false, contentType: false, dataType: 'json'}).done(function (result) {
        if (result.success) { insertMedia(result.data); notice(feedback, t('附件已上传，保存文章后生效。')); }
        else notice(feedback, errorText({responseJSON: result}), true);
      }).fail(function (error) { notice(feedback, errorText(error), true); }).always(function () { file.disabled = false; file.value = ''; });
    });
    load().done(function () {
      if (current.post.status === 'trash') return;
      request(box, 'lock').fail(function (error) { lockLost = true; $('#zsr-save-article,#zsr-preview-article,#zsr-status-actions button').prop('disabled', true); notice(feedback, errorText(error), true); });
    });
    var autosaveTimer = setInterval(function () {
      if (!loaded || busy || lockLost || document.hidden || !dirty || current.post.status === 'trash') return;
      var changes = patch(); if (!Object.keys(changes).length) return;
      busy = true;
      request(box, 'autosave', {patch: changes, version: current.version}).done(function (result) {
        $('#zsr-autosave-state').text(format('已自动保存编辑快照 %s，尚未更新文章', result.saved_at || ''));
      }).fail(function (error) { notice(feedback, errorText(error), true); }).always(function () { busy = false; });
    }, 60000);
    var lockTimer = setInterval(function () {
      if (!loaded || lockLost || document.hidden || current.post.status === 'trash') return;
      request(box, 'lock').fail(function (error) { lockLost = true; $('#zsr-save-article,#zsr-preview-article,#zsr-status-actions button').prop('disabled', true); notice(feedback, errorText(error), true); });
    }, 45000);
    window.addEventListener('beforeunload', function (event) { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
    window.addEventListener('pagehide', function () { clearInterval(autosaveTimer); clearInterval(lockTimer); });
  });
})(jQuery);
