<?php
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/../includes/web_pages.php';

$slug = isset($_SERVER['PATH_INFO']) ? ltrim($_SERVER['PATH_INFO'], '/') : get_str('slug');
$preview = get_str('preview') === '1' && !empty($_SESSION['admin_id']);
$page = null;
if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) && !str_starts_with($slug, 'mjd-builtin-') && strlen($slug) <= 120 && tableExists($pdo, 'website_pages')) {
    $sql = 'SELECT * FROM website_pages WHERE slug=?';
    if (!$preview) $sql .= " AND status='published'";
    $query = $pdo->prepare($sql);
    $query->execute([$slug]);
    $page = $query->fetch();
}
if ($preview || ($page && $page['access_level'] === 'members')) {
    header('Cache-Control: private, no-store');
}
if (!$page) {
    http_response_code(404);
    render_header(['title'=>'Page Not Found']);
    echo '<section class="container content-page"><h1>Page not found</h1></section>';
    render_footer();
    exit;
}
if (!$preview && $page['access_level'] === 'members' && !current_member()) {
    http_response_code(403);
    render_header(['title'=>'Members Only']);
    echo '<section class="container content-page"><h1>Members only</h1><p><a href="' . e(site_url('member-login.php')) . '">Sign in</a> to view this page.</p></section>';
    render_footer();
    exit;
}

$title = $page['heading'] ?: $page['name'];
render_header([
    'title'=>$page['seo_title'] ?: $title,
    'description'=>$page['seo_description'] ?: $page['subtitle'],
    'extra_head'=>$preview ? '<meta name="robots" content="noindex">' : '',
]);
$content = web_page_render_body($page['content']);
?>
<article class="container content-page wp-public<?= $page['page_type'] === 'landing' ? ' wp-public-landing' : '' ?>">
    <?php if ($preview): ?><p class="wp-preview-flag">Admin preview · <?=e(ucfirst($page['status']))?></p><?php endif; ?>
    <?php if ($page['hero_title'] !== '' || $page['hero_text'] !== '' || $page['hero_image'] !== ''): ?>
        <section class="wp-public-hero">
            <?php if (web_page_safe_url($page['hero_image'])): ?><img src="<?=e($page['hero_image'])?>" alt=""><?php endif; ?>
            <?php if ($page['hero_title'] !== ''): ?><p class="wp-public-hero-title"><?=e($page['hero_title'])?></p><?php endif; ?>
            <?php if ($page['hero_text'] !== ''): ?><p><?=e($page['hero_text'])?></p><?php endif; ?>
        </section>
    <?php endif; ?>
    <h1><?=e($title)?></h1>
    <?php if ($page['subtitle'] !== ''): ?><h2 class="wp-public-subtitle"><?=e($page['subtitle'])?></h2><?php endif; ?>
    <div class="wp-public-body"><?=$content?></div>
</article>
<?php render_footer(); ?>
