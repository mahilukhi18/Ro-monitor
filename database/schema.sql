-- Cloud-Based Smart RO, UV and TDS Monitoring & Prediction Software
-- install.php runs this file. To use phpMyAdmin instead, create a database first and import it there.

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('user','admin') NOT NULL DEFAULT 'user',
    status ENUM('active','blocked') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL,
    last_login_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purifiers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    name VARCHAR(80) NOT NULL,
    location VARCHAR(120) NOT NULL DEFAULT '',
    model VARCHAR(80) NOT NULL DEFAULT '',
    installed_at DATETIME NOT NULL,
    base_tds DECIMAL(7,1) NOT NULL DEFAULT 450 COMMENT 'typical input TDS, ppm',
    daily_litres DECIMAL(6,1) NOT NULL DEFAULT 20,
    output_limit DECIMAL(6,1) NOT NULL DEFAULT 120 COMMENT 'alert above this output TDS, ppm',
    input_limit DECIMAL(7,1) NOT NULL DEFAULT 900 COMMENT 'alert above this input TDS, ppm',
    min_reduction DECIMAL(4,1) NOT NULL DEFAULT 75 COMMENT 'alert below this TDS reduction, %',
    sim_clock DATETIME NOT NULL COMMENT 'simulated time reached by this purifier',
    scenario ENUM('normal','input_spike','membrane_leak') NOT NULL DEFAULT 'normal',
    uv_switch TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'simulated UV lamp, 1 = ON',
    last_analysis_at DATETIME NULL COMMENT 'simulated time of the last AI analysis',
    last_engine VARCHAR(20) NULL,
    created_at DATETIME NOT NULL,
    CONSTRAINT fk_purifier_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per fitted filter or lamp. replaced_at is NULL while it is in use.
CREATE TABLE IF NOT EXISTS filters (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    purifier_id INT UNSIGNED NOT NULL,
    type ENUM('sediment','carbon','membrane','uv_lamp') NOT NULL,
    installed_at DATETIME NOT NULL,
    replaced_at DATETIME NULL,
    sim_wear DOUBLE NOT NULL DEFAULT 0 COMMENT 'hidden simulator state, never given to the AI',
    sim_quality DOUBLE NOT NULL DEFAULT 1 COMMENT 'hidden simulator state, never given to the AI',
    predicted_days DECIMAL(8,1) NULL,
    predicted_low DECIMAL(8,1) NULL,
    predicted_high DECIMAL(8,1) NULL,
    predicted_at DATETIME NULL,
    KEY idx_filter_active (purifier_id, replaced_at),
    CONSTRAINT fk_filter_purifier FOREIGN KEY (purifier_id) REFERENCES purifiers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS readings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    purifier_id INT UNSIGNED NOT NULL,
    recorded_at DATETIME NOT NULL,
    input_tds DECIMAL(7,1) NOT NULL,
    output_tds DECIMAL(7,1) NOT NULL,
    reduction_pct DECIMAL(5,2) NOT NULL,
    uv_on TINYINT(1) NOT NULL,
    uv_hours DECIMAL(5,2) NOT NULL DEFAULT 0,
    litres DECIMAL(7,2) NOT NULL DEFAULT 0,
    source ENUM('simulated','manual') NOT NULL DEFAULT 'simulated',
    ml_checked TINYINT(1) NOT NULL DEFAULT 0,
    is_anomaly TINYINT(1) NOT NULL DEFAULT 0,
    anomaly_score DECIMAL(8,4) NULL,
    anomaly_reason VARCHAR(160) NULL,
    UNIQUE KEY uq_reading_time (purifier_id, recorded_at),
    CONSTRAINT fk_reading_purifier FOREIGN KEY (purifier_id) REFERENCES purifiers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS alerts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    purifier_id INT UNSIGNED NOT NULL,
    type VARCHAR(30) NOT NULL,
    severity ENUM('info','warning','critical') NOT NULL,
    message VARCHAR(255) NOT NULL,
    status ENUM('open','resolved') NOT NULL DEFAULT 'open',
    occurrences INT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    resolved_at DATETIME NULL,
    resolved_by VARCHAR(80) NULL,
    KEY idx_alert_status (purifier_id, status),
    CONSTRAINT fk_alert_purifier FOREIGN KEY (purifier_id) REFERENCES purifiers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS maintenance_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    purifier_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    type ENUM('sediment','carbon','membrane','uv_lamp','uv_clean','service') NOT NULL,
    notes VARCHAR(255) NOT NULL DEFAULT '',
    performed_at DATETIME NOT NULL,
    KEY idx_maint (purifier_id, performed_at),
    CONSTRAINT fk_maint_purifier FOREIGN KEY (purifier_id) REFERENCES purifiers(id) ON DELETE CASCADE,
    CONSTRAINT fk_maint_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    action VARCHAR(40) NOT NULL,
    details VARCHAR(255) NOT NULL DEFAULT '',
    ip VARCHAR(45) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL,
    KEY idx_activity_time (created_at),
    KEY idx_activity_login (action, ip, created_at),
    CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
