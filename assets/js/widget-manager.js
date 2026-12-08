(function () {
  function showToast(message) {
    var toast = document.querySelector('.wm-toast');
    if (!toast) {
      toast = document.createElement('div');
      toast.className = 'wm-toast';
      toast.style.cssText = 'position:fixed;right:24px;top:20px;background:#008d83;color:#fff;padding:12px 16px;border-radius:5px;z-index:3000;font-weight:700';
      document.body.appendChild(toast);
    }
    toast.textContent = message;
    toast.style.opacity = '1';
    clearTimeout(toast._timer);
    toast._timer = setTimeout(function () { toast.style.opacity = '0'; }, 2400);
  }

  var widgetFormatterOptions = {
    indent_size: 4,
    preserve_newlines: false,
    max_preserve_newlines: 0,
    wrap_line_length: 120
  };
  function formatWidgetHtml(value) {
    if (typeof window.html_beautify !== 'function') return value;
    var protectedContent = [];
    value = value.replace(/<(script|style|pre|textarea)\b[^>]*>[\s\S]*?<\/\1\s*>/gi, function (block) {
      var marker = 'MJD_WIDGET_FORMAT_BLOCK_' + protectedContent.length + '__';
      protectedContent.push([marker, block]);
      return '\n' + marker + '\n';
    });
    value = value
      .replace(/([^\r\n])(?=<\/?[A-Za-z][^>]*>)/g, '$1\n')
      .replace(/>(?=\[widget=[A-Za-z0-9_-]+\])/gi, '>\n')
      .replace(/(\[widget=[A-Za-z0-9_-]+\])(?=\[widget=)/gi, '$1\n')
      .replace(/(\[widget=[A-Za-z0-9_-]+\])(?=<\/?[A-Za-z])/gi, '$1\n');
    value = window.html_beautify(value, widgetFormatterOptions);
    protectedContent.forEach(function (item) {
      value = value.replace(item[0], item[1]);
    });
    return value;
  }
  function formatWidgetSource(value, language) {
    value = String(value || '');
    if (!value.trim()) return value;
    if (language === 'html') value = formatWidgetHtml(value);
    else {
      var formatter = language === 'css' ? window.css_beautify : window.js_beautify;
      value = typeof formatter === 'function' ? formatter(value, widgetFormatterOptions) : value;
    }
    value = value.replace(/\r\n?/g, '\n').replace(/[ \t]+\n/g, '\n').replace(/\n[ \t]*\n+/g, '\n');
    return value;
  }

  function fallbackCopy(text) {
    if (!document.execCommand) return false;
    var input = document.createElement('textarea');
    input.value = text;
    input.setAttribute('readonly', '');
    input.style.position = 'fixed';
    input.style.opacity = '0';
    document.body.appendChild(input);
    input.select();
    var copied = document.execCommand('copy');
    input.remove();
    return copied;
  }

  function copyText(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      return navigator.clipboard.writeText(text).then(function () { return true; }).catch(function () {
        return fallbackCopy(text);
      });
    }
    return Promise.resolve(fallbackCopy(text));
  }

  function closeMenus(except) {
    document.querySelectorAll('.wm-action-menu.is-open').forEach(function (menu) {
      if (menu !== except) {
        menu.classList.remove('is-open');
        var toggle = document.querySelector('[data-menu-toggle="' + menu.getAttribute('data-menu') + '"]');
        if (toggle) {
          toggle.setAttribute('aria-expanded', 'false');
          toggle.classList.remove('is-open');
        }
        var row = menu.closest('tr');
        if (row) row.classList.remove('wm-menu-open');
      }
    });
  }

  document.addEventListener('click', function (event) {
    var target = event.target instanceof Element ? event.target : null;
    var toggle = target && target.closest('.wm-action-toggle');
    if (toggle) {
      var menu = document.querySelector('[data-menu="' + toggle.getAttribute('data-menu-toggle') + '"]');
      if (menu) {
        var wasOpen = menu.classList.contains('is-open');
        closeMenus();
        if (!wasOpen) {
          menu.classList.add('is-open');
          toggle.setAttribute('aria-expanded', 'true');
          toggle.classList.add('is-open');
          var row = menu.closest('tr');
          if (row) row.classList.add('wm-menu-open');
        }
      }
      return;
    }
    if (!target || !target.closest('.wm-action-menu')) closeMenus();
  });

  document.querySelectorAll('.wm-copy').forEach(function (button) {
    button.addEventListener('click', function () {
      var code = button.getAttribute('data-code') || '';
      copyText(code).then(function (copied) { showToast(copied ? 'Shortcode copied.' : 'Unable to copy shortcode.'); });
      closeMenus();
    });
  });

  var bulkButton = document.getElementById('wmApplyBulk');
  if (bulkButton) bulkButton.addEventListener('click', function () {
    var operation = document.getElementById('wmBulkOp').value;
    var ids = Array.prototype.map.call(document.querySelectorAll('.wm-row-check:checked'), function (item) { return item.value; });
    if (!operation || !ids.length) {
      showToast('Choose an action and select widgets.');
      return;
    }
    window.location.href = bulkButton.getAttribute('data-url') + '?action=bulk&op=' +
      encodeURIComponent(operation) + '&ids=' + encodeURIComponent(ids.join(',')) +
      '&token=' + encodeURIComponent(bulkButton.getAttribute('data-token'));
  });
  var selectAll = document.getElementById('wmSelectAll');
  if (selectAll) selectAll.addEventListener('change', function () {
    document.querySelectorAll('.wm-row-check').forEach(function (item) { item.checked = selectAll.checked; });
    updateBulkControls();
  });
  function updateBulkControls() {
    var controls = document.getElementById('wmBulkControls');
    if (!controls) return;
    var selected = document.querySelectorAll('.wm-row-check:checked').length > 0;
    controls.hidden = !selected;
    controls.setAttribute('aria-hidden', selected ? 'false' : 'true');
  }
  document.querySelectorAll('.wm-row-check').forEach(function (item) {
    item.addEventListener('change', function () {
      if (selectAll) selectAll.checked = document.querySelectorAll('.wm-row-check').length === document.querySelectorAll('.wm-row-check:checked').length;
      updateBulkControls();
    });
  });
  updateBulkControls();

  var filterForm = document.getElementById('wmFilterForm');
  if (filterForm) {
    var statusFilter = filterForm.querySelector('select[name="status"]');
    var dateField = filterForm.querySelector('select[name="date_field"]');
    var dateFromInput = document.getElementById('wmDateFrom');
    var dateToInput = document.getElementById('wmDateTo');
    var dateTrigger = document.getElementById('wmDateTrigger');
    var datePopover = document.getElementById('wmDatePopover');
    var dateLabel = document.getElementById('wmDateLabel');
    var calendars = document.getElementById('wmCalendars');
    var calendarMonths = document.getElementById('wmCalendarMonths');
    var monthCursor = new Date();
    monthCursor.setDate(1);
    function parseDate(value) {
      var match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
      if (!match) return null;
      var date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
      return date.getFullYear() === Number(match[1]) && date.getMonth() === Number(match[2]) - 1 && date.getDate() === Number(match[3]) ? date : null;
    }
    function isoDate(date) {
      return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0');
    }
    function dayStart(date) {
      return new Date(date.getFullYear(), date.getMonth(), date.getDate());
    }
    function formatDate(date) {
      return date.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
    }
    var selectedStart = parseDate(dateFromInput.value);
    var selectedEnd = parseDate(dateToInput.value);
    var committedStart = selectedStart;
    var committedEnd = selectedEnd;
    if (selectedStart) monthCursor = new Date(selectedStart.getFullYear(), selectedStart.getMonth(), 1);
    function updateDateLabel() {
      dateLabel.textContent = selectedStart ? formatDate(selectedStart) + ' - ' + formatDate(selectedEnd || selectedStart) : 'Date range';
    }
    function renderCalendar() {
      var monthNames = [];
      var calendarsMarkup = '';
      var weekdayNames = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];
      for (var monthOffset = 0; monthOffset < 2; monthOffset++) {
        var monthDate = new Date(monthCursor.getFullYear(), monthCursor.getMonth() + monthOffset, 1);
        monthNames.push(monthDate.toLocaleDateString(undefined, { month: 'short', year: 'numeric' }));
        var firstDay = new Date(monthDate.getFullYear(), monthDate.getMonth(), 1);
        var gridStart = new Date(firstDay.getFullYear(), firstDay.getMonth(), 1 - firstDay.getDay());
        calendarsMarkup += '<div class="wm-calendar"><div class="wm-calendar-grid">';
        weekdayNames.forEach(function (day) { calendarsMarkup += '<span>' + day + '</span>'; });
        for (var dayIndex = 0; dayIndex < 42; dayIndex++) {
          var day = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + dayIndex);
          var value = isoDate(day);
          var classes = [];
          if (day.getMonth() !== monthDate.getMonth()) classes.push('is-outside');
          if (selectedStart && value === isoDate(selectedStart)) classes.push('is-start');
          if (selectedEnd && value === isoDate(selectedEnd)) classes.push('is-end');
          if (selectedStart && selectedEnd && value > isoDate(selectedStart) && value < isoDate(selectedEnd)) classes.push('is-in-range');
          calendarsMarkup += '<button type="button" class="' + classes.join(' ') + '" data-calendar-date="' + value + '">' + day.getDate() + '</button>';
        }
        calendarsMarkup += '</div></div>';
      }
      calendarMonths.textContent = '';
      monthNames.forEach(function (monthName) {
        var monthLabel = document.createElement('span');
        monthLabel.textContent = monthName;
        calendarMonths.appendChild(monthLabel);
      });
      calendars.innerHTML = calendarsMarkup;
      document.querySelectorAll('[data-range-preset]').forEach(function (button) { button.classList.remove('is-selected'); });
    }
    function setRange(start, end, preset) {
      selectedStart = dayStart(start);
      selectedEnd = dayStart(end);
      monthCursor = new Date(selectedStart.getFullYear(), selectedStart.getMonth(), 1);
      renderCalendar();
      if (preset) {
        var selectedPreset = document.querySelector('[data-range-preset="' + preset + '"]');
        if (selectedPreset) selectedPreset.classList.add('is-selected');
      }
    }
    function closeDatePicker(restore) {
      datePopover.hidden = true;
      dateTrigger.setAttribute('aria-expanded', 'false');
      if (restore) {
        selectedStart = committedStart;
        selectedEnd = committedEnd;
        if (selectedStart) monthCursor = new Date(selectedStart.getFullYear(), selectedStart.getMonth(), 1);
        renderCalendar();
        updateDateLabel();
      }
    }
    updateDateLabel();
    renderCalendar();
    if (statusFilter) statusFilter.addEventListener('change', function () { filterForm.submit(); });
    if (dateField) dateField.addEventListener('change', function () { filterForm.submit(); });
    dateTrigger.addEventListener('click', function () {
      datePopover.hidden = !datePopover.hidden;
      dateTrigger.setAttribute('aria-expanded', datePopover.hidden ? 'false' : 'true');
    });
    document.addEventListener('click', function (event) {
      if (!datePopover.hidden && !event.target.closest('.wm-date-filter')) closeDatePicker(true);
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && !datePopover.hidden) closeDatePicker(true);
    });
    datePopover.addEventListener('click', function (event) {
      event.stopPropagation();
      var target = event.target instanceof Element ? event.target : null;
      var dayButton = target && target.closest('[data-calendar-date]');
      if (dayButton) {
        var clicked = parseDate(dayButton.getAttribute('data-calendar-date'));
        if (!selectedStart || selectedEnd) {
          selectedStart = clicked;
          selectedEnd = null;
        } else if (clicked < selectedStart) {
          selectedEnd = selectedStart;
          selectedStart = clicked;
        } else {
          selectedEnd = clicked;
        }
        renderCalendar();
        return;
      }
      var nav = target && target.closest('[data-calendar-nav]');
      if (nav) {
        monthCursor = new Date(monthCursor.getFullYear(), monthCursor.getMonth() + Number(nav.getAttribute('data-calendar-nav')), 1);
        renderCalendar();
        return;
      }
      var presetButton = target && target.closest('[data-range-preset]');
      if (presetButton) {
        var today = dayStart(new Date());
        var start;
        var end;
        switch (presetButton.getAttribute('data-range-preset')) {
          case 'today': start = today; end = today; break;
          case 'yesterday': start = new Date(today.getFullYear(), today.getMonth(), today.getDate() - 1); end = start; break;
          case 'last7': start = new Date(today.getFullYear(), today.getMonth(), today.getDate() - 6); end = today; break;
          case 'last30': start = new Date(today.getFullYear(), today.getMonth(), today.getDate() - 29); end = today; break;
          case 'thisMonth': start = new Date(today.getFullYear(), today.getMonth(), 1); end = today; break;
          case 'lastMonth': start = new Date(today.getFullYear(), today.getMonth() - 1, 1); end = new Date(today.getFullYear(), today.getMonth(), 0); break;
          case 'yearToDate': start = new Date(today.getFullYear(), 0, 1); end = today; break;
        }
        setRange(start, end, presetButton.getAttribute('data-range-preset'));
        return;
      }
      if (target && target.closest('#wmDateClear')) {
        selectedStart = null;
        selectedEnd = null;
        renderCalendar();
        updateDateLabel();
        return;
      }
      if (target && target.closest('#wmDateCancel')) {
        closeDatePicker(true);
        return;
      }
      if (target && target.closest('#wmDateApply')) {
        dateFromInput.value = selectedStart ? isoDate(selectedStart) : '';
        dateToInput.value = selectedEnd ? isoDate(selectedEnd) : (selectedStart ? isoDate(selectedStart) : '');
        committedStart = selectedStart;
        committedEnd = selectedEnd || selectedStart;
        updateDateLabel();
        closeDatePicker(false);
        filterForm.submit();
      }
    });
  }

  document.querySelectorAll('.wm-pagination').forEach(function (pagination) {
    var pageInput = pagination.querySelector('[data-page-value]');
    var pageSize = pagination.querySelector('[data-page-size]');
    if (pageSize) pageSize.addEventListener('change', function () {
      pageInput.value = '1';
      pagination.submit();
    });
    pagination.querySelectorAll('[data-page-step]').forEach(function (button) {
      button.addEventListener('click', function () {
        pageInput.value = String(Number(pageInput.value) + Number(button.getAttribute('data-page-step')));
        pagination.submit();
      });
    });
  });

  var previewModal = document.getElementById('wmPreviewModal');
  var previewSource = { html: '', css: '', javascript: '' };
  var previewKind = 'html';
  var previewRenderVersion = 0;
  function setPreviewSource(source) {
    previewSource = {
      html: formatWidgetSource(source.html || '', 'html'),
      css: formatWidgetSource(source.css || '', 'css'),
      javascript: formatWidgetSource(source.javascript || '', 'javascript')
    };
    previewKind = 'html';
    var code = document.getElementById('wmPreviewCode');
    if (code) code.textContent = source.html || '';
    document.querySelectorAll('[data-preview-tab]').forEach(function (tab) {
      tab.classList.toggle('active', tab.getAttribute('data-preview-tab') === previewKind);
    });
    updatePreviewGutter();
  }
  function updatePreviewGutter() {
    var gutter = document.getElementById('wmPreviewGutter');
    var code = document.getElementById('wmPreviewCode');
    if (!gutter || !code) return;
    var count = Math.max(1, code.textContent.split('\n').length);
    var lines = [];
    for (var i = 1; i <= count; i++) lines.push(i);
    gutter.textContent = lines.join('\n');
  }
  function renderWidgetOutput(source) {
    var frame = document.getElementById('wmPreviewFrame');
    if (!frame) return;
    var cssChunks = [];
    var jsChunks = [];
    function stripTag(value, tag) {
      return String(value || '').replace(new RegExp('^\\s*<' + tag + '[^>]*>|<' + '/' + tag + '\\s*>\\s*$', 'gi'), '');
    }
    function scriptContent(value) {
      var match = /^\s*<script\b[^>]*>([\s\S]*?)<\/script\s*>\s*$/i.exec(String(value || ''));
      return match ? match[1] : '';
    }
    function expandShortcodes(html, depth) {
      if (depth > 8) return Promise.resolve(html);
      var matches = [];
      var pattern = /\[widget=([^\]\r\n]+)\]/g;
      var match;
      while ((match = pattern.exec(String(html || ''))) !== null) {
        match[1] = match[1].trim();
        if (match[1]) matches.push(match);
      }
      if (!matches.length) return Promise.resolve(String(html || ''));
      var unique = {};
      matches.forEach(function (item) { unique[item[1]] = true; });
      return Promise.all(Object.keys(unique).map(function (name) {
        var sourceUrl = window.MJD_WIDGET_SOURCE_URL + '?name=' + encodeURIComponent(name) + '&_mjd_preview=' + Date.now();
        return fetch(sourceUrl, { headers: { 'Accept': 'application/json' } })
          .then(function (response) { return response.ok ? response.json() : null; })
          .then(function (nested) {
            if (!nested || !nested.ok) return '';
            var nestedCss = stripTag(nested.css, 'style');
            if (nestedCss.trim()) cssChunks.push(nestedCss);
            var nestedJs = scriptContent(nested.javascript);
            if (nestedJs.trim()) jsChunks.push(nestedJs);
            var nestedHtml = String(nested.html || '')
              .replace(/<head\b[^>]*>.*?<\/head\s*>/is, '')
              .replace(/<!doctype\b[^>]*>/i, '')
              .replace(/<\/?(?:html|head|body)\b[^>]*>/i, '');
            return expandShortcodes(nestedHtml, depth + 1).then(function (expanded) { return [name, expanded]; });
          }).catch(function () { return [name, '']; });
      })).then(function (resolved) {
        var replacements = {};
        resolved.forEach(function (item) { replacements[item[0]] = item[1]; });
        return String(html || '').replace(/\[widget=([^\]\r\n]+)\]/g, function (shortcode, name) {
          return replacements[name.trim()] || '';
        });
      });
    }
    var renderVersion = ++previewRenderVersion;
    var css = stripTag(source.css, 'style');
    var javascript = scriptContent(source.javascript);
    expandShortcodes(source.html || '', 0).then(function (html) {
      if (renderVersion !== previewRenderVersion) return;
      var allCss = css + (cssChunks.length ? '\n' + cssChunks.join('\n') : '');
      var allJs = javascript + (jsChunks.length ? '\n' + jsChunks.join('\n') : '');
      frame.srcdoc = '<!doctype html><html><head><meta charset="utf-8">' +
        '<meta name="viewport" content="width=device-width,initial-scale=1">' +
        '<style>body{font:14px Arial,sans-serif;margin:16px;color:#273542}img,video,iframe{max-width:100%}' +
        allCss + '</style></head><body>' + html +
        '<script>' + allJs + '</scr' + 'ipt></body></html>';
    });
  }
  function renderServerWidgetPreview(source) {
    var frame = document.getElementById('wmPreviewFrame');
    if (!frame || !window.MJD_WIDGET_PREVIEW_URL) return;
    // Give every request its own frame and form target. A native POST navigation
    // avoids stale srcdoc/fetch state when the same preview is opened repeatedly.
    var requestId = (renderServerWidgetPreview.requestId || 0) + 1;
    renderServerWidgetPreview.requestId = requestId;
    var freshFrame = frame.cloneNode(false);
    freshFrame.removeAttribute('src');
    freshFrame.removeAttribute('srcdoc');
    freshFrame.name = 'wmWidgetPreview_' + requestId;
    freshFrame.srcdoc = '<!doctype html><meta charset="utf-8"><p style="font:14px Arial;padding:16px">Rendering widget preview…</p>';
    frame.parentNode.replaceChild(freshFrame, frame);
    previewRenderVersion++;
    var form = document.createElement('form');
    form.method = 'post';
    form.action = window.MJD_WIDGET_PREVIEW_URL;
    form.target = freshFrame.name;
    form.style.display = 'none';
    var values = {
      widget_id: String(window.MJD_WIDGET_ID || ''),
      csrf_token: String(window.MJD_WIDGET_CSRF || ''),
      html_code: String(source.html || ''),
      css_code: String(source.css || ''),
      javascript_code: String(source.javascript || '')
    };
    Object.keys(values).forEach(function (key) {
      var input = document.createElement('input');
      input.type = 'hidden'; input.name = key; input.value = values[key];
      form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
    window.setTimeout(function () { form.remove(); }, 1000);
  }
  function openPreview(id, name) {
    if (!previewModal) return;
    previewModal.classList.add('is-open');
    previewModal.setAttribute('aria-hidden', 'false');
    var title = document.getElementById('wmPreviewTitle');
    if (title) title.textContent = name || '';
    var url = window.MJD_WIDGET_SOURCE_URL + (id ? '?id=' + encodeURIComponent(id) : '?name=' + encodeURIComponent(name || ''));
    fetch(url, { headers: { 'Accept': 'application/json' } })
      .then(function (response) {
        if (!response.ok) throw new Error('Unable to load widget source.');
        return response.json();
      })
      .then(function (source) {
        if (!source.ok) throw new Error(source.message || 'Unable to load widget source.');
        setPreviewSource(source);
        if (previewModal.classList.contains('wm-output-preview')) renderWidgetOutput(source);
      })
      .catch(function (error) { showToast(error.message); });
  }
  document.querySelectorAll('.wm-default-preview').forEach(function (button) {
    button.addEventListener('click', function () {
      openPreview(null, button.getAttribute('data-name'));
      closeMenus();
    });
  });
  var previewClose = document.getElementById('wmPreviewClose');
  if (previewClose) previewClose.addEventListener('click', function () {
    previewModal.classList.remove('is-open');
    previewModal.setAttribute('aria-hidden', 'true');
  });
  if (previewModal) previewModal.addEventListener('click', function (event) {
    if (event.target === previewModal) {
      previewModal.classList.remove('is-open');
      previewModal.setAttribute('aria-hidden', 'true');
    }
  });
  document.querySelectorAll('[data-preview-tab]').forEach(function (tab) {
    tab.addEventListener('click', function () {
      previewKind = tab.getAttribute('data-preview-tab');
      var code = document.getElementById('wmPreviewCode');
      if (code) code.textContent = previewSource[previewKind] || '';
      document.querySelectorAll('[data-preview-tab]').forEach(function (item) {
        item.classList.toggle('active', item === tab);
      });
      updatePreviewGutter();
    });
  });

  var customizeModal = document.getElementById('wmCustomizeModal');
  if (customizeModal) {
    var customizeSource = { html: '', css: '', javascript: '' };
    var customizeTab = 'html';
    var customizeName = '';
    var customizeEditor = document.getElementById('wmCustomizeEditor');
    var customizeGutter = document.getElementById('wmCustomizeGutter');
    var customizeCodeShell = document.getElementById('wmCustomizeCodeShell');
    var customizeTypeSelect = document.getElementById('wmCustomizeType');
    var customizeCodeMirror = window.CodeMirror ? window.CodeMirror.fromTextArea(customizeEditor, {
      lineNumbers: true,
      indentUnit: 4,
      tabSize: 4,
      mode: 'htmlmixed',
      lineWrapping: true
    }) : null;
    if (customizeCodeMirror) customizeCodeShell.classList.add('wm-customize-code-is-codemirror');
    else showToast('Code editor library unavailable; check your connection and reload to use the formatted editor.');
    function currentCustomizeCode() {
      return customizeCodeMirror ? customizeCodeMirror.getValue() : customizeEditor.value;
    }
    function setCustomizeCode(value) {
      if (customizeCodeMirror) {
        customizeCodeMirror.setValue(value || '');
        customizeCodeMirror.refresh();
      } else {
        customizeEditor.value = value || '';
      }
      updateCustomizeGutter();
    }
    function updateCustomizeGutter() {
      if (customizeCodeMirror) return;
      var count = Math.max(1, customizeEditor.value.split('\n').length);
      var lines = [];
      for (var i = 1; i <= count; i++) lines.push(i);
      customizeGutter.textContent = lines.join('\n');
    }
    function setCustomizeMode() {
      if (!customizeCodeMirror) return;
      customizeCodeMirror.setOption('mode', {
        html: 'htmlmixed',
        css: 'css',
        javascript: 'javascript'
      }[customizeTab]);
    }
    function closeCustomize() {
      customizeModal.classList.remove('is-open');
      customizeModal.setAttribute('aria-hidden', 'true');
    }
    function selectCustomizeTab(tabName) {
      customizeSource[customizeTab] = currentCustomizeCode();
      customizeTab = tabName;
      setCustomizeMode();
      setCustomizeCode(customizeSource[customizeTab] || '');
      document.querySelectorAll('[data-customize-tab]').forEach(function (tab) {
        tab.classList.toggle('active', tab.getAttribute('data-customize-tab') === customizeTab);
      });
      var notes = {
        html: 'The HTML box supports: HTML, CSS, Javascript and PHP. NOTE: you can not create php functions in the widget editor',
        css: "The CSS box doesn't need <style> tags. NOTE: this box also supports PHP",
        javascript: 'The Javascript box needs <script> tags wrapping the javascript code. NOTE: this box also supports PHP'
      };
      document.getElementById('wmCustomizeNote').textContent = notes[customizeTab];
      updateCustomizeGutter();
    }
    document.querySelectorAll('.wm-customize').forEach(function (button) {
      button.addEventListener('click', function () {
        customizeName = button.getAttribute('data-name') || '';
        document.getElementById('wmCustomizeName').value = customizeName;
        customizeTypeSelect.value = 'Widget (Default)';
        customizeModal.classList.add('is-open');
        customizeModal.setAttribute('aria-hidden', 'false');
        fetch(window.MJD_WIDGET_SOURCE_URL + '?name=' + encodeURIComponent(customizeName), {
          headers: { 'Accept': 'application/json' }
        }).then(function (response) {
          if (!response.ok) throw new Error('Unable to load default widget source.');
          return response.json();
        }).then(function (source) {
          if (!source.ok) throw new Error(source.message || 'Unable to load default widget source.');
          customizeSource = {
            html: formatWidgetSource(source.html, 'html'),
            css: formatWidgetSource(source.css, 'css'),
            javascript: formatWidgetSource(source.javascript, 'javascript')
          };
          if (source.widget_type === 'Advertisement / Banner') {
            customizeTypeSelect.value = source.widget_type;
          }
          customizeTab = 'html';
          setCustomizeMode();
          document.querySelectorAll('[data-customize-tab]').forEach(function (tab) {
            tab.classList.toggle('active', tab.getAttribute('data-customize-tab') === 'html');
          });
          setCustomizeCode(customizeSource.html);
        }).catch(function (error) { showToast(error.message); });
      });
    });
    document.querySelectorAll('[data-customize-tab]').forEach(function (tab) {
      tab.addEventListener('click', function () { selectCustomizeTab(tab.getAttribute('data-customize-tab')); });
    });
    if (customizeCodeMirror) customizeCodeMirror.on('change', updateCustomizeGutter);
    else {
      customizeEditor.addEventListener('input', updateCustomizeGutter);
      customizeEditor.addEventListener('scroll', function () { customizeGutter.scrollTop = customizeEditor.scrollTop; });
    }
    document.getElementById('wmCustomizeUndo').addEventListener('click', function () {
      if (customizeCodeMirror) {
        customizeCodeMirror.focus();
        customizeCodeMirror.execCommand('undo');
      } else {
        customizeEditor.focus();
        document.execCommand('undo');
      }
    });
    document.getElementById('wmCustomizeRedo').addEventListener('click', function () {
      if (customizeCodeMirror) {
        customizeCodeMirror.focus();
        customizeCodeMirror.execCommand('redo');
      } else {
        customizeEditor.focus();
        document.execCommand('redo');
      }
    });
    var customizeDarkTheme = false;
    document.getElementById('wmCustomizeTheme').addEventListener('click', function () {
      customizeDarkTheme = !customizeDarkTheme;
      if (customizeCodeMirror) customizeCodeMirror.setOption('theme', customizeDarkTheme ? 'mjd-dark' : 'default');
      customizeCodeShell.classList.toggle('wm-dark-theme', customizeDarkTheme);
      this.setAttribute('aria-label', customizeDarkTheme ? 'Switch to light mode' : 'Switch to dark mode');
      this.setAttribute('title', customizeDarkTheme ? 'Switch to light mode' : 'Switch to dark mode');
      this.innerHTML = '<i class="fa ' + (customizeDarkTheme ? 'fa-sun-o' : 'fa-moon-o') + '" aria-hidden="true"></i>';
    });
    document.getElementById('wmCustomizeCopy').addEventListener('click', function () {
      copyText(currentCustomizeCode()).then(function (copied) {
        showToast(copied ? 'Current code copied.' : 'Unable to copy code.');
      });
    });
    document.getElementById('wmCustomizeFullscreen').addEventListener('click', function () {
      if (document.fullscreenElement === customizeCodeShell) {
        if (document.exitFullscreen) document.exitFullscreen();
      } else if (customizeCodeShell.requestFullscreen) {
        try {
          var request = customizeCodeShell.requestFullscreen();
          if (request && request.catch) request.catch(function (error) { showToast('Fullscreen failed: ' + error.message); });
        } catch (error) {
          showToast('Fullscreen failed: ' + error.message);
        }
      } else {
        customizeCodeShell.classList.toggle('wm-editor-fallback-fullscreen');
        document.body.classList.toggle('wm-editor-fallback-open', customizeCodeShell.classList.contains('wm-editor-fallback-fullscreen'));
        if (customizeCodeMirror) window.setTimeout(function () { customizeCodeMirror.refresh(); }, 100);
      }
    });
    document.addEventListener('fullscreenchange', function () {
      if (customizeCodeMirror && customizeModal.classList.contains('is-open')) window.setTimeout(function () { customizeCodeMirror.refresh(); }, 100);
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && customizeCodeShell.classList.contains('wm-editor-fallback-fullscreen')) {
        customizeCodeShell.classList.remove('wm-editor-fallback-fullscreen');
        document.body.classList.remove('wm-editor-fallback-open');
        if (customizeCodeMirror) customizeCodeMirror.refresh();
      }
    });
    document.getElementById('wmCustomizeCancel').addEventListener('click', closeCustomize);
    customizeModal.addEventListener('click', function (event) { if (event.target === customizeModal) closeCustomize(); });
    document.getElementById('wmCustomizeSave').addEventListener('click', function () {
      customizeSource[customizeTab] = currentCustomizeCode();
      var data = new FormData();
      data.append('csrf_token', window.MJD_WIDGET_CSRF);
      data.append('customize_default', '1');
      data.append('default_name', customizeName);
      data.append('widget_name', document.getElementById('wmCustomizeName').value.trim());
      data.append('widget_type', customizeTypeSelect.value);
      data.append('html_code', customizeSource.html);
      data.append('css_code', customizeSource.css);
      data.append('js_code', customizeSource.javascript);
      fetch(window.MJD_WIDGET_SAVE_URL, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        body: data
      }).then(function (response) { return response.json(); }).then(function (result) {
        if (!result.ok) throw new Error(result.message || 'Unable to save customized widget.');
        closeCustomize();
        showToast(result.message);
        window.setTimeout(function () { window.location.reload(); }, 600);
      }).catch(function (error) { showToast(error.message); });
    });
  }

  var createModal = document.getElementById('wmCreateModal');
  if (createModal) {
    var createForm = document.getElementById('wmCreateForm');
    var createEditor = document.getElementById('wmCreateEditor');
    var createCodeShell = document.getElementById('wmCreateCodeShell');
    var createCodeMirror = window.CodeMirror ? window.CodeMirror.fromTextArea(createEditor, {
      lineNumbers: true,
      indentUnit: 2,
      tabSize: 2,
      mode: 'htmlmixed',
      lineWrapping: true
    }) : null;
    var createTab = 'html';
    var createSource = { html: '', css: '', javascript: '' };
    if (!createCodeMirror) showToast('Code editor library unavailable; check your connection and reload to use the formatted editor.');
    function currentCreateCode() { return createCodeMirror ? createCodeMirror.getValue() : createEditor.value; }
    function setCreateCode(value) {
      if (createCodeMirror) createCodeMirror.setValue(value || '');
      else createEditor.value = value || '';
    }
    function syncCreateCode() {
      createSource[createTab] = currentCreateCode();
      document.getElementById('wmCreateHtml').value = createSource.html;
      document.getElementById('wmCreateCss').value = createSource.css;
      document.getElementById('wmCreateJavascript').value = createSource.javascript;
    }
    createForm.addEventListener('submit', syncCreateCode);
    function closeCreateModal() {
      createModal.classList.remove('is-open');
      createModal.setAttribute('aria-hidden', 'true');
    }
    function openCreateModal() {
      createModal.classList.add('is-open');
      createModal.setAttribute('aria-hidden', 'false');
      window.setTimeout(function () {
        if (createCodeMirror) createCodeMirror.refresh();
        document.getElementById('wmCreateName').focus();
      }, 0);
    }
    document.getElementById('wmNewWidget').addEventListener('click', openCreateModal);
    document.getElementById('wmCreateCancel').addEventListener('click', closeCreateModal);
    createModal.addEventListener('click', function (event) {
      if (event.target === createModal) closeCreateModal();
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && createModal.classList.contains('is-open')) closeCreateModal();
    });
    document.querySelectorAll('[data-create-tab]').forEach(function (tab) {
      tab.addEventListener('click', function () {
        syncCreateCode();
        createTab = tab.getAttribute('data-create-tab');
        if (createCodeMirror) createCodeMirror.setOption('mode', { html: 'htmlmixed', css: 'css', javascript: 'javascript' }[createTab]);
        setCreateCode(createSource[createTab]);
        document.querySelectorAll('[data-create-tab]').forEach(function (item) { item.classList.toggle('active', item === tab); });
        document.getElementById('wmCreateNote').textContent = {
          html: 'The HTML box supports: HTML, CSS, Javascript and PHP. NOTE: you can not create php functions in the widget editor',
          css: "The CSS box doesn't need <style> tags. NOTE: this box also supports PHP",
          javascript: 'The Javascript box needs <script> tags wrapping the javascript code. NOTE: this box also supports PHP'
        }[createTab];
      });
    });
    document.getElementById('wmCreateUndo').addEventListener('click', function () {
      if (createCodeMirror) { createCodeMirror.focus(); createCodeMirror.execCommand('undo'); }
      else { createEditor.focus(); document.execCommand('undo'); }
    });
    document.getElementById('wmCreateRedo').addEventListener('click', function () {
      if (createCodeMirror) { createCodeMirror.focus(); createCodeMirror.execCommand('redo'); }
      else { createEditor.focus(); document.execCommand('redo'); }
    });
    var createSearchTerm = '';
    var createSearchFrom = 0;
    document.getElementById('wmCreateFind').addEventListener('click', function () {
      var term = window.prompt('Find in code', createSearchTerm);
      if (term === null || !term) return;
      var code = currentCreateCode();
      var start = term === createSearchTerm ? createSearchFrom : 0;
      var index = code.indexOf(term, start);
      if (index < 0 && start > 0) index = code.indexOf(term);
      if (index < 0) {
        showToast('No matches found.');
        return;
      }
      createSearchTerm = term;
      createSearchFrom = index + term.length;
      if (createCodeMirror) {
        createCodeMirror.setSelection(createCodeMirror.posFromIndex(index), createCodeMirror.posFromIndex(index + term.length));
        createCodeMirror.scrollIntoView();
        createCodeMirror.focus();
      } else {
        createEditor.focus();
        createEditor.setSelectionRange(index, index + term.length);
      }
    });
    var createDarkTheme = false;
    document.getElementById('wmCreateTheme').addEventListener('click', function () {
      createDarkTheme = !createDarkTheme;
      if (createCodeMirror) createCodeMirror.setOption('theme', createDarkTheme ? 'mjd-dark' : 'default');
      createCodeShell.classList.toggle('wm-dark-theme', createDarkTheme);
      this.setAttribute('aria-label', createDarkTheme ? 'Switch to light mode' : 'Switch to dark mode');
      this.setAttribute('title', createDarkTheme ? 'Switch to light mode' : 'Switch to dark mode');
      this.innerHTML = '<i class="fa ' + (createDarkTheme ? 'fa-sun-o' : 'fa-moon-o') + '" aria-hidden="true"></i>';
    });
    document.getElementById('wmCreateCopy').addEventListener('click', function () {
      copyText(currentCreateCode()).then(function (copied) { showToast(copied ? 'Current code copied.' : 'Unable to copy code.'); });
    });
    document.getElementById('wmCreateFullscreen')?.addEventListener('click', function () {
      if (document.fullscreenElement === createCodeShell) {
        if (document.exitFullscreen) {
          try {
            var exitRequest = document.exitFullscreen();
            if (exitRequest && exitRequest.catch) exitRequest.catch(function (error) { showToast('Fullscreen failed: ' + error.message); });
          } catch (error) {
            showToast('Fullscreen failed: ' + error.message);
          }
        }
      } else if (createCodeShell.requestFullscreen) {
        try {
          var request = createCodeShell.requestFullscreen();
          if (request && request.catch) request.catch(function (error) { showToast('Fullscreen failed: ' + error.message); });
        } catch (error) {
          showToast('Fullscreen failed: ' + error.message);
        }
      } else {
        createCodeShell.classList.toggle('wm-editor-fallback-fullscreen');
        document.body.classList.toggle('wm-editor-fallback-open', createCodeShell.classList.contains('wm-editor-fallback-fullscreen'));
        if (createCodeMirror) window.setTimeout(function () { createCodeMirror.refresh(); }, 100);
      }
    });
    document.addEventListener('fullscreenchange', function () {
      if (createCodeMirror && createModal.classList.contains('is-open')) window.setTimeout(function () { createCodeMirror.refresh(); }, 100);
    });
    if (createModal.classList.contains('is-open')) openCreateModal();
  }

  var editor = document.getElementById('wmCodeEditor');
  if (editor) {
    var initial = window.MJD_WIDGET_INITIAL || {};
    var current = 'html';
    var hidden = {
      html: document.getElementById('wmHtmlCode'),
      css: document.getElementById('wmCssCode'),
      javascript: document.getElementById('wmJsCode')
    };
    var source = {
      html: formatWidgetSource(initial.html || hidden.html.value, 'html'),
      css: formatWidgetSource(initial.css || hidden.css.value, 'css'),
      javascript: formatWidgetSource(initial.javascript || hidden.javascript.value, 'javascript')
    };
    hidden.html.value = source.html;
    hidden.css.value = source.css;
    hidden.javascript.value = source.javascript;
    if (typeof window.html_beautify !== 'function' || typeof window.css_beautify !== 'function' || typeof window.js_beautify !== 'function') {
      showToast('Code formatter unavailable; check your connection and reload to format widget code.');
    }
    var widgetNameInput = document.getElementById('wmWidgetName');
    var titleInput = document.getElementById('wmTitleInput');
    var titleText = document.getElementById('wmTitleText');
    var titleView = document.getElementById('wmTitleView');
    var titleEdit = document.getElementById('wmTitleEdit');
    var typeInput = document.querySelector('#wmEditorForm input[name="widget_type"]');
    var typeSelect = document.getElementById('wmTypeSelect');
    var shortcodeButton = document.getElementById('wmShortcode');
    var saving = false;
    var editWidgetSearch = document.getElementById('wmEditWidgetSearch');
    var editWidgetSearchButton = document.getElementById('wmEditWidgetSearchButton');
    function searchFromEditPage() {
      if (!editWidgetSearch) return;
      var query = editWidgetSearch.value.trim();
      var target = window.MJD_WIDGET_MANAGER_URL || 'index.php';
      window.location.href = target + (target.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(query);
    }
    if (editWidgetSearchButton) editWidgetSearchButton.addEventListener('click', searchFromEditPage);
    if (editWidgetSearch) editWidgetSearch.addEventListener('keydown', function (event) {
      if (event.key === 'Enter') {
        event.preventDefault();
        searchFromEditPage();
      }
    });
    var original = {
      html: hidden.html.value,
      css: hidden.css.value,
      javascript: hidden.javascript.value,
      widget_name: widgetNameInput.value,
      widget_type: typeInput.value
    };
    var codeEditor = window.CodeMirror ? window.CodeMirror.fromTextArea(editor, {
      lineNumbers: true,
      indentUnit: 2,
      tabSize: 2,
      mode: 'htmlmixed',
      lineWrapping: true
    }) : null;
    if (codeEditor) codeEditor.setValue(source.html);
    else editor.value = source.html;

    function currentText() { return codeEditor ? codeEditor.getValue() : editor.value; }
    function setCurrentText(value) {
      if (codeEditor) codeEditor.setValue(value);
      else editor.value = value;
    }
    function syncCurrent() { hidden[current].value = currentText(); }
    var codeShell = document.getElementById('wmCodeShell');
    var themeButton = document.getElementById('wmEditorTheme');
    var copyButton = document.getElementById('wmEditorCopy');
    var fullscreenButton = document.getElementById('wmEditorFullscreen');
    var isDarkTheme = false;
    function updateThemeButton() {
      themeButton.innerHTML = '<i class="fa ' + (isDarkTheme ? 'fa-sun-o' : 'fa-moon-o') + '" aria-hidden="true"></i>';
      themeButton.setAttribute('aria-label', isDarkTheme ? 'Switch to light mode' : 'Switch to dark mode');
      themeButton.setAttribute('title', isDarkTheme ? 'Switch to light mode' : 'Switch to dark mode');
      themeButton.setAttribute('aria-pressed', String(isDarkTheme));
    }
    function updateFullscreenButton() {
      var isFullscreen = document.fullscreenElement === codeShell || codeShell.classList.contains('wm-editor-fallback-fullscreen');
      fullscreenButton.innerHTML = '<i class="fa ' + (isFullscreen ? 'fa-compress' : 'fa-expand') + '" aria-hidden="true"></i>';
      fullscreenButton.setAttribute('aria-label', isFullscreen ? 'Exit fullscreen' : 'Enter fullscreen');
      fullscreenButton.setAttribute('title', isFullscreen ? 'Exit fullscreen' : 'Enter fullscreen');
    }
    function refreshEditor() {
      if (codeEditor) codeEditor.refresh();
    }
    function setFallbackFullscreen(isFullscreen) {
      codeShell.classList.toggle('wm-editor-fallback-fullscreen', isFullscreen);
      document.body.classList.toggle('wm-editor-fallback-open', isFullscreen);
      updateFullscreenButton();
      window.setTimeout(refreshEditor, 100);
    }
    function showFullscreenError(error) {
      showToast(error && error.message ? 'Fullscreen failed: ' + error.message : 'Fullscreen is unavailable in this browser.');
    }
    themeButton.addEventListener('click', function () {
      isDarkTheme = !isDarkTheme;
      if (codeEditor) codeEditor.setOption('theme', isDarkTheme ? 'mjd-dark' : 'default');
      editor.classList.toggle('wm-dark-theme', isDarkTheme);
      codeShell.classList.toggle('wm-dark-theme', isDarkTheme);
      updateThemeButton();
    });
    copyButton.addEventListener('click', function () {
      copyText(currentText()).then(function (copied) {
        showToast(copied ? 'Current code copied.' : 'Unable to copy code.');
      });
    });
    fullscreenButton.addEventListener('click', function () {
      if (document.fullscreenElement === codeShell) {
        if (document.exitFullscreen) {
          try {
            var exitRequest = document.exitFullscreen();
            if (exitRequest && exitRequest.catch) exitRequest.catch(showFullscreenError);
          } catch (error) {
            showFullscreenError(error);
          }
        }
        return;
      }
      if (codeShell.classList.contains('wm-editor-fallback-fullscreen')) {
        setFallbackFullscreen(false);
        return;
      }
      if (document.fullscreenElement) {
        showToast('Exit the current fullscreen view first.');
        return;
      }
      if (codeShell.requestFullscreen) {
        try {
          var fullscreenRequest = codeShell.requestFullscreen();
          if (fullscreenRequest && fullscreenRequest.catch) fullscreenRequest.catch(showFullscreenError);
        } catch (error) {
          showFullscreenError(error);
        }
      } else {
        setFallbackFullscreen(true);
      }
    });
    document.addEventListener('fullscreenchange', function () {
      updateFullscreenButton();
      window.setTimeout(refreshEditor, 100);
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && codeShell.classList.contains('wm-editor-fallback-fullscreen')) {
        setFallbackFullscreen(false);
      }
    });
    updateThemeButton();
    updateFullscreenButton();
    function shortcodeFor(name) {
      var variable = String(name || '').trim().toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').replace(/_+/g, '_');
      return variable ? '[widget=' + variable + ']' : '';
    }
    function setTitleEditing(isEditing) {
      titleView.hidden = isEditing;
      titleEdit.hidden = !isEditing;
      if (isEditing) {
        titleInput.value = widgetNameInput.value;
        titleInput.focus();
        titleInput.select();
      }
    }
    function setDirtyState() {
      var dirty = Object.keys(hidden).some(function (key) { return hidden[key].value !== (original[key] || ''); }) ||
        widgetNameInput.value !== original.widget_name || typeInput.value !== original.widget_type;
      document.getElementById('wmUnsavedBar').classList.toggle('is-open', dirty);
      document.querySelectorAll('.wm-edit-tabs [data-edit-tab]').forEach(function (tab) {
        var key = tab.getAttribute('data-edit-tab');
        tab.querySelector('.wm-dirty-dot').classList.toggle('is-dirty', hidden[key].value !== (original[key] || ''));
      });
    }
    function onEditorChange() {
      syncCurrent();
      setDirtyState();
      if (previewModal && previewModal.classList.contains('is-open') && previewModal.classList.contains('wm-output-preview')) {
        clearTimeout(onEditorChange._previewTimer);
        onEditorChange._previewTimer = setTimeout(function () {
          syncCurrent();
          renderWidgetOutput({ html: hidden.html.value, css: hidden.css.value, javascript: hidden.javascript.value });
        }, 250);
      }
    }
    if (codeEditor) codeEditor.on('change', onEditorChange);
    else editor.addEventListener('input', onEditorChange);
    document.querySelectorAll('[data-edit-tab]').forEach(function (tab) {
      tab.addEventListener('click', function () {
        syncCurrent();
        current = tab.getAttribute('data-edit-tab');
        setCurrentText(hidden[current].value || '');
        if (codeEditor) codeEditor.setOption('mode', { html: 'htmlmixed', css: 'css', javascript: 'javascript' }[current]);
        document.querySelectorAll('[data-edit-tab]').forEach(function (item) { item.classList.toggle('active', item === tab); });
        var notes = {
          html: 'The HTML box supports: HTML, CSS, Javascript and PHP. NOTE: you can not create php functions in the widget editor',
          css: "The CSS box doesn't need <style> tags. NOTE: this box also supports PHP",
          javascript: 'The Javascript box needs <script> tags wrapping the javascript code. NOTE: this box also supports PHP'
        };
        document.getElementById('wmEditNote').textContent = notes[current];
      });
    });
    function saveWidget() {
      if (saving) return;
      syncCurrent();
      if (!widgetNameInput.value.trim()) {
        showToast('Widget name is required.');
        titleInput.focus();
        return;
      }
      widgetNameInput.value = widgetNameInput.value.trim();
      saving = true;
      var saveButton = document.getElementById('wmSave');
      var nameSaveButton = document.getElementById('wmTitleSave');
      saveButton.disabled = true;
      nameSaveButton.disabled = true;
      var data = new FormData(document.getElementById('wmEditorForm'));
      fetch(window.MJD_WIDGET_SAVE_URL, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        body: data
      }).then(function (response) { return response.json(); }).then(function (result) {
        if (!result.ok) throw new Error(result.message || 'Unable to save widget.');
        original = {
          html: hidden.html.value,
          css: hidden.css.value,
          javascript: hidden.javascript.value,
          widget_name: widgetNameInput.value,
          widget_type: typeInput.value
        };
        titleText.textContent = widgetNameInput.value;
        titleInput.value = widgetNameInput.value;
        if (result.shortcode) shortcodeButton.setAttribute('data-code', result.shortcode);
        setTitleEditing(false);
        setDirtyState();
        if (previewModal && previewModal.classList.contains('is-open') && previewModal.classList.contains('wm-output-preview')) {
          renderWidgetOutput({ html: hidden.html.value, css: hidden.css.value, javascript: hidden.javascript.value });
        }
        showToast(result.message);
      }).catch(function (error) { showToast(error.message); }).then(function () {
        saving = false;
        saveButton.disabled = false;
        nameSaveButton.disabled = false;
      });
    }
    document.getElementById('wmSave').addEventListener('click', saveWidget);
    document.getElementById('wmTitleSave').addEventListener('click', saveWidget);
    document.getElementById('wmRenameButton').addEventListener('click', function () { setTitleEditing(true); });
    document.getElementById('wmTitleCancel').addEventListener('click', function () {
      widgetNameInput.value = original.widget_name;
      titleInput.value = original.widget_name;
      setTitleEditing(false);
      setDirtyState();
    });
    titleInput.addEventListener('input', function () {
      widgetNameInput.value = titleInput.value;
      shortcodeButton.setAttribute('data-code', shortcodeFor(titleInput.value));
      setDirtyState();
    });
    document.getElementById('wmDiscard').addEventListener('click', function () {
      hidden.html.value = original.html || '';
      hidden.css.value = original.css || '';
      hidden.javascript.value = original.javascript || '';
      widgetNameInput.value = original.widget_name;
      titleInput.value = original.widget_name;
      titleText.textContent = original.widget_name;
      typeInput.value = original.widget_type;
      typeSelect.value = original.widget_type;
      shortcodeButton.setAttribute('data-code', shortcodeFor(original.widget_name));
      setCurrentText(hidden[current].value || '');
      setTitleEditing(false);
      setDirtyState();
      showToast('Unsaved changes discarded.');
    });
    document.getElementById('wmPreviewButton').addEventListener('click', function () {
      syncCurrent();
      clearTimeout(onEditorChange._previewTimer);
      var source = { html: hidden.html.value, css: hidden.css.value, javascript: hidden.javascript.value };
      setPreviewSource(source);
      previewModal.classList.add('is-open');
      previewModal.setAttribute('aria-hidden', 'false');
      var title = document.querySelector('#wmPreviewModal .wm-preview-head p');
      if (title) title.textContent = document.querySelector('.wm-edit-heading h1').textContent.trim();
      renderServerWidgetPreview(source);
    });
    document.getElementById('wmShortcode').addEventListener('click', function () {
      copyText(this.getAttribute('data-code')).then(function (copied) { showToast(copied ? 'Shortcode copied.' : 'Unable to copy shortcode.'); });
    });
    document.getElementById('wmExport').addEventListener('click', function () {
      syncCurrent();
      var shortcode = shortcodeFor(widgetNameInput.value);
      var content = 'Widget: ' + widgetNameInput.value + '\nShortcode: ' + shortcode +
        '\n\n===== HTML =====\n' + hidden.html.value +
        '\n\n===== CSS =====\n' + hidden.css.value +
        '\n\n===== JavaScript =====\n' + hidden.javascript.value;
      var anchor = document.createElement('a');
      anchor.href = URL.createObjectURL(new Blob([content], { type: 'text/plain;charset=utf-8' }));
      anchor.download = 'widget-' + (widgetNameInput.value.toLowerCase().replace(/[^a-z0-9_-]+/g, '-').replace(/^-+|-+$/g, '') || 'export') + '.txt';
      anchor.click();
      window.setTimeout(function () { URL.revokeObjectURL(anchor.href); }, 1000);
    });
    typeSelect.addEventListener('change', function () {
      typeInput.value = this.value;
      setDirtyState();
    });
    var revisionSelect = document.getElementById('wmRevisionSelect');
    var revisionModal = document.getElementById('wmRevisionModal');
    var revisionCancel = document.getElementById('wmRevisionCancel');
    var revisionLoad = document.getElementById('wmRevisionLoad');
    var revisionLabel = document.getElementById('wmRevisionLabel');
    var backToCurrent = document.getElementById('wmBackToCurrent');
    var pendingRevisionId = '';
    function closeRevisionModal() {
      if (revisionModal) {
        revisionModal.classList.remove('is-open');
        revisionModal.setAttribute('aria-hidden', 'true');
      }
      pendingRevisionId = '';
      if (revisionSelect) revisionSelect.value = '';
    }
    if (revisionSelect) revisionSelect.addEventListener('change', function () {
      if (!this.value) {
        closeRevisionModal();
        return;
      }
      pendingRevisionId = this.value;
      var selectedOption = this.options[this.selectedIndex];
      if (revisionLabel) revisionLabel.textContent = selectedOption ? selectedOption.textContent : '';
      if (revisionModal) {
        revisionModal.classList.add('is-open');
        revisionModal.setAttribute('aria-hidden', 'false');
      }
    });
    if (revisionCancel) revisionCancel.addEventListener('click', closeRevisionModal);
    if (revisionModal) revisionModal.addEventListener('click', function (event) {
      if (event.target === revisionModal) closeRevisionModal();
    });
    if (revisionLoad) revisionLoad.addEventListener('click', function () {
      if (!pendingRevisionId) return;
      var revisionId = pendingRevisionId;
      fetch(window.MJD_WIDGET_SOURCE_URL + '?revision=' + encodeURIComponent(revisionId) + '&id=' + encodeURIComponent(window.MJD_WIDGET_ID || ''), {
        headers: { 'Accept': 'application/json' }
      }).then(function (response) { return response.json(); }).then(function (source) {
        if (!source.ok) throw new Error(source.message || 'Unable to load revision.');
        hidden.html.value = formatWidgetSource(source.html, 'html');
        hidden.css.value = formatWidgetSource(source.css, 'css');
        hidden.javascript.value = formatWidgetSource(source.javascript, 'javascript');
        setCurrentText(hidden[current].value);
        if (backToCurrent) backToCurrent.hidden = false;
        setDirtyState();
        closeRevisionModal();
      }).catch(function (error) { showToast(error.message); });
    });
    if (backToCurrent) backToCurrent.addEventListener('click', function () {
      hidden.html.value = original.html || '';
      hidden.css.value = original.css || '';
      hidden.javascript.value = original.javascript || '';
      setCurrentText(hidden[current].value || '');
      if (revisionSelect) revisionSelect.value = '';
      backToCurrent.hidden = true;
      setDirtyState();
      showToast('Returned to current widget code.');
    });
  }
})();
