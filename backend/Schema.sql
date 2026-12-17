-- iRemind Database Schema (Compatible with SQLite 3 and MySQL 8+)
-- Multi-tenant ready for Google Workspace Marketplace expansion

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email VARCHAR(191) NOT NULL UNIQUE,
    business_name VARCHAR(150) NOT NULL DEFAULT 'iRemind',
    sender_label VARCHAR(50) NOT NULL DEFAULT 'iRemind',
    timezone VARCHAR(64) NOT NULL DEFAULT 'UTC',
    api_key VARCHAR(128) NOT NULL UNIQUE,
    pairing_code VARCHAR(16) NULL,
    pairing_code_expires_at DATETIME NULL,
    device_token VARCHAR(128) NULL UNIQUE,
    device_name VARCHAR(120) NULL,
    device_last_seen_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS templates (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    name VARCHAR(120) NOT NULL,
    body TEXT NOT NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS appointments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    google_event_id VARCHAR(255) NOT NULL,
    calendar_id VARCHAR(255) NOT NULL DEFAULT 'primary',
    title VARCHAR(255) NOT NULL,
    client_name VARCHAR(150) NULL,
    client_phone VARCHAR(40) NOT NULL,
    client_email VARCHAR(191) NULL,
    start_time DATETIME NOT NULL,
    end_time DATETIME NULL,
    event_timezone VARCHAR(64) NOT NULL DEFAULT 'UTC',
    location TEXT NULL,
    maps_link TEXT NULL,
    video_link TEXT NULL,
    instructions TEXT NULL,
    rsvp_token VARCHAR(64) NOT NULL UNIQUE,
    attendance_status VARCHAR(20) NOT NULL DEFAULT 'pending', -- pending | confirmed | cancelled
    attendance_note TEXT NULL,
    responded_at DATETIME NULL,
    calendar_synced TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (user_id, google_event_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS reminders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    appointment_id INTEGER NOT NULL,
    template_id INTEGER NULL,
    recipient_phone VARCHAR(40) NOT NULL,
    message_body TEXT NOT NULL,
    send_at DATETIME NOT NULL,
    offset_label VARCHAR(50) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'scheduled', -- scheduled | queued | sent | failed | cancelled
    attempts INTEGER NOT NULL DEFAULT 0,
    last_error TEXT NULL,
    claimed_at DATETIME NULL,
    sent_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
    FOREIGN KEY (template_id) REFERENCES templates(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_reminders_due ON reminders(user_id, status, send_at);
CREATE INDEX IF NOT EXISTS idx_appointments_rsvp ON appointments(rsvp_token);
CREATE INDEX IF NOT EXISTS idx_appointments_event ON appointments(user_id, google_event_id);
