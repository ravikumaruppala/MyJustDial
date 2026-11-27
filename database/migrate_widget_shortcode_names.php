<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/widget_helpers.php';

$widgets = $pdo->query("SELECT w.widget_id,w.widget_name,w.short_code,
    COALESCE((SELECT `value` FROM users_meta WHERE `database`='data_widgets' AND database_id=w.widget_id AND `key`='" . WIDGET_MANAGER_KIND_META . "' ORDER BY meta_id DESC LIMIT 1),'custom') AS manager_kind
    FROM data_widgets w ORDER BY w.widget_id")->fetchAll(PDO::FETCH_ASSOC);
$changes = [];
$finalCodeOwners = [];
$finalCodeLabels = [];
$widgetNames = [];

foreach ($widgets as $widget) {
    $widgetId = (int)$widget['widget_id'];
    $widgetNames[$widgetId] = (string)$widget['widget_name'];
    $oldCode = (string)$widget['short_code'];
    $newCode = $oldCode;
    if ($widget['manager_kind'] !== 'default') {
        $token = widget_shortcode_token((string)$widget['widget_name']);
        if ($token === '') {
            throw new RuntimeException('Widget #' . $widgetId . ' has a name that cannot be used in a shortcode.');
        }
        $newCode = '[widget=' . $token . ']';
        if ($newCode !== $oldCode) {
            $changes[] = ['id' => $widgetId, 'name' => (string)$widget['widget_name'], 'old' => $oldCode, 'new' => $newCode];
        }
    }
    if ($newCode !== '') {
        $codeKey = strtolower($newCode);
        $finalCodeOwners[$codeKey][] = $widgetId;
        $finalCodeLabels[$codeKey] = $newCode;
    }
}

foreach ($finalCodeOwners as $codeKey => $owners) {
    if (count($owners) > 1) {
        $conflicts = array_map(static function (int $widgetId) use ($widgetNames): string {
            return '#' . $widgetId . ' ' . $widgetNames[$widgetId];
        }, $owners);
        throw new RuntimeException('Shortcode collision for ' . $finalCodeLabels[$codeKey] . ' between ' . implode(', ', $conflicts) . '. No data was changed.');
    }
}

foreach ($changes as $change) {
    echo '#' . $change['id'] . ' ' . $change['name'] . ': ' . $change['old'] . ' -> ' . $change['new'] . PHP_EOL;
}
echo 'Widgets to update: ' . count($changes) . PHP_EOL;

if (!in_array('--apply', $argv, true)) {
    echo 'Dry run only. Re-run with --apply to update stored shortcodes.' . PHP_EOL;
    exit;
}

$findAliasOwners = $pdo->prepare("SELECT database_id FROM users_meta WHERE `database`='data_widgets' AND `key`=? AND `value`=? AND database_id<>? LIMIT 1");
$updateCode = $pdo->prepare('UPDATE data_widgets SET short_code=? WHERE widget_id=?');

$pdo->beginTransaction();
try {
    foreach ($changes as $change) {
        $oldCodeOwners = $finalCodeOwners[strtolower($change['old'])] ?? [];
        if (!$oldCodeOwners) {
            $findAliasOwners->execute([WIDGET_MANAGER_SHORTCODE_ALIAS_META, $change['old'], $change['id']]);
            if ($findAliasOwners->fetchColumn() === false) {
                add_widget_shortcode_alias($pdo, $change['id'], $change['old']);
            }
        }

        $updateCode->execute([$change['new'], $change['id']]);
    }

    $verify = $pdo->prepare('SELECT short_code FROM data_widgets WHERE widget_id=?');
    foreach ($changes as $change) {
        $verify->execute([$change['id']]);
        if ($verify->fetchColumn() !== $change['new']) {
            throw new RuntimeException('Shortcode migration verification failed for widget #' . $change['id'] . '.');
        }
    }
    $pdo->commit();
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $error;
}

echo 'Updated ' . count($changes) . ' widget shortcodes. Previous shortcodes remain usable where they do not conflict.' . PHP_EOL;
