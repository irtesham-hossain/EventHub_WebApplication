-- ============================================================
--  EventHub upgrade: features 9, 10 and 11
--    9  Workshop materials (files and links per event)
--    10 Certificate evaluation (who gets a certificate)
--    11 Online workshops hosted in EventHub (live room)
--
--  Only for a database imported BEFORE these features existed.
--  A fresh import of eventhub.sql / eventhub_hosting.sql already has them.
--  phpMyAdmin: open the eventhub database -> Import -> this file -> Go.
-- ============================================================

ALTER TABLE events
    ADD COLUMN mode                ENUM('in_person','online') NOT NULL DEFAULT 'in_person' AFTER venue_id,
    ADD COLUMN online_provider     ENUM('youtube','jitsi','link') DEFAULT NULL AFTER mode,
    ADD COLUMN meeting_url         VARCHAR(300) DEFAULT NULL AFTER online_provider,
    ADD COLUMN cert_rule           ENUM('checkin','evaluated') NOT NULL DEFAULT 'checkin' AFTER checkin_state,
    ADD COLUMN cert_min_attendance INT NOT NULL DEFAULT 75 AFTER cert_rule,
    ADD COLUMN cert_min_score      INT DEFAULT NULL AFTER cert_min_attendance;

-- ---------- Workshop materials (feature 9) ----------------------------
CREATE TABLE IF NOT EXISTS event_materials (
    material_id  INT AUTO_INCREMENT PRIMARY KEY,
    event_id     INT NOT NULL,
    uploaded_by  INT NOT NULL,
    title        VARCHAR(150) NOT NULL,
    kind         ENUM('file','link') NOT NULL,
    file_name    VARCHAR(200) DEFAULT NULL,     -- name the student sees when downloading
    stored_name  VARCHAR(80) DEFAULT NULL,      -- random name on disk, never the uploaded name
    size_bytes   INT DEFAULT NULL,
    url          VARCHAR(500) DEFAULT NULL,
    visibility   ENUM('registered','attended') NOT NULL DEFAULT 'registered',
    downloads    INT NOT NULL DEFAULT 0,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mat_event FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE,
    CONSTRAINT fk_mat_user FOREIGN KEY (uploaded_by) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_mat_event (event_id)
) ENGINE=InnoDB;

-- ---------- Certificate evaluation (feature 10) -----------------------
CREATE TABLE IF NOT EXISTS cert_reviews (
    event_id     INT NOT NULL,
    user_id      INT NOT NULL,
    score        INT DEFAULT NULL,              -- 0-100 from a quiz or assignment, optional
    decision     ENUM('auto','approve','deny') NOT NULL DEFAULT 'auto',
    note         VARCHAR(200) DEFAULT NULL,
    reviewed_by  INT DEFAULT NULL,
    reviewed_at  DATETIME DEFAULT NULL,
    PRIMARY KEY (event_id, user_id),
    CONSTRAINT fk_rev_event FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE,
    CONSTRAINT fk_rev_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Online live room (feature 11) -----------------------------
CREATE TABLE IF NOT EXISTS online_attendance (
    event_id    INT NOT NULL,
    user_id     INT NOT NULL,
    first_seen  DATETIME NOT NULL,
    last_seen   DATETIME NOT NULL,
    seconds     INT NOT NULL DEFAULT 0,         -- time actually watching / in the call during the event
    PRIMARY KEY (event_id, user_id),
    CONSTRAINT fk_oa_event FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE,
    CONSTRAINT fk_oa_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS live_messages (
    message_id   INT AUTO_INCREMENT PRIMARY KEY,
    event_id     INT NOT NULL,
    user_id      INT NOT NULL,
    body         VARCHAR(500) NOT NULL,
    is_question  INT NOT NULL DEFAULT 0,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_lm_event FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE,
    CONSTRAINT fk_lm_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_lm_event (event_id, message_id)
) ENGINE=InnoDB;
