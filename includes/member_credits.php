<?php

function ensure_member_credit_tables(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS member_credit_balances (
        user_id INT NOT NULL PRIMARY KEY,
        balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS member_credit_history (
        credit_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        admin_id INT NULL,
        amount DECIMAL(12,2) NOT NULL,
        balance_after DECIMAL(12,2) NOT NULL,
        description VARCHAR(500) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY ix_member_credit_user (user_id, credit_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function member_credit_balance(PDO $pdo, int $userId): float {
    $q = $pdo->prepare('SELECT balance FROM member_credit_balances WHERE user_id=? LIMIT 1');
    $q->execute([$userId]);
    return (float)($q->fetchColumn() ?: 0);
}

function adjust_member_credit(PDO $pdo, int $userId, ?int $adminId, float $amount, string $action, string $note): void {
    if ($amount <= 0 || !is_finite($amount)) throw new InvalidArgumentException('Enter a valid credit amount greater than zero.');
    if (!in_array($action, ['add','deduct'], true)) throw new InvalidArgumentException('Choose Add Credits or Deduct Credits.');
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT IGNORE INTO member_credit_balances (user_id,balance) VALUES (?,0.00)')->execute([$userId]);
        $q = $pdo->prepare('SELECT balance FROM member_credit_balances WHERE user_id=? FOR UPDATE');
        $q->execute([$userId]);
        $balance = (float)$q->fetchColumn();
        $change = round($action === 'add' ? $amount : -$amount, 2);
        $newBalance = round($balance + $change, 2);
        if ($newBalance < 0) throw new InvalidArgumentException('The member does not have enough credits for this deduction.');
        $pdo->prepare('UPDATE member_credit_balances SET balance=? WHERE user_id=?')->execute([number_format($newBalance,2,'.',''),$userId]);
        $description = trim($note);
        if ($description === '') $description = $action === 'add' ? 'Credits added by administrator' : 'Credits deducted by administrator';
        $pdo->prepare('INSERT INTO member_credit_history (user_id,admin_id,amount,balance_after,description) VALUES (?,?,?,?,?)')
            ->execute([$userId,$adminId,$change,number_format($newBalance,2,'.',''),$description]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
