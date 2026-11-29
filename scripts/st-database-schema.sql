-- MariaDB 10.5.29; run only against a new, empty database.
-- All timestamps are UTC. Staff roles are configured outside httpdocs.
CREATE TABLE customers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    workspace VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY customers_workspace_email (workspace, email),
    UNIQUE KEY customers_id_workspace (id, workspace)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE offers (
    id BINARY(16) NOT NULL PRIMARY KEY,
    offer_number BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id BIGINT UNSIGNED NULL,
    workspace VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    data_json LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    status ENUM('draft', 'sent', 'accepted', 'rejected') NOT NULL DEFAULT 'draft',
    revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    deleted_at DATETIME NULL,
    legacy_id VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NULL,
    UNIQUE KEY offers_number (offer_number),
    UNIQUE KEY offers_legacy_id (legacy_id),
    KEY offers_customer_workspace (customer_id, workspace),
    KEY offers_workspace_created (workspace, deleted_at, created_at),
    CONSTRAINT offers_valid_json CHECK (JSON_VALID(data_json) AND JSON_TYPE(data_json) = 'OBJECT'),
    CONSTRAINT offers_customer_has_workspace CHECK (customer_id IS NULL OR workspace IS NOT NULL),
    CONSTRAINT offers_customer_workspace_fk FOREIGN KEY (customer_id, workspace)
        REFERENCES customers (id, workspace)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE offer_share_links (
    id BINARY(16) NOT NULL PRIMARY KEY,
    offer_id BINARY(16) NOT NULL,
    token_hash BINARY(32) NOT NULL,
    created_at DATETIME NOT NULL,
    expires_at DATETIME NULL,
    revoked_at DATETIME NULL,
    UNIQUE KEY offer_share_token (token_hash),
    KEY offer_share_offer (offer_id),
    CONSTRAINT offer_share_expiry CHECK (expires_at IS NULL OR expires_at > created_at),
    CONSTRAINT offer_share_offer_fk FOREIGN KEY (offer_id) REFERENCES offers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
