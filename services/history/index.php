<?php
// HISTORY service: the list of past operations. Owns history_db.
require __DIR__ . '/../lib.php';

switch (route()) {
    case 'GET /health':
        query('SELECT 1');
        respond(['status' => 'ok']);

    case 'POST /internal/events':        // used by the wallet service only
        requireInternal();
        $e = input();
        // event_id is unique, so a retried event is not stored twice.
        query('INSERT INTO transactions (event_id, type, amount_cents, sender_id, sender_email, receiver_id, receiver_email)
               VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE event_id = event_id',
              [$e['event_id'], $e['type'], $e['amount_cents'], $e['sender_id'], $e['sender_email'],
               $e['receiver_id'], $e['receiver_email']]);
        respond(['stored' => true]);

    case 'GET /api/history':
        $me = currentUser();
        $rows = query('SELECT type, amount_cents, sender_id, sender_email, receiver_email, created_at
                       FROM transactions WHERE sender_id = ? OR receiver_id = ? ORDER BY id DESC LIMIT 50',
                      [$me['id'], $me['id']])->get_result()->fetch_all(MYSQLI_ASSOC);
        respond(['items' => array_map(function ($r) use ($me) {
            $sent = (int) $r['sender_id'] === $me['id'];
            return [
                'date' => $r['created_at'],
                'text' => $r['type'] === 'deposit' ? 'Deposit'
                        : ($sent ? 'Sent to ' . $r['receiver_email'] : 'Received from ' . $r['sender_email']),
                'amount' => ($sent ? '-' : '+') . number_format($r['amount_cents'] / 100, 2, '.', ''),
            ];
        }, $rows)]);

    default:
        respond(['error' => 'Not found'], 404);
}
