CREATE TABLE wallet_pass (
    pass_type VARCHAR(255) NOT NULL,
    serial VARCHAR(64) NOT NULL,
    token_key VARCHAR(64) NOT NULL,
    change_number BIGINT NOT NULL,
    changed_at DATETIME NOT NULL,
    PRIMARY KEY (pass_type, serial)
) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;

CREATE TABLE wallet_device (
    device VARCHAR(255) NOT NULL PRIMARY KEY,
    push_token VARCHAR(255) NOT NULL,
    INDEX wallet_device_push_token (push_token)
) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;

CREATE TABLE wallet_registration (
    device VARCHAR(255) NOT NULL,
    pass_type VARCHAR(255) NOT NULL,
    serial VARCHAR(64) NOT NULL,
    PRIMARY KEY (device, pass_type, serial),
    FOREIGN KEY (device) REFERENCES wallet_device (device) ON DELETE CASCADE,
    FOREIGN KEY (pass_type, serial) REFERENCES wallet_pass (pass_type, serial) ON DELETE CASCADE
) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;

CREATE TABLE wallet_counter (number BIGINT NOT NULL);

INSERT INTO wallet_counter (number) VALUES (0);
