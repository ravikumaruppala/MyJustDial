<?php
/* Two-panel form builder: field widgets on the left, saved-form preview on the right.
   Expects: $form, $fields (from loadBuilderFields), $fieldData, $isNewForm. */
$base = e($config['base_url']);
?>
<div class="fb-page">
    <div class="fb-actions-row">
        <a class="fb-btn fb-btn-back" href="<?= $base ?>/admin/toolbox/form-manager/index.php"><i class="fa fa-arrow-left"></i> Back</a>
        <div class="fb-actions-right">
            <button type="button" class="fb-btn fb-btn-outline" id="copyShortcode"><i class="fa fa-files-o"></i> Copy Shortcode</button>
            <button type="button" class="fb-btn fb-btn-dark" id="toggleFormSettings" aria-expanded="false"><i class="fa fa-cogs"></i> Edit Form Settings</button>
        </div>
    </div>

    <form id="formBuilder" method="post" action="<?= $base ?>/admin/toolbox/form-manager/save.php" onsubmit="return false;">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="form_id" value="<?= (int)$form['form_id'] ?>">
        <span id="shortcodePreview" hidden><?= e($form['short_code'] ?: '[form=' . $form['form_name'] . ']') ?></span>

        <input id="formNickname" name="form_nickname" type="hidden" value="<?= e($form['form_nickname']) ?>">
        <input id="formDescription" name="form_desc" type="hidden" value="<?= e($form['form_desc']) ?>">
        <input id="formTitle" name="form_title" type="hidden" value="<?= e($form['form_title']) ?>">
        <input id="formSystemName" type="hidden" value="<?= e($form['form_name']) ?>">

        <div class="fb-layout">
            <!-- LEFT: one widget per field, drag to reorder -->
            <section class="fb-left" aria-label="Form fields">
                <div class="fb-left-bar">
                    <span class="fb-left-title" id="fbFormName"><?= e($form['form_nickname']) ?></span>
                    <div class="fb-search"><i class="fa fa-search"></i><input id="fbSearch" type="search" placeholder="Search by Keyword" aria-label="Search by keyword"></div>
                    <button type="button" class="fb-save" id="fbSave">Save Changes</button>
                </div>
                <div class="fb-list" id="fbList"></div>
            </section>

            <!-- RIGHT: preview of the form as saved in the database -->
            <section class="fb-right" aria-label="Form preview">
                <div class="fb-preview-head">Form Preview</div>
                <div class="fb-preview-body" id="fbPreview"></div>
            </section>
        </div>
    </form>
    <div class="fb-toast" id="fbToast" role="status" aria-live="polite"></div>
</div>
<div class="fb-settings-backdrop" id="formSettingsModal" aria-hidden="true">
    <section class="fb-settings-modal" role="dialog" aria-modal="true" aria-labelledby="fbSettingsTitle">
        <header class="fb-settings-header">
            <h2 id="fbSettingsTitle">Edit Form Editor</h2>
            <button type="button" class="fb-settings-header-save" data-settings-save>Save Changes</button>
            <button type="button" class="fb-settings-close" id="closeFormSettings" aria-label="Close settings">&times; Close</button>
        </header>
        <div class="fb-settings-scroll">
            <div class="fb-settings-form-name">
                <label for="formNameInput"><span class="fb-star">*</span> Form Name</label>
                <input id="formNameInput" value="<?= e($form['form_title'] ?: $form['form_nickname']) ?>" maxlength="255">
            </div>
            <nav class="fb-settings-tabs" role="tablist" aria-label="Form settings categories">
                <button type="button" class="is-active" role="tab" aria-selected="true" aria-controls="settingsSubmission" data-settings-tab="settingsSubmission">Submission Settings</button>
                <button type="button" role="tab" aria-selected="false" aria-controls="settingsEmail" data-settings-tab="settingsEmail">Email Notifications</button>
                <button type="button" role="tab" aria-selected="false" aria-controls="settingsDeveloper" data-settings-tab="settingsDeveloper">Developer Settings</button>
            </nav>
            <div class="fb-settings-panel">
                <section id="settingsSubmission" class="fb-settings-tab-panel is-active" role="tabpanel">
                    <div class="fb-settings-grid">
                        <div class="fb-setting">
                            <label for="afterSubmit">What Happens After Form Submitted</label>
                            <div class="fb-setting-card">
                                <select id="afterSubmit">
                                    <option value="">Select An Option</option>
                                    <option value="success_popup">Display Success Pop-Up Message</option>
                                    <option value="success_alert">Display Success Alert Message</option>
                                    <option value="redirect">Redirect to Another Page</option>
                                    <option value="member_save">[Member Accounts Form] Save Member or Post Information</option>
                                </select>
                                <small>Select an action to perform after the form is submitted</small>
                            </div>
                        </div>
                        <div class="fb-setting">
                            <label for="successMessage">Success Message Text</label>
                            <div class="fb-setting-card">
                                <input id="successMessage" placeholder="Your Message Has Been Sent" maxlength="1000">
                                <small>If empty, the site's fallback success message is used. <a href="#" class="fb-settings-static-link" aria-disabled="true">here <i class="fa fa-external-link" aria-hidden="true"></i></a></small>
                            </div>
                        </div>
                    </div>
                </section>
                <section id="settingsEmail" class="fb-settings-tab-panel" role="tabpanel" hidden>
                    <h3 class="fb-settings-section-title">User Notifications</h3>
                    <div class="fb-settings-grid">
                        <div class="fb-setting">
                            <label>Email User After Submission</label>
                            <div class="fb-setting-card">
                                <label class="fb-settings-toggle"><input id="userNotification" type="checkbox"><span class="fb-settings-switch"></span><span class="fb-settings-toggle-text"></span></label>
                                <small>Send an email after this form is complete</small>
                            </div>
                        </div>
                        <div class="fb-setting">
                            <label for="userEmailTemplate">Email Template to Send</label>
                            <div class="fb-setting-card">
                                <select id="userEmailTemplate"></select>
                                <small>Email template that will be sent</small>
                            </div>
                        </div>
                    </div>
                    <h3 class="fb-settings-section-title">Admin Notifications</h3>
                    <div class="fb-settings-grid">
                        <div class="fb-setting">
                            <label>Email Website Admin After Submission</label>
                            <div class="fb-setting-card">
                                <label class="fb-settings-toggle"><input id="adminNotification" type="checkbox"><span class="fb-settings-switch"></span><span class="fb-settings-toggle-text"></span></label>
                                <small>Website Administrator will receive an email upon form submission</small>
                            </div>
                        </div>
                        <div class="fb-setting">
                            <label for="adminEmailTemplate">Email Template to Send</label>
                            <div class="fb-setting-card">
                                <select id="adminEmailTemplate"></select>
                                <small>Email template that will be sent to the administrator</small>
                            </div>
                        </div>
                        <div class="fb-setting fb-setting-full">
                            <label for="adminEmails">Enter Admin Email Addresses to Notify</label>
                            <div class="fb-setting-card">
                                <input id="adminEmails" type="text" placeholder="Enter Email Addresses">
                                <small>Enter admin email addresses to notify upon form submission</small>
                            </div>
                        </div>
                    </div>
                </section>
                <section id="settingsDeveloper" class="fb-settings-tab-panel" role="tabpanel" hidden>
                    <div class="fb-settings-grid">
                        <div class="fb-setting">
                            <label for="formVariable"><span class="fb-star">*</span> Form System Name</label>
                            <div class="fb-setting-card">
                                <input id="formVariable" maxlength="255" required>
                                <small>No spaces. Only input underscores and alphanumeric characters.</small>
                            </div>
                        </div>
                    </div>
                    <h3 class="fb-settings-section-title">Input Field Settings</h3>
                    <div class="fb-settings-grid">
                        <div class="fb-setting">
                            <label for="labelPosition">Field Label Position</label>
                            <div class="fb-setting-card">
                                <select id="labelPosition">
                                    <option value="above">Labels Above Inputs</option>
                                    <option value="left">Labels Left of Inputs</option>
                                </select>
                            </div>
                        </div>
                        <div class="fb-setting">
                            <label>Use Field Label as Placeholder Text?</label>
                            <div class="fb-setting-card">
                                <label class="fb-settings-toggle"><input id="labelAsPlaceholder" type="checkbox"><span class="fb-settings-switch"></span><span class="fb-settings-toggle-text"></span></label>
                                <small>Puts the Label text as the field placeholder text</small>
                            </div>
                        </div>
                        <div class="fb-setting">
                            <label for="inputCssClasses">&lt;input&gt; Field CSS Classes <span class="fb-settings-optional">(optional)</span></label>
                            <div class="fb-setting-card">
                                <input id="inputCssClasses" placeholder="form-control">
                                <small>Directly enter CSS classes that will apply to all input fields<br><strong>DO NOT ENTER class=</strong></small>
                            </div>
                        </div>
                    </div>
                    <h3 class="fb-settings-section-title">Form Settings</h3>
                    <div class="fb-settings-grid">
                        <div class="fb-setting">
                            <label for="formElementId">&lt;form&gt; Assign Unique ID <span class="fb-settings-optional">(optional)</span></label>
                            <div class="fb-setting-card">
                                <input id="formElementId" placeholder="Default ID is Form's System Name">
                                <small>Enter one ID that will be assigned to the &lt;form&gt; element<br><strong>DO NOT ENTER id=</strong></small>
                            </div>
                        </div>
                        <div class="fb-setting">
                            <label for="formCssClasses">&lt;form&gt; CSS Classes <span class="fb-settings-optional">(optional)</span></label>
                            <div class="fb-setting-card">
                                <input id="formCssClasses" placeholder="Enter CSS Classes">
                                <small>Directly enter CSS classes that will apply to the &lt;form&gt; element<br><strong>DO NOT ENTER class=</strong></small>
                            </div>
                        </div>
                        <div class="fb-setting">
                            <label for="formInlineStyles">&lt;form&gt; Inline Styles <span class="fb-settings-optional">(optional)</span></label>
                            <div class="fb-setting-card">
                                <input id="formInlineStyles" placeholder="example: color: red; font-size: 20px;">
                                <small>Directly enter inline styles that will apply to the &lt;form&gt; element<br><strong>DO NOT ENTER style=</strong></small>
                            </div>
                        </div>
                        <div class="fb-setting">
                            <label for="saveActionUrl">Save Action URL <span class="fb-settings-optional">(advanced)</span></label>
                            <div class="fb-setting-card">
                                <input id="saveActionUrl">
                                <small><strong>ADVANCED SETTING:</strong><br>Will modify the default action= attribute of the form</small>
                            </div>
                        </div>
                        <div class="fb-setting fb-setting-full">
                            <label for="replaceAfterSubmit">ID to Replace After Form Submitted</label>
                            <div class="fb-setting-card">
                                <input id="replaceAfterSubmit" placeholder="#main-content">
                                <small>Enter Target ID that will be replaced when form is submitted<br><strong>Only works when "Display Success Pop-Up Message" is enabled. Example value to enter: #myform</strong></small>
                            </div>
                        </div>
                    </div>
                    <h3 class="fb-settings-section-title">Database Settings</h3>
                    <div class="fb-settings-grid">
                        <div class="fb-setting">
                            <label for="formDatabaseTable"><span class="fb-star">*</span> What Database Table Should Submissions Post To?</label>
                            <div class="fb-setting-card">
                                <select id="formDatabaseTable"></select>
                                <small><strong>ADVANCED SETTING:</strong> Only modify if familiar with database tables.</small>
                            </div>
                        </div>
                        <div class="fb-setting">
                            <label for="formPrimaryKey">Primary Key</label>
                            <div class="fb-setting-card">
                                <input id="formPrimaryKey" placeholder="ID">
                                <small>Unique field identifier for this database table</small>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
        <footer class="fb-settings-footer"><button type="button" data-settings-save>Save Changes</button></footer>
    </section>
</div>
<script>
window.MJD_FIELD_GROUPS = <?= json_encode(formFieldGroups(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
window.MJD_FIELD_DATA = <?= json_encode($fieldData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
window.MJD_INITIAL_FIELDS = <?= json_encode($fields, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
window.MJD_FORM_SETTINGS = <?= json_encode($formSettings, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
window.MJD_EMAIL_TEMPLATES = <?= json_encode($emailTemplates, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
window.MJD_DATABASE_TABLES = <?= json_encode($databaseTables, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
window.MJD_FORM_TABLE = <?= json_encode((string)($formSettings['databaseTable'] ?? $form['form_table']), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
window.MJD_FORM_PRIMARY_KEY = <?= json_encode((string)$form['table_index'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
window.MJD_DATABASE_PRIMARY_KEYS = <?= json_encode($databasePrimaryKeys, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
window.MJD_IS_NEW_FORM = <?= $isNewForm ? 'true' : 'false' ?>;
window.MJD_SAVE_URL = <?= json_encode($config['base_url'] . '/admin/toolbox/form-manager/save.php') ?>;
window.MJD_PHP_PREVIEW_URL = <?= json_encode($config['base_url'] . '/admin/toolbox/form-manager/php-preview.php') ?>;
window.MJD_WIDGET_PREVIEW_URL = <?= json_encode($config['base_url'] . '/admin/toolbox/widget-manager/preview.php') ?>;
</script>
<script src="<?= $base ?>/assets/js/form-builder.js?v=<?= (int)filemtime(__DIR__ . '/../../../assets/js/form-builder.js') ?>"></script>
