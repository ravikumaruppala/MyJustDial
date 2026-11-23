<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../includes/bootstrap.php';

$defaultCount = (int)$pdo->query(
    "SELECT COUNT(*) FROM users_meta WHERE `database`='data_widgets' AND `key`='" . WIDGET_MANAGER_KIND_META . "' AND `value`='default'"
)->fetchColumn();
if ($defaultCount > 0) {
    throw new RuntimeException('Default widget records must remain in data_widgets_rel before IDs can be resequenced.');
}

$references = $pdo->query(
    "SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.key_column_usage
     WHERE referenced_table_schema=DATABASE() AND referenced_table_name='data_widgets'"
)->fetchAll(PDO::FETCH_ASSOC);
if ($references) {
    throw new RuntimeException('A foreign-key reference to data_widgets exists; refusing to change widget IDs.');
}

$widgetIdColumns = $pdo->query(
    "SELECT TABLE_NAME,DATA_TYPE FROM information_schema.columns
     WHERE table_schema=DATABASE() AND COLUMN_NAME='widget_id' AND TABLE_NAME<>'data_widgets'"
)->fetchAll(PDO::FETCH_ASSOC);
foreach ($widgetIdColumns as $column) {
    if ($column['TABLE_NAME'] !== 'data_widgets_rel' || !in_array(strtolower((string)$column['DATA_TYPE']), ['char', 'varchar', 'text', 'tinytext', 'mediumtext', 'longtext'], true)) {
        throw new RuntimeException('An unsupported widget_id reference exists in ' . $column['TABLE_NAME'] . '.');
    }
}

$widgets = $pdo->query('SELECT widget_id,widget_name FROM data_widgets ORDER BY widget_id')->fetchAll(PDO::FETCH_ASSOC);
$oldIds = array_map(static function (array $widget): int {
    return (int)$widget['widget_id'];
}, $widgets);
$mapping = [];
foreach ($oldIds as $index => $oldId) {
    $mapping[$oldId] = $index + 1;
}

$targetIds = $mapping ? range(1, count($mapping)) : [];
$missingTargetIds = array_values(array_diff($targetIds, $oldIds));
$orphanMetaCount = 0;
if ($missingTargetIds) {
    $placeholders = implode(',', array_fill(0, count($missingTargetIds), '?'));
    $orphanStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM users_meta WHERE `database`='data_widgets' AND database_id IN ($placeholders)"
    );
    $orphanStmt->execute($missingTargetIds);
    $orphanMetaCount = (int)$orphanStmt->fetchColumn();
}

echo 'Widget ID map:' . PHP_EOL;
foreach ($widgets as $widget) {
    $oldId = (int)$widget['widget_id'];
    echo $oldId . ' -> ' . $mapping[$oldId] . "\t" . $widget['widget_name'] . PHP_EOL;
}
echo 'Orphan metadata rows to remove at target IDs: ' . $orphanMetaCount . PHP_EOL;

if (!in_array('--apply', $argv, true)) {
    echo 'Dry run only. Re-run with --apply to resequence IDs.' . PHP_EOL;
    exit;
}

$maxId = $oldIds ? max($oldIds) : 0;
$maxMetaId = (int)$pdo->query("SELECT COALESCE(MAX(database_id),0) FROM users_meta WHERE `database`='data_widgets'")->fetchColumn();
$tempBase = max($maxId, $maxMetaId) + 100000;
$tempIds = [];
foreach ($mapping as $newId) {
    $tempIds[] = $tempBase + $newId;
}
if ($tempIds) {
    $placeholders = implode(',', array_fill(0, count($tempIds), '?'));
    $collision = $pdo->prepare(
        "SELECT COUNT(*) FROM users_meta WHERE `database`='data_widgets' AND database_id IN ($placeholders)"
    );
    $collision->execute($tempIds);
    if ((int)$collision->fetchColumn() > 0) {
        throw new RuntimeException('Temporary metadata IDs are already in use; refusing to resequence.');
    }
}
$pdo->beginTransaction();
try {
    if ($missingTargetIds) {
        $placeholders = implode(',', array_fill(0, count($missingTargetIds), '?'));
        $deleteOrphans = $pdo->prepare(
            "DELETE FROM users_meta WHERE `database`='data_widgets' AND database_id IN ($placeholders)"
        );
        $deleteOrphans->execute($missingTargetIds);
    }

    $stageWidget = $pdo->prepare('UPDATE data_widgets SET widget_id=? WHERE widget_id=?');
    $stageMeta = $pdo->prepare("UPDATE users_meta SET database_id=? WHERE `database`='data_widgets' AND database_id=?");
    foreach ($mapping as $oldId => $newId) {
        $temporaryId = $tempBase + $newId;
        $stageWidget->execute([$temporaryId, $oldId]);
        $stageMeta->execute([$temporaryId, $oldId]);
    }

    $finishWidget = $pdo->prepare('UPDATE data_widgets SET widget_id=? WHERE widget_id=?');
    $finishMeta = $pdo->prepare("UPDATE users_meta SET database_id=? WHERE `database`='data_widgets' AND database_id=?");
    foreach ($mapping as $oldId => $newId) {
        $temporaryId = $tempBase + $newId;
        $finishWidget->execute([$newId, $temporaryId]);
        $finishMeta->execute([$newId, $temporaryId]);
    }
    $pdo->commit();
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $error;
}

$nextId = count($mapping) + 1;
$pdo->exec('ALTER TABLE data_widgets AUTO_INCREMENT=' . $nextId);
$actualIds = $pdo->query('SELECT widget_id FROM data_widgets ORDER BY widget_id')->fetchAll(PDO::FETCH_COLUMN);
foreach ($actualIds as $index => $actualId) {
    if ((int)$actualId !== $index + 1) {
        throw new RuntimeException('Widget ID verification failed after resequencing.');
    }
}
$tableStatus = $pdo->query("SHOW TABLE STATUS LIKE 'data_widgets'")->fetch(PDO::FETCH_ASSOC);
if (!$tableStatus || (int)$tableStatus['Auto_increment'] !== $nextId) {
    throw new RuntimeException('The next widget ID did not reset to the expected sequence.');
}
echo 'Resequenced ' . count($mapping) . ' widgets. Next widget ID: ' . $nextId . PHP_EOL;
