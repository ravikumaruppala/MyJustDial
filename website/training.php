<?php
require __DIR__ . '/includes/bootstrap.php';

ob_start();
?>
<!-- Paste test HTML, widgets, and forms in this section. -->

[widget=formtesting]
<?php
$content = ob_get_clean();
$hasHeader = (bool)preg_match('/\[widget=\s*Public Site Header\s*\]/i', $content);
$hasFooter = (bool)preg_match('/\[widget=\s*Public Site Footer\s*\]/i', $content);
$requestedFrame = get_str('training_widget_frame');
$frameIndex = 0;
$frameDocument = null;
$wrapWidget = static function (string $name, string $html) use ($requestedFrame, &$frameIndex, &$frameDocument): string {
    if (in_array(strtolower($name), ['public site header', 'public site footer'], true)) return $html;

    $frameIndex++;
    if ($requestedFrame === '') {
        $query = http_build_query(array_replace($_GET, ['training_widget_frame' => $frameIndex]));
        return '<iframe class="training-widget-frame" title="' . e($name) . '" src="' . e(site_url('training.php?' . $query)) . '"></iframe>';
    }
    if ($requestedFrame !== (string)$frameIndex) return '';

    // Each test widget runs in its own document so its body and container styles stay local.
    $settings = json_encode([
        'formEndpoint' => site_url('form-submit.php'),
        'websiteBase' => rtrim(site_url(), '/'),
        'suggestionsUrl' => site_url('suggestions.php'),
    ], JSON_HEX_TAG);
    $frameDocument = '<!doctype html><html><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<base href="' . e(site_url()) . '">'
        . '<link rel="stylesheet" href="' . e(asset_url('css/website.css')) . '">'
        . '<style>html,body{height:auto!important;min-height:0!important}body{margin:0}'
        . '.mjd-database-widget{min-width:0;max-width:100%}'
        . '.mjd-database-widget :where(.container,img,video){max-inline-size:100%}</style>'
        . '</head><body>' . $html . '<script>window.MJD=' . $settings . ';'
        . 'document.querySelectorAll(".mjd-form .mjd-hp input[name=mjd_hp]").forEach(input => { input.type = "hidden"; });'
        . '</script>'
        . '<script src="' . e(asset_url('js/website.js')) . '"></script></body></html>';
    return '';
};
$renderOptions = ['allow_default_widgets' => true, 'wrap_widget' => $wrapWidget];
if ($requestedFrame !== '') {
    do_shortcodes($content, $renderOptions);
    if ($frameDocument === null) http_response_code(404);
    echo $frameDocument ?? '';
    return;
}

render_header(['title' => 'Training', 'show_header' => !$hasHeader]);
?>
<section class="container content-page">
    <?= do_shortcodes($content, $renderOptions) ?>
</section>
<script src="<?= e(asset_url('js/training.js')) ?>" defer></script>
<?php render_footer(!$hasFooter); ?>