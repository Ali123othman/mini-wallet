CREATE TABLE transactions (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    event_id       CHAR(32) NOT NULL UNIQUE,
    type           VARCHAR(20) NOT NULL,
    amount_cents   BIGINT NOT NULL,
    sender_id      INT NULL,
    sender_email   VARCHAR(150) NULL,
    receiver_id    INT NOT NULL,
    receiver_email VARCHAR(150) NOT NULL,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (sender_id), INDEX (receiver_id)
);
