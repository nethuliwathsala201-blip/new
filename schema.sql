-- ============================================================
-- SocialBoost Pro - Complete Database Schema
-- Version: 2.0 (Production-Ready)
-- ============================================================

CREATE DATABASE IF NOT EXISTS socialboost_pro CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE socialboost_pro;

SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------
-- USERS TABLE
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    phone           VARCHAR(20)  NOT NULL UNIQUE,
    password        VARCHAR(255) NOT NULL,
    full_name       VARCHAR(100) NOT NULL,
    referral_code   VARCHAR(12)  NOT NULL UNIQUE,
    referred_by     INT NULL DEFAULT NULL,
    points          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    balance_lkr     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    status          ENUM('pending','active','banned') NOT NULL DEFAULT 'pending',
    profile_pic     VARCHAR(255) NULL DEFAULT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen       DATETIME NULL DEFAULT NULL,
    FOREIGN KEY (referred_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- ADMIN TABLE
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admins (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    username    VARCHAR(50)  NOT NULL UNIQUE,
    password    VARCHAR(255) NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ┌─────────────────────────────────────────────────────────────┐
-- │ DEFAULT ADMIN ACCOUNT                                       │
-- │ Username : admin                                            │
-- │ Password : Nikeshala@20051109                               │
-- │                                                             │
-- │ Hash generated with: password_hash(pwd, PASSWORD_BCRYPT,   │
-- │                        ['cost' => 12])                      │
-- │                                                             │
-- │ ⚠ CHANGE PASSWORD AFTER FIRST LOGIN:                        │
-- │   php -r "echo password_hash('NewPass',PASSWORD_BCRYPT,    │
-- │            ['cost'=>12]);"                                  │
-- │   UPDATE admins SET password='$hash' WHERE username='admin' │
-- └─────────────────────────────────────────────────────────────┘
INSERT INTO admins (username, password) VALUES
('admin', '$2y$12$R9h/cIPz0gi.URNNX3kh2OPST9/PgBkqquzi.Ss7KIUgO2t0jWMIS')
ON DUPLICATE KEY UPDATE username = username;
-- NOTE: If the above hash fails, regenerate it:
-- php -r "echo password_hash('Nikeshala@20051109', PASSWORD_BCRYPT, ['cost'=>12]);"
-- Then UPDATE admins SET password='<new_hash>' WHERE username='admin';

-- ------------------------------------------------------------
-- TASKS TABLE (Social Boost Tasks)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tasks (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    title         VARCHAR(150) NOT NULL,
    description   TEXT NOT NULL,
    platform      ENUM('youtube','instagram','tiktok','facebook','twitter','other') NOT NULL,
    task_type     ENUM('like','follow','subscribe','comment','share','view') NOT NULL,
    hardness      ENUM('easy','medium','hard') NOT NULL DEFAULT 'easy',
    points_reward INT NOT NULL DEFAULT 5,
    task_url      VARCHAR(500) NOT NULL,
    target_count  INT NOT NULL DEFAULT 100,
    done_count    INT NOT NULL DEFAULT 0,
    owner_id      INT NOT NULL,
    status        ENUM('active','paused','completed','rejected') NOT NULL DEFAULT 'active',
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- TASK COMPLETIONS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS task_completions (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    task_id       INT NOT NULL,
    user_id       INT NOT NULL,
    proof_url     VARCHAR(500) NULL,
    points_earned INT NOT NULL,
    status        ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved',
    completed_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_task_user (task_id, user_id),
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- WALLET TRANSACTIONS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS transactions (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    type        ENUM('deposit','withdraw','earn','spend','referral_commission','reward') NOT NULL,
    amount      DECIMAL(10,2) NOT NULL,
    currency    ENUM('points','lkr') NOT NULL,
    description VARCHAR(255) NULL,
    reference   VARCHAR(100) NULL,
    status      ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    slip_image  VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- PROMOTIONS (Boost Campaigns)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS promotions (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    user_id      INT NOT NULL,
    task_id      INT NULL,
    platform     ENUM('youtube','instagram','tiktok','facebook','twitter','other') NOT NULL,
    task_type    ENUM('like','follow','subscribe','comment','share','view') NOT NULL,
    target_url   VARCHAR(500) NOT NULL,
    target_count INT NOT NULL,
    points_spent INT NOT NULL,
    hardness     ENUM('easy','medium','hard') NOT NULL DEFAULT 'easy',
    status       ENUM('pending','active','paused','completed') NOT NULL DEFAULT 'active',
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)  REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (task_id)  REFERENCES tasks(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- COMMUNITY CHAT
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS chat_messages (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    message     TEXT NOT NULL,
    is_deleted  TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- DAILY LEADERBOARD REWARDS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS leaderboard_rewards (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    reward_lkr  DECIMAL(10,2) NOT NULL,
    note        VARCHAR(255) NULL,
    awarded_by  INT NOT NULL,
    reward_date DATE NOT NULL DEFAULT '2000-01-01', -- UPDATE via trigger or app logic (MySQL 5.7 compat)
    awarded_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)    REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (awarded_by) REFERENCES admins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- WITHDRAWAL REQUESTS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS withdrawals (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    user_id        INT NOT NULL,
    amount_lkr     DECIMAL(10,2) NOT NULL,
    bank_name      VARCHAR(100) NOT NULL,
    account_number VARCHAR(50)  NOT NULL,
    account_name   VARCHAR(100) NOT NULL,
    status         ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    admin_note     VARCHAR(255) NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- REFERRAL COMMISSIONS LOG
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS referral_commissions (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    referrer_id    INT NOT NULL,
    referred_id    INT NOT NULL,
    trigger_type   ENUM('withdrawal','promotion') NOT NULL,
    trigger_ref_id INT NOT NULL,
    commission_lkr DECIMAL(10,2) NOT NULL,
    awarded_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (referrer_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (referred_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- NOTIFICATIONS
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS notifications (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    title       VARCHAR(100) NOT NULL,
    message     TEXT NOT NULL,
    is_read     TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- INDEXES for Performance
-- ============================================================
CREATE INDEX idx_tasks_status      ON tasks(status);
CREATE INDEX idx_tasks_platform    ON tasks(platform);
CREATE INDEX idx_txn_user_type     ON transactions(user_id, type);
CREATE INDEX idx_txn_status        ON transactions(status);
CREATE INDEX idx_completions_date  ON task_completions(completed_at);
CREATE INDEX idx_chat_deleted      ON chat_messages(is_deleted, created_at);
CREATE INDEX idx_notif_user_read   ON notifications(user_id, is_read);
