<?php
// WALLET service: balances, deposits, transfers. Owns wallet_db.
require __DIR__ . '/../lib.php';

// Accepts "25" or "25.50" and returns cents, so money is never a float in the database.
function cents(array $in): int {
    $raw = is_scalar($in['amount'] ?? null) ? (string) $in['amount'] : '';
    if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $raw) || (float) $raw <= 0) {
        respond(['error' => 'Enter an amount above 0 (max 2 decimals)'], 400);
    }
    return (int) round((float) $raw * 100);
}

function ensureWallet(int $id): void {
    query('INSERT IGNORE INTO wallets (user_id) VALUES (?)', [$id]);
}

// The event is saved in the same DB transaction as the money change...
function record(?int $from, ?string $fromEmail, int $to, string $toEmail, int $cents, string $type): void {
    query('INSERT INTO outbox (payload) VALUES (?)', [json_encode([
        'event_id' => bin2hex(random_bytes(16)), 'type' => $type, 'amount_cents' => $cents,
        'sender_id' => $from, 'sender_email' => $fromEmail,
        'receiver_id' => $to, 'receiver_email' => $toEmail,
    ])]);
}

// ...and delivered to the history service afterwards. If it is down, it is retried later.
function deliver(): void {
    $rows = query('SELECT id, payload FROM outbox ORDER BY id LIMIT 20')->get_result()->fetch_all(MYSQLI_ASSOC);
    foreach ($rows as $row) {
        [$status] = callService('POST', env('HISTORY_URL') . '/internal/events', json_decode($row['payload'], true));
        if ($status !== 200) return;
        query('DELETE FROM outbox WHERE id = ?', [$row['id']]);
    }
}

switch (route()) {
    case 'GET /health':
        query('SELECT 1');
        respond(['status' => 'ok']);

    case 'GET /api/wallet/balance':
        $me = currentUser();
        ensureWallet($me['id']);
        deliver();
        $row = query('SELECT balance_cents FROM wallets WHERE user_id = ?', [$me['id']])->get_result()->fetch_assoc();
        respond(['balance' => number_format($row['balance_cents'] / 100, 2, '.', '')]);

    case 'POST /api/wallet/deposit':     // simulated top-up
        $me = currentUser();
        $amount = cents(input());
        ensureWallet($me['id']);
        db()->begin_transaction();
        query('UPDATE wallets SET balance_cents = balance_cents + ? WHERE user_id = ?', [$amount, $me['id']]);
        record(null, null, $me['id'], $me['email'], $amount, 'deposit');
        db()->commit();
        deliver();
        respond(['message' => 'Deposit done']);

    case 'POST /api/wallet/transfer':
        $me = currentUser();
        $in = input();
        $amount = cents($in);
        [$status, $to] = callService('GET', env('USERS_URL') . '/internal/users?email=' . urlencode(text($in, 'to')));
        if ($status === 404) respond(['error' => 'No user with that email'], 404);
        if ($status !== 200) respond(['error' => 'Users service unavailable, try again'], 503);
        if ((int) $to['id'] === $me['id']) respond(['error' => 'You cannot send money to yourself'], 400);

        ensureWallet($me['id']);
        ensureWallet((int) $to['id']);
        db()->begin_transaction();
        // The WHERE clause checks and debits in one step, so the balance cannot go negative.
        $debit = query('UPDATE wallets SET balance_cents = balance_cents - ? WHERE user_id = ? AND balance_cents >= ?',
                       [$amount, $me['id'], $amount]);
        if ($debit->affected_rows !== 1) {
            db()->rollback();
            respond(['error' => 'Insufficient balance'], 400);
        }
        query('UPDATE wallets SET balance_cents = balance_cents + ? WHERE user_id = ?', [$amount, $to['id']]);
        record($me['id'], $me['email'], (int) $to['id'], $to['email'], $amount, 'transfer');
        db()->commit();
        deliver();
        respond(['message' => 'Money sent']);

    default:
        respond(['error' => 'Not found'], 404);
}
