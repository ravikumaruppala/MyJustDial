<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/web_pages.php';
ensure_web_pages($pdo);

$builderPath = '/admin/web-pages.php';
$builderUrl = $config['base_url'] . $builderPath;
$mode = (string)($_GET['mode'] ?? '');
$id = max(0, (int)($_POST['page_id'] ?? $_GET['id'] ?? 0));
$errors = [];
$values = web_page_values();
$record = null;
$builtinKey = (string)($_GET['builtin'] ?? '');
$builtin = web_page_builtins()[$builtinKey] ?? null;

if ($builtin) {
    $record = web_page_builtin_record($pdo, $builtinKey);
    $id = (int)($record['page_id'] ?? 0);
    $values = $record ? array_intersect_key($record, $values) : array_replace($values, [
        'slug'=>'mjd-builtin-' . $builtinKey, 'name'=>$builtin['name'], 'status'=>'published',
    ]);
} elseif ($id > 0) {
    $query = $pdo->prepare("SELECT * FROM website_pages WHERE page_id=? AND slug NOT LIKE 'mjd-builtin-%'");
    $query->execute([$id]);
    $record = $query->fetch();
    if (!$record) {
        flash('warning', 'Web page not found.');
        redirect($builderPath);
    }
    $values = array_intersect_key($record, $values);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string)($_POST['action'] ?? '');
    $rowCommand = (string)($_POST['row_action'] ?? '');
    if (preg_match('/^delete:([1-9][0-9]*)$/D', $rowCommand, $rowAction)) {
        $action = 'delete';
        $id = (int)$rowAction[1];
    }
    if (preg_match('/^clone:([a-z0-9]+)$/D', $rowCommand, $rowAction)) {
        $action = 'clone';
        $cloneSource = $rowAction[1];
    }
    if ($action === 'save') {
        $mode = 'edit';
        foreach ($values as $key => $default) {
            $values[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : $default;
        }
        $values['slug'] = strtolower(trim($values['slug'], '/'));
        if ($builtin) {
            $values = array_replace($values, ['slug'=>'mjd-builtin-' . $builtinKey, 'status'=>'published', 'access_level'=>'public']);
        } elseif (str_starts_with($values['slug'], 'mjd-builtin-')) {
            $errors[] = 'Choose another page URL. This prefix is reserved for built-in pages.';
        }
        $limits = ['name'=>180, 'heading'=>255, 'subtitle'=>255, 'hero_title'=>255, 'hero_text'=>500,
            'hero_image'=>1000, 'seo_title'=>180, 'seo_description'=>320];
        foreach ($limits as $key => $limit) {
            if (mb_strlen($values[$key]) > $limit) $errors[] = 'Keep ' . str_replace('_', ' ', $key) . " within $limit characters.";
        }
        if ($values['name'] === '') $errors[] = 'Enter an internal page name.';
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $values['slug']) || strlen($values['slug']) > 120) {
            $errors[] = 'Enter a page URL using letters, numbers, and single hyphens.';
        } elseif (!$builtin && file_exists(__DIR__ . '/../website/' . $values['slug'])) {
            $errors[] = 'That page URL is already in use.';
        }
        if ($values['hero_image'] !== '' && !web_page_safe_url($values['hero_image'])) $errors[] = 'Enter a valid hero image URL.';
        foreach (['page_type'=>['page','landing'], 'access_level'=>['public','members'], 'status'=>['draft','published']] as $key=>$options) {
            if (!in_array($values[$key], $options, true)) $errors[] = 'Choose a valid ' . str_replace('_', ' ', $key) . '.';
        }
        if (strlen($values['content']) > 500000) $errors[] = 'Page content must be under 500 KB.';
        $values['content'] = web_page_clean_html(substr($values['content'], 0, 500000));
        if (!$errors) {
            $columns = array_keys($values);
            $assignments = implode(', ', array_map(static fn(string $key): string => $key . '=:' . $key, $columns));
            try {
                if ($record) {
                    $pdo->prepare("UPDATE website_pages SET $assignments WHERE page_id=:page_id")->execute($values + ['page_id'=>$id]);
                } else {
                    $pdo->prepare("INSERT INTO website_pages SET $assignments")->execute($values);
                    $id = (int)$pdo->lastInsertId();
                }
                flash('success', 'Web page saved.');
                redirect($builderPath . '?mode=edit' . ($builtin ? '&builtin=' . $builtinKey : '&id=' . $id));
            } catch (PDOException $exception) {
                if ((int)($exception->errorInfo[1] ?? 0) !== 1062) throw $exception;
                $errors[] = 'That page URL is already in use.';
            }
        }
    } elseif ($action === 'clone' && isset($cloneSource)) {
        $source = null;
        if (isset(web_page_builtins()[$cloneSource])) {
            $metadata = web_page_builtins()[$cloneSource];
            $source = web_page_builtin_record($pdo, $cloneSource) ?? ['name'=>$metadata['name']];
            $source['slug'] = $cloneSource;
        } elseif (ctype_digit($cloneSource)) {
            $query = $pdo->prepare("SELECT * FROM website_pages WHERE page_id=? AND slug NOT LIKE 'mjd-builtin-%'");
            $query->execute([(int)$cloneSource]);
            $source = $query->fetch();
        }
        if (!$source) {
            flash('warning', 'Web page not found.');
            redirect($builderPath);
        }
        $newId = web_page_clone_draft($pdo, $source);
        flash('success', 'Page cloned as a draft.');
        redirect($builderPath . '?mode=edit&id=' . $newId);
    } elseif (in_array($action, ['publish','draft','delete'], true)) {
        $ids = $id ? [$id] : array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), static fn(int $value): bool => $value > 0)));
        if (!$ids) {
            flash('warning', 'Select at least one page.');
        } else {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            if ($action === 'delete') {
                $pdo->prepare("DELETE FROM website_pages WHERE page_id IN ($placeholders) AND slug NOT LIKE 'mjd-builtin-%'")->execute($ids);
            } else {
                $pdo->prepare("UPDATE website_pages SET status=? WHERE page_id IN ($placeholders) AND slug NOT LIKE 'mjd-builtin-%'")
                    ->execute(array_merge([$action === 'publish' ? 'published' : 'draft'], $ids));
            }
            flash('success', 'Selected web pages updated.');
        }
        redirect($builderPath);
    } else {
        http_response_code(400);
        exit('Unknown web page action.');
    }
}

$pageTitle = $mode === 'edit' ? ($builtin || $id ? 'Edit Web Page' : 'New Web Page') : 'Web Page Builder';
$activeMenu = 'web-pages';
$extraHead = '';
if ($mode === 'edit') {
    $extraHead = '<link rel="stylesheet" href="' . e($config['base_url']) . '/assets/vendor/ckeditor5/ckeditor5.css">';
}
$extraHead .= '<link rel="stylesheet" href="' . e($config['base_url']) . '/assets/css/web-pages.css?v=' . filemtime(__DIR__ . '/../assets/css/web-pages.css') . '">';
require __DIR__ . '/../includes/header.php';
?>
<section class="wp-admin">
<?php if ($mode === 'edit'): ?>
    <?php require __DIR__ . '/../includes/web_page_editor.php'; ?>
<?php else:
    $search = trim((string)($_GET['q'] ?? ''));
    $access = (string)($_GET['access'] ?? '');
    $type = (string)($_GET['type'] ?? '');
    $sort = (string)($_GET['sort'] ?? 'oldest');
    $builtins = web_page_builtins();
    $corePages = [];
    $customPages = [];
    $savedPages = $pdo->query('SELECT page_id, slug, name, heading, hero_image, page_type, access_level, status, updated_at FROM website_pages ORDER BY page_id')->fetchAll();
    $bySlug = array_column($savedPages, null, 'slug');
    foreach ($builtins as $key => $metadata) {
        $saved = $bySlug['mjd-builtin-' . $key] ?? [];
        $corePages[] = $saved + ['builtin'=>$key, 'name'=>$metadata['name'], 'heading'=>'', 'hero_image'=>'',
            'slug'=>$metadata['file'], 'page_type'=>'page', 'access_level'=>'public', 'status'=>'published', 'updated_at'=>null];
    }
    foreach ($savedPages as $saved) {
        if (!str_starts_with($saved['slug'], 'mjd-builtin-')) $customPages[] = $saved;
    }
    $pages = array_merge($corePages, $customPages);
    if ($sort === 'newest') $pages = array_reverse($pages);
    $pages = array_filter($pages, static function (array $page) use ($search, $access, $type): bool {
        $path = isset($page['builtin']) ? web_page_builtins()[$page['builtin']]['file'] : $page['slug'];
        return ($access === '' || $access === $page['access_level'])
            && ($type === '' || $type === $page['page_type'])
            && ($search === '' || mb_stripos($page['name'] . ' ' . $page['heading'] . ' ' . $path, $search) !== false);
    });
?>
    <header class="wp-heading wp-catalog-heading">
        <div class="wp-catalog-summary"><i class="fa fa-info-circle" aria-hidden="true"></i><h1>Web Page Builder</h1><p>– Create and manage individual static web pages and landing pages</p></div>
        <a class="wp-primary" href="<?=e($builderUrl)?>?mode=edit"><i class="fa fa-plus" aria-hidden="true"></i> New Web Page</a>
    </header>
    <div class="wp-panel wp-catalog">
        <div class="wp-catalog-toolbar">
            <form method="post" action="<?=e($builderUrl)?>" id="wp-bulk">
                <input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>">
                <select name="action" aria-label="Bulk action">
                    <option value="">Bulk actions</option><option value="publish">Publish</option><option value="draft">Move to draft</option><option value="delete">Delete</option>
                </select>
                <button class="wp-button">Apply</button>
            </form>
            <form method="get" class="wp-filters">
                <select name="access" aria-label="Filter by access">
                    <option value="">Filter by access</option><option value="public" <?=$access === 'public' ? 'selected' : ''?>>Public</option><option value="members" <?=$access === 'members' ? 'selected' : ''?>>Members only</option>
                </select>
                <select name="type" aria-label="Filter by page type">
                    <option value="">Filter by type</option><option value="page" <?=$type === 'page' ? 'selected' : ''?>>Static page</option><option value="landing" <?=$type === 'landing' ? 'selected' : ''?>>Landing page</option>
                </select>
                <select name="sort" aria-label="Page order">
                    <option value="oldest">Page ID: low to high</option><option value="newest" <?=$sort === 'newest' ? 'selected' : ''?>>Page ID: high to low</option>
                </select>
                <div class="wp-search"><input name="q" value="<?=e($search)?>" placeholder="Search by keyword" aria-label="Search pages"><button type="submit" class="wp-button" aria-label="Search"><i class="fa fa-search" aria-hidden="true"></i></button></div>
            </form>
        </div>
        <div class="wp-table-scroll">
            <table class="wp-table">
                <thead><tr><th scope="col"><input type="checkbox" id="wp-select-all" aria-label="Select all custom pages"></th><th scope="col">Actions</th><th scope="col">Preview</th><th scope="col">Page Details</th><th scope="col">Permalink</th></tr></thead>
                <tbody>
                <?php foreach ($pages as $page):
                    $key = $page['builtin'] ?? '';
                    $pageId = (int)($page['page_id'] ?? 0);
                    $url = $key ? $config['base_url'] . '/website/' . $builtins[$key]['file'] : web_page_url($page['slug']);
                    $previewUrl = $key ? $url : $url . '?preview=1';
                    $isPublic = $page['status'] === 'published' && $page['access_level'] === 'public';
                    $viewUrl = $isPublic ? $url : $previewUrl;
                    $editUrl = $builderUrl . '?mode=edit' . ($key ? '&builtin=' . $key : '&id=' . $pageId);
                    $icon = $key ? $builtins[$key]['icon'] : ($page['page_type'] === 'landing' ? 'flag-o' : 'file-text-o');
                ?>
                    <tr>
                        <td><?php if (!$key): ?><input form="wp-bulk" name="ids[]" type="checkbox" value="<?=$pageId?>" aria-label="Select <?=e($page['name'])?>"><?php endif; ?></td>
                        <td>
                            <div class="wp-row-actions">
                                <a class="wp-button wp-edit" href="<?=e($editUrl)?>">Edit</a>
                                <details class="wp-row-menu">
                                    <summary class="wp-button">Actions</summary>
                                    <div class="wp-row-options">
                                        <a href="<?=e($viewUrl)?>" target="_blank" rel="noopener"><i class="fa fa-external-link" aria-hidden="true"></i> <?=$isPublic ? 'View Page' : 'Preview Page'?></a>
                                        <button type="submit" form="wp-bulk" name="row_action" value="clone:<?=e($key ?: $pageId)?>"><i class="fa fa-copy" aria-hidden="true"></i> Clone Page</button>
                                        <button type="submit" class="wp-row-delete" form="wp-bulk" name="row_action" value="delete:<?=$pageId?>" <?=$key ? 'disabled title="Built-in pages cannot be deleted"' : ''?>><i class="fa fa-times" aria-hidden="true"></i> Delete</button>
                                    </div>
                                </details>
                            </div>
                        </td>
                        <td>
                            <a class="wp-thumbnail" href="<?=e($previewUrl)?>" target="_blank" rel="noopener" aria-label="Preview <?=e($page['name'])?>">
                                <?php if (web_page_safe_url($page['hero_image'])): ?><img src="<?=e($page['hero_image'])?>" loading="lazy" alt=""><?php else: ?><i class="fa fa-<?=$icon?>" aria-hidden="true"></i><?php endif; ?>
                            </a>
                        </td>
                        <td>
                            <a class="wp-page-name" href="<?=e($editUrl)?>"><?=e($page['name'])?></a>
                            <small><?=$key ? 'Built-in page' : 'Page ID #' . $pageId?>
                            <?php if ($page['updated_at']): ?> &middot; Updated <?=e(date('d M Y', strtotime($page['updated_at'])))?><?php endif; ?></small>
                            <small><?= $page['status'] === 'published' ? 'Published' : 'Draft' ?> &middot; <?= $page['access_level'] === 'members' ? 'Members only' : 'Public' ?></small>
                        </td>
                        <td>
                            <div class="wp-link-cell">
                                <button type="button" class="wp-copy" data-copy-page="<?=e($url)?>" aria-label="Copy permalink"><i class="fa fa-copy" aria-hidden="true"></i></button>
                                <a href="<?=e($viewUrl)?>" target="_blank" rel="noopener" <?=$isPublic ? '' : 'title="Open admin preview"'?>><?=e($url)?></a>
                                <span class="wp-type"><?= $page['page_type'] === 'landing' ? 'Landing page' : 'Static page' ?></span>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$pages): ?><tr><td colspan="5" class="wp-empty">No pages match your filters.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="wp-catalog-footer"><?=count($pages)?> <?=count($pages) === 1 ? 'page' : 'pages'?><span id="wp-list-status" role="status"></span></div>
    </div>
<?php endif; ?>
</section>
<script src="<?=e($config['base_url'])?>/assets/js/web-pages.js?v=<?=filemtime(__DIR__ . '/../assets/js/web-pages.js')?>" defer></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
