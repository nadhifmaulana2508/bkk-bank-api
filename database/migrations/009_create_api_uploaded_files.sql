-- Jalankan pada database utama Bank API yang juga berisi api_applications.
CREATE TABLE IF NOT EXISTS api_uploaded_files (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    application_id BIGINT UNSIGNED NOT NULL,
    original_name VARCHAR(240) NOT NULL,
    original_mime VARCHAR(127) NOT NULL,
    original_size BIGINT UNSIGNED NOT NULL,
    stored_name VARCHAR(240) NOT NULL,
    stored_mime VARCHAR(127) NOT NULL,
    stored_size BIGINT UNSIGNED NOT NULL,
    storage_key VARCHAR(160) NOT NULL,
    optimizer VARCHAR(40) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_api_uploaded_files_application_time (application_id, created_at),
    CONSTRAINT fk_api_uploaded_files_application
        FOREIGN KEY (application_id) REFERENCES api_applications (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
