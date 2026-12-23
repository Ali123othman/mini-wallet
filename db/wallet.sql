CREATE TABLE wallets (
    user_id       INT PRIMARY KEY,          -- id from the users service (no cross-database key)
    balance_cents BIGINT NOT NULL DEFAULT 0
);
CREATE TABLE outbox (
    id      INT AUTO_INCREMENT PRIMARY KEY,
    payload TEXT NOT NULL
);
