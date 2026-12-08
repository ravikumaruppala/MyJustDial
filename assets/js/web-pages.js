(() => {
    const bulk = document.getElementById('wp-bulk');
    if (bulk) {
        const selectAll = document.getElementById('wp-select-all');
        const checkboxes = [...document.querySelectorAll('input[form="wp-bulk"][name="ids[]"]')];
        selectAll.addEventListener('change', () => {
            checkboxes.forEach(box => { box.checked = selectAll.checked; });
        });
        selectAll.disabled = !checkboxes.length;
        checkboxes.forEach(box => box.addEventListener('change', () => {
            const selected = checkboxes.filter(checkbox => checkbox.checked).length;
            selectAll.checked = selected === checkboxes.length;
            selectAll.indeterminate = selected > 0 && selected < checkboxes.length;
        }));
        bulk.addEventListener('submit', event => {
            const rowAction = event.submitter?.name === 'row_action' ? event.submitter.value : '';
            const action = rowAction ? rowAction.split(':')[0] : bulk.elements.action.value;
            const status = document.getElementById('wp-list-status');
            if (!rowAction && (!action || !checkboxes.some(box => box.checked))) {
                event.preventDefault();
                status.textContent = 'Select a bulk action and at least one custom page.';
            } else if (action === 'delete' && !window.confirm(rowAction ? 'Delete this web page?' : 'Delete the selected web pages?')) {
                event.preventDefault();
            }
        });
        const filters = document.querySelector('.wp-filters');
        filters.querySelectorAll('select').forEach(select => select.addEventListener('change', () => filters.requestSubmit()));
        document.querySelectorAll('[data-copy-page]').forEach(button => {
            button.addEventListener('click', async () => {
                const url = new URL(button.dataset.copyPage, location.href).href;
                try {
                    await navigator.clipboard.writeText(url);
                    document.getElementById('wp-list-status').textContent = 'Permalink copied.';
                } catch (error) {
                    window.prompt('Copy permalink', url);
                }
            });
        });
        const menus = [...document.querySelectorAll('.wp-row-menu')];
        menus.forEach(menu => {
            const trigger = menu.querySelector('summary');
            const options = menu.querySelector('.wp-row-options');
            function placeMenu() {
                if (!menu.open) return;
                const anchor = trigger.getBoundingClientRect();
                options.classList.add('is-positioned');
                const width = options.offsetWidth;
                const height = options.offsetHeight;
                options.style.left = Math.max(0, Math.min(anchor.left, window.innerWidth - width)) + 'px';
                options.style.top = (anchor.bottom + height <= window.innerHeight || anchor.top < height
                    ? anchor.bottom : anchor.top - height) + 'px';
            }
            menu.addEventListener('pointerenter', event => {
                if (event.pointerType !== 'mouse') return;
                menus.forEach(other => { if (other !== menu) other.open = false; });
                menu.open = true;
                placeMenu();
            });
            menu.addEventListener('pointerleave', event => {
                if (event.pointerType === 'mouse' && !options.contains(document.activeElement)) menu.open = false;
            });
            trigger.addEventListener('click', event => {
                if (event.pointerType === 'mouse' && menu.open) event.preventDefault();
            });
            menu.addEventListener('toggle', placeMenu);
            menu.addEventListener('keydown', event => {
                if (event.key === 'Escape' && menu.open) {
                    menu.open = false;
                    trigger.focus();
                }
            });
        });
        document.addEventListener('click', event => {
            menus.forEach(menu => { if (!menu.contains(event.target)) menu.open = false; });
        });
        window.addEventListener('scroll', () => menus.forEach(menu => { menu.open = false; }), true);
        window.addEventListener('resize', () => menus.forEach(menu => { menu.open = false; }));
    }

    const form = document.getElementById('wp-editor-form');
    if (!form) return;
    const pagePrefix = form.querySelector('[data-page-prefix]');
    if (pagePrefix) pagePrefix.textContent = new URL(pagePrefix.textContent, location.href).href;
    const canvas = document.getElementById('wp-canvas');
    const source = document.getElementById('wp-content');
    const sourceToggle = document.getElementById('wp-source-toggle');
    const tabs = [...form.querySelectorAll('[data-tab]')];
    let range = null;
    let editor = null;
    let initialEditorData;
    const contentPanel = document.getElementById('wp-tab-content');

    function editorSource() {
        return editor?.plugins.get('SourceEditing').isSourceEditingMode
            ? contentPanel.querySelector('.ck-source-editing-area textarea') : null;
    }

    function selectTab(key) {
        tabs.forEach(tab => tab.setAttribute('aria-pressed', String(tab.dataset.tab === key)));
        form.querySelectorAll('[data-panel]').forEach(panel => { panel.hidden = panel.dataset.panel !== key; });
    }
    tabs.forEach(tab => tab.addEventListener('click', () => selectTab(tab.dataset.tab)));
    form.addEventListener('invalid', event => {
        const panel = event.target.closest('[data-panel]');
        if (panel) selectTab(panel.dataset.panel);
    }, true);

    document.addEventListener('selectionchange', () => {
        const selection = window.getSelection();
        if (selection.rangeCount && canvas.contains(selection.getRangeAt(0).commonAncestorContainer)) {
            range = selection.getRangeAt(0).cloneRange();
        }
    });

    function focusCanvas() {
        canvas.focus();
        const selection = window.getSelection();
        if (!range || !canvas.contains(range.commonAncestorContainer)) {
            range = document.createRange();
            range.selectNodeContents(canvas);
            range.collapse(false);
        }
        selection.removeAllRanges();
        selection.addRange(range);
    }

    function safeUrl(value, link = false) {
        if (!value || /[\u0000-\u0020\u007f\\]/.test(value) || value.startsWith('//')) return false;
        const scheme = value.match(/^([a-z][a-z0-9+.-]*):/i);
        return scheme ? (link ? ['http','https','mailto','tel'] : ['http','https']).includes(scheme[1].toLowerCase())
            : !value.split(/[/?#]/, 1)[0].includes(':');
    }

    function cleanSource(html) {
        const input = document.createElement('template');
        input.innerHTML = html;
        const allowed = new Set('a b blockquote br code div em figcaption figure h2 h3 h4 h5 hr i img li ol p pre s section small source span strong table tbody td th thead tr u ul video'.split(' '));
        input.content.querySelectorAll('script,style,iframe,object,embed,template,svg,math').forEach(element => element.remove());
        [...input.content.querySelectorAll('*')].forEach(element => {
            const tag = element.localName;
            if (!allowed.has(tag)) {
                element.replaceWith(...element.childNodes);
                return;
            }
            [...element.attributes].forEach(({name, value}) => {
                const keep = (name === 'class' && /^(wp-[a-z0-9-]+)( wp-[a-z0-9-]+)*$/.test(value))
                    || (tag === 'a' && name === 'href' && safeUrl(value, true))
                    || (['img','video','source'].includes(tag) && name === 'src' && safeUrl(value))
                    || (tag === 'img' && name === 'alt')
                    || (tag === 'video' && name === 'controls');
                if (!keep) element.removeAttribute(name);
            });
        });
        return input.content;
    }

    function toggleSource() {
        if (source.hidden) {
            source.value = canvas.innerHTML;
            canvas.hidden = true;
            source.hidden = false;
            source.focus();
        } else {
            canvas.replaceChildren(cleanSource(source.value));
            range = null;
            source.hidden = true;
            canvas.hidden = false;
            canvas.focus();
        }
        sourceToggle.setAttribute('aria-pressed', String(!source.hidden));
        form.querySelectorAll('[data-command]').forEach(button => { button.disabled = !source.hidden; });
    }
    sourceToggle.addEventListener('click', toggleSource);
    form.addEventListener('submit', () => {
        if (editor) {
            const html = editor.getData();
            if (html !== initialEditorData) source.value = html;
        } else if (source.hidden) {
            source.value = canvas.innerHTML;
        }
    });
    canvas.addEventListener('paste', event => {
        event.preventDefault();
        document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
    });

    form.querySelectorAll('[data-command]').forEach(button => {
        button.addEventListener('mousedown', event => event.preventDefault());
        button.addEventListener('click', () => {
            focusCanvas();
            document.execCommand(button.dataset.command);
        });
    });

    function elementHtml(key) {
        const blocks = {
            form: '<p>[form=contact_form]</p>', text: '<p>Write your text here.</p>',
            heading: '<h2>Section title</h2>', divider: '<hr>', break: '<br>'
        };
        if (Object.hasOwn(blocks, key)) return blocks[key];
        if (key === 'features-three' || key === 'features-four') {
            const count = key === 'features-three' ? 3 : 4;
            const feature = '<div><h3>Feature title</h3><p>Describe the feature.</p></div>';
            return '<section class="wp-features wp-features-' + count + '">' + feature.repeat(count) + '</section><p><br></p>';
        }
        const isLink = key === 'link' || key === 'button';
        const label = key === 'video' ? 'Video file URL' : isLink ? 'Link URL' : 'Image URL';
        const url = window.prompt(label);
        if (url === null) return '';
        if (!safeUrl(url.trim(), isLink)) {
            window.alert('Enter a valid URL.');
            return '';
        }
        if (isLink) {
            const sourceField = editorSource() || (!source.hidden ? source : null);
            const selectedText = sourceField ? sourceField.value.slice(sourceField.selectionStart, sourceField.selectionEnd) : range?.toString();
            const linkText = window.prompt('Link text', selectedText || (key === 'button' ? 'Learn more' : url));
            if (linkText === null || !linkText.trim()) return '';
            const anchor = document.createElement('a');
            anchor.setAttribute('href', url.trim());
            anchor.textContent = linkText;
            if (key === 'button') anchor.className = 'wp-content-button';
            return anchor.outerHTML;
        }
        if (key === 'video') {
            const video = document.createElement('video');
            video.controls = true;
            video.setAttribute('src', url.trim());
            return video.outerHTML;
        }
        const image = document.createElement('img');
        image.setAttribute('src', url.trim());
        image.alt = window.prompt('Image description for accessibility', '') || '';
        if (key === 'image') return image.outerHTML;
        const text = '<div><h2>Section title</h2><p>Write your text here.</p></div>';
        return '<section class="wp-media">' + (key === 'image-left' ? image.outerHTML + text : text + image.outerHTML) + '</section><p><br></p>';
    }

    function insertElement(key) {
        selectTab('content');
        const html = elementHtml(key);
        if (!html) return;
        const sourceField = editorSource() || (!source.hidden ? source : null);
        if (sourceField) {
            sourceField.setRangeText(html, sourceField.selectionStart, sourceField.selectionEnd, 'end');
            sourceField.dispatchEvent(new Event('input', { bubbles: true }));
            sourceField.focus();
            return;
        }
        if (editor) {
            const view = editor.data.processor.toView(html);
            editor.model.insertContent(editor.data.toModel(view));
            editor.editing.view.focus();
            return;
        }
        focusCanvas();
        document.execCommand('insertHTML', false, html);
    }

    form.querySelectorAll('[data-element]').forEach(button => {
        button.addEventListener('click', () => insertElement(button.dataset.element));
        button.addEventListener('dragstart', event => {
            event.dataTransfer.setData('application/x-myjustdial-page-element', button.dataset.element);
            event.dataTransfer.effectAllowed = 'copy';
        });
    });
    contentPanel.addEventListener('dragover', event => {
        if (!event.dataTransfer.types.includes('application/x-myjustdial-page-element')) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = 'copy';
    });
    contentPanel.addEventListener('drop', event => {
        const key = event.dataTransfer.getData('application/x-myjustdial-page-element');
        if (!key || ![...form.querySelectorAll('[data-element]')].some(button => button.dataset.element === key)) return;
        event.preventDefault();
        const dropRange = document.caretRangeFromPoint?.(event.clientX, event.clientY);
        if (dropRange && canvas.contains(dropRange.commonAncestorContainer)) range = dropRange;
        if (editor && dropRange && !editorSource()) {
            const editable = editor.ui.getEditableElement();
            if (editable.contains(dropRange.startContainer)) {
                const viewPosition = editor.editing.view.domConverter.domPositionToView(dropRange.startContainer, dropRange.startOffset);
                if (viewPosition) {
                    const position = editor.editing.mapper.toModelPosition(viewPosition);
                    editor.model.change(writer => writer.setSelection(position));
                }
            }
        }
        insertElement(key);
    }, true);

    const editorModule = new URL('../vendor/ckeditor5/ckeditor5.js', document.currentScript.src);
    import(editorModule.href).then(async ck => {
        const instance = await ck.ClassicEditor.create('', {
            plugins: [ck.Essentials, ck.Paragraph, ck.Heading, ck.Bold, ck.Italic, ck.Underline,
                ck.Strikethrough, ck.List, ck.Link, ck.BlockQuote, ck.ImageBlock, ck.ImageInsert,
                ck.ImageTextAlternative, ck.HorizontalLine, ck.Table, ck.TableToolbar,
                ck.GeneralHtmlSupport, ck.SourceEditing],
            toolbar: {
                items: ['undo', 'redo', '|', 'heading', '|', 'bold', 'italic', 'underline', 'strikethrough',
                    '-', 'bulletedList', 'numberedList', 'blockQuote', '|', 'link', 'insertImage',
                    'horizontalLine', 'insertTable', '|', 'sourceEditing'],
                shouldNotGroupWhenFull: true
            },
            htmlSupport: {
                allow: [
                    { name: /^(div|section|span|p|a|figure|img|video)$/, classes: [/^wp-/] },
                    { name: 'video', attributes: ['src', 'controls'] },
                    { name: 'source', attributes: ['src'] }
                ]
            },
            table: { contentToolbar: ['tableColumn', 'tableRow', 'mergeTableCells'] },
            placeholder: canvas.dataset.placeholder
        });
        // Keep any edits made while the editor was initializing.
        if (source.hidden) source.value = canvas.innerHTML;
        const content = document.createElement('div');
        content.append(cleanSource(source.value));
        instance.setData(content.innerHTML);
        initialEditorData = instance.getData();
        canvas.after(instance.ui.element);
        canvas.hidden = true;
        source.hidden = true;
        editor = instance;
        sourceToggle.closest('.wp-tools').hidden = true;
    }).catch(error => {
        console.warn('CKEditor could not load. The page content editor is still available.', error);
    });
})();
