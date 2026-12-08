<?php
$sections = ['content'=>'Page Content','hero'=>'Hero Section','seo'=>'SEO Settings','advanced'=>'Advanced'];
?>
<header class="wp-editor-top">
    <a class="wp-back" href="<?=e($builderUrl)?>"><i class="fa fa-reply" aria-hidden="true"></i> Back</a>
    <h1 class="wp-visually-hidden"><?=e($pageTitle)?></h1>
</header>
<?php if ($errors): ?>
    <div class="wp-errors" role="alert"><ul><?php foreach ($errors as $error): ?><li><?=e($error)?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<form method="post" action="<?=e($builderUrl . '?mode=edit' . ($builtin ? '&builtin=' . $builtinKey : ''))?>" id="wp-editor-form" class="wp-workspace">
    <input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>">
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="page_id" value="<?=$id?>">
    <div class="wp-main">
        <div class="wp-panel wp-page-header">
            <div class="wp-permalink">
                <label class="wp-visually-hidden" for="wp-slug">Page URL</label>
                <?php if ($builtin): ?>
                    <input id="wp-slug" value="<?=e($config['base_url'] . '/website/' . $builtin['file'])?>" readonly>
                <?php else: ?>
                    <div class="wp-url">
                        <span data-page-prefix><?=e(web_page_url(''))?></span><input id="wp-slug" name="slug" value="<?=e($values['slug'])?>" placeholder="Enter Page URL" maxlength="120" required>
                        <?php if ($record): ?>
                            <?php $isPublic = $record['status'] === 'published' && $record['access_level'] === 'public'; ?>
                            <a class="wp-button wp-view-page" href="<?=e(web_page_url($record['slug']) . ($isPublic ? '' : '?preview=1'))?>" target="_blank" rel="noopener"><?=$isPublic ? 'View Page' : 'Preview Page'?> <i class="fa fa-external-link" aria-hidden="true"></i></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($builtin): ?><a class="wp-button wp-view-page" href="<?=e($config['base_url'] . '/website/' . $builtin['file'])?>" target="_blank" rel="noopener">View Page <i class="fa fa-external-link" aria-hidden="true"></i></a><?php endif; ?>
            </div>
            <button class="wp-primary" type="submit">Save Changes</button>
            <label class="wp-title"><?=$builtin ? 'Content section title' : 'Main title (H1)'?><input name="heading" value="<?=e($values['heading'])?>" maxlength="255" placeholder="Title shown on the page"></label>
            <label class="wp-subtitle">Subtitle (H2)<input name="subtitle" value="<?=e($values['subtitle'])?>" maxlength="255"></label>
        </div>
        <div class="wp-panel">
            <nav class="wp-tabs" aria-label="Page settings">
                <?php foreach ($sections as $key=>$label): ?>
                    <button type="button" data-tab="<?=$key?>" aria-controls="wp-tab-<?=$key?>" aria-pressed="<?=$key === 'content' ? 'true' : 'false'?>"><?=e($label)?></button>
                <?php endforeach; ?>
            </nav>
            <div id="wp-tab-content" class="wp-section" data-panel="content">
                <div class="wp-tools" aria-label="Text formatting">
                    <?php foreach (['undo'=>'Undo','redo'=>'Redo','bold'=>'Bold','italic'=>'Italic','underline'=>'Underline','insertUnorderedList'=>'Bullets','insertOrderedList'=>'Numbering'] as $command=>$label): ?>
                        <button type="button" data-command="<?=$command?>"><?=e($label)?></button>
                    <?php endforeach; ?>
                    <button type="button" data-element="link">Link</button>
                    <button type="button" id="wp-source-toggle" aria-pressed="false">HTML source</button>
                </div>
                <div id="wp-canvas" class="wp-canvas" contenteditable="true" role="textbox" aria-label="Page content" aria-multiline="true" data-placeholder="Start writing or add an element from the library."><?=web_page_clean_html($values['content'])?></div>
                <textarea name="content" id="wp-content" class="wp-source" aria-label="Page HTML source" hidden><?=e($values['content'])?></textarea>
                <p class="wp-editor-note">Paste a shortcode such as <code>[menu=test_menu]</code> to display it on the page.</p>
            </div>
            <div id="wp-tab-hero" class="wp-section wp-fields" data-panel="hero" hidden>
                <label>Hero title<input name="hero_title" value="<?=e($values['hero_title'])?>" maxlength="255"></label>
                <label>Hero text<textarea name="hero_text" maxlength="500"><?=e($values['hero_text'])?></textarea></label>
                <label>Hero image URL<input name="hero_image" value="<?=e($values['hero_image'])?>" maxlength="1000" placeholder="https://example.com/image.jpg"></label>
            </div>
            <div id="wp-tab-seo" class="wp-section wp-fields" data-panel="seo" hidden>
                <label>SEO title<input name="seo_title" value="<?=e($values['seo_title'])?>" maxlength="180"></label>
                <label>Meta description<textarea name="seo_description" maxlength="320"><?=e($values['seo_description'])?></textarea></label>
            </div>
            <div id="wp-tab-advanced" class="wp-section wp-fields" data-panel="advanced" hidden>
                <label>Page type<select name="page_type"><option value="page">Static page</option><option value="landing" <?=$values['page_type'] === 'landing' ? 'selected' : ''?>>Landing page</option></select></label>
                <p class="wp-editor-note">Landing pages give the content a wider layout.</p>
            </div>
        </div>
    </div>
    <aside class="wp-side">
        <section class="wp-panel wp-fields wp-section">
            <h2>Page Details</h2>
            <label>Internal name<input name="name" value="<?=e($values['name'])?>" maxlength="180" required></label>
            <?php if ($builtin): ?>
                <p class="wp-editor-note">This built-in page stays public. Your content appears above its existing page features.</p>
            <?php else: ?>
                <label>Access<select name="access_level"><option value="public">Public</option><option value="members" <?=$values['access_level'] === 'members' ? 'selected' : ''?>>Members only</option></select></label>
                <label>Status<select name="status"><option value="draft">Draft</option><option value="published" <?=$values['status'] === 'published' ? 'selected' : ''?>>Published</option></select></label>
                <p class="wp-editor-note">Drafts are available through admin preview. Publish to enable the page URL for its selected audience.</p>
            <?php endif; ?>
        </section>
        <section class="wp-panel wp-section">
            <h2>Element Library</h2>
            <p class="wp-editor-note">Click or drag an element into Page Content.</p>
            <div class="wp-elements">
                <?php foreach (['image'=>['picture-o','Image'],'video'=>['video-camera','Video'],'button'=>['external-link','Button Link'],'form'=>['wpforms','Contact Form'],'text'=>['align-left','Text Block'],'heading'=>['header','Section Title'],'divider'=>['minus','Divider'],'break'=>['level-down','Line Break']] as $key=>[$icon,$label]): ?>
                    <button type="button" data-element="<?=$key?>" draggable="true"><i class="fa fa-<?=$icon?>" aria-hidden="true"></i><?=e($label)?></button>
                <?php endforeach; ?>
            </div>
            <h3>Content layouts</h3>
            <div class="wp-layouts">
                <?php foreach (['image-right'=>'Text with image right','image-left'=>'Text with image left','features-three'=>'Three-column features','features-four'=>'Four-column features'] as $key=>$label): ?>
                    <button type="button" data-element="<?=$key?>" draggable="true"><?=e($label)?></button>
                <?php endforeach; ?>
            </div>
        </section>
    </aside>
</form>
