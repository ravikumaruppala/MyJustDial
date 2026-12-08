<?php
/**
 * Shortcodes.
 * Type [form=form_name] in any page text (or inside a blog article's content) and
 * do_shortcodes() replaces it with the form built in Admin > Toolbox > Form Manager.
 */

/** Replace every [form=name] in $content with the rendered form. */
function do_shortcodes(string $content, array $options = []): string {
    $content = preg_replace_callback('/\[form=([A-Za-z0-9_\-]+)\]/', static function (array $m) use ($options): string {
        return render_form($m[1], $options);
    }, $content);
    $pdo = null;
    try { $pdo = $GLOBALS['pdo'] ?? null; } catch (Throwable $e) { $pdo = null; }
    if ($pdo instanceof PDO) {
        require_once __DIR__ . '/../../includes/sidebar_manager.php';
        require_once __DIR__ . '/../../includes/menu_manager.php';
        $content = preg_replace_callback('/\[sidebar=([^\]\r\n]+)\]/', static function (array $m) use ($pdo): string {
            return render_database_sidebar($pdo, trim($m[1]));
        }, $content);
        $content = render_menu_shortcodes($pdo, $content);
        $allowDefaultWidgets = !empty($options['allow_default_widgets']);
        $wrapWidget = $options['wrap_widget'] ?? null;
        $content = preg_replace_callback('/\[widget=([^\]\r\n]+)\]/', static function (array $m) use ($pdo, $allowDefaultWidgets, $wrapWidget): string {
            $name = trim($m[1]);
            $html = render_database_widget($pdo, $name, [], $allowDefaultWidgets);
            return $html !== '' && $wrapWidget ? $wrapWidget($name, $html) : $html;
        }, $content);
    }
    return $content;
}
