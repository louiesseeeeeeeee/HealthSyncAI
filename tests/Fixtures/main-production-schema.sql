PRAGMA foreign_keys = ON;

CREATE TABLE users (
    id INTEGER PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    email_verified_at DATETIME,
    password VARCHAR(255) NOT NULL,
    remember_token VARCHAR(100),
    current_team_id INTEGER,
    profile_photo_path VARCHAR(2048),
    created_at DATETIME,
    updated_at DATETIME,
    two_factor_secret TEXT,
    two_factor_recovery_codes TEXT,
    two_factor_confirmed_at DATETIME,
    first_name VARCHAR(255),
    middle_name VARCHAR(255),
    last_name VARCHAR(255),
    role VARCHAR(40) NOT NULL,
    approval_status VARCHAR(40) NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    last_seen_at DATETIME
);

CREATE TABLE student_profiles (
    id INTEGER PRIMARY KEY,
    user_id INTEGER UNIQUE REFERENCES users(id) ON DELETE SET NULL,
    school_id VARCHAR(100) NOT NULL UNIQUE,
    first_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100),
    last_name VARCHAR(100) NOT NULL,
    program VARCHAR(150),
    year_level VARCHAR(50),
    section VARCHAR(100),
    verification_status VARCHAR(40) NOT NULL DEFAULT 'pending',
    verified_by_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    verified_at DATETIME,
    verification_source VARCHAR(100),
    verification_note TEXT,
    created_at DATETIME,
    updated_at DATETIME,
    is_active INTEGER NOT NULL DEFAULT 1,
    deactivated_at DATETIME,
    deactivated_by_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE security_events (
    id INTEGER PRIMARY KEY,
    actor_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    target_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    event_type VARCHAR(80) NOT NULL,
    ip_fingerprint CHAR(64),
    identifier_fingerprint CHAR(64),
    metadata TEXT,
    created_at DATETIME,
    updated_at DATETIME
);

CREATE TABLE clinic_providers (
    id INTEGER PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    provider_type VARCHAR(80),
    is_active INTEGER NOT NULL DEFAULT 1,
    created_by_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    created_at DATETIME,
    updated_at DATETIME
);

CREATE TABLE provider_schedules (
    id INTEGER PRIMARY KEY,
    clinic_provider_id INTEGER NOT NULL REFERENCES clinic_providers(id) ON DELETE CASCADE,
    scheduled_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    availability_status VARCHAR(40) NOT NULL,
    reason TEXT,
    created_by_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    updated_by_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    created_at DATETIME,
    updated_at DATETIME
);

CREATE TABLE student_medical_schedule_reservations (
    id INTEGER PRIMARY KEY,
    student_profile_id INTEGER NOT NULL REFERENCES student_profiles(id) ON DELETE CASCADE,
    clinic_provider_id INTEGER REFERENCES clinic_providers(id) ON DELETE SET NULL,
    student_medical_import_batch_id INTEGER,
    scheduled_at DATETIME NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'reserved',
    assigned_by_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    created_at DATETIME,
    updated_at DATETIME
);

CREATE TABLE student_medical_import_batches (
    id INTEGER PRIMARY KEY
);

CREATE TABLE appointments (
    id INTEGER PRIMARY KEY,
    patient_id INTEGER,
    appointment_code VARCHAR(100),
    scheduled_at DATETIME NOT NULL,
    provider VARCHAR(255),
    appointment_type VARCHAR(150),
    status VARCHAR(40) NOT NULL,
    notes TEXT,
    created_at DATETIME,
    updated_at DATETIME,
    check_in_id INTEGER,
    reminder_sent_at DATETIME,
    clinic_provider_id INTEGER REFERENCES clinic_providers(id) ON DELETE SET NULL
);

CREATE TABLE check_ins (
    id INTEGER PRIMARY KEY,
    patient_id INTEGER,
    first_name VARCHAR(100),
    last_name VARCHAR(100),
    date_of_birth DATE,
    phone VARCHAR(50),
    email VARCHAR(255),
    reason_for_visit TEXT,
    status VARCHAR(40) NOT NULL,
    check_in_date DATE,
    queue_number INTEGER,
    reviewed_by_user_id INTEGER,
    reviewed_at DATETIME,
    created_at DATETIME,
    updated_at DATETIME,
    gender VARCHAR(50),
    height_cm REAL,
    weight_kg REAL,
    blood_pressure VARCHAR(50),
    temperature_c REAL,
    pulse_rate INTEGER,
    respiratory_rate INTEGER,
    oxygen_saturation REAL,
    address TEXT,
    consent_given INTEGER,
    existing_patient_number VARCHAR(100),
    middle_name VARCHAR(100),
    possible_match_patient_id INTEGER,
    queue_registered_at DATETIME,
    called_at DATETIME,
    completed_at DATETIME,
    appointments_due_at_registration INTEGER,
    consultations_in_progress_at_registration INTEGER,
    visit_type VARCHAR(40),
    requested_at DATETIME,
    consultation_number VARCHAR(100),
    identity_tracker_id INTEGER,
    identity_type VARCHAR(40),
    identity_number VARCHAR(100)
);

INSERT INTO users (
    id, name, email, password, first_name, last_name, role, approval_status, is_active, created_at, updated_at
)
VALUES
    (1, 'Synthetic Student', 'student-fixture@example.invalid', 'x', 'Synthetic', 'Student', 'student', 'approved', 1, '2026-12-01 00:00:00', '2026-12-01 00:00:00'),
    (2, 'Synthetic Physician', 'physician-fixture@example.invalid', 'x', 'Synthetic', 'Physician', 'physician', 'approved', 1, '2026-12-01 00:00:00', '2026-12-01 00:00:00'),
    (3, 'Synthetic Reviewer', 'reviewer-fixture@example.invalid', 'x', 'Synthetic', 'Reviewer', 'admin', 'approved', 1, '2026-12-01 00:00:00', '2026-12-01 00:00:00');

INSERT INTO student_profiles (
    id, user_id, school_id, first_name, last_name, program, year_level, section,
    verification_status, verified_by_user_id, verified_at, verification_source, verification_note,
    created_at, updated_at, is_active
)
VALUES
    (10, 1, 'SYNTH-VERIFIED-001', 'Synthetic', 'Student', 'Allied Health', 'Third', 'A', 'verified', 3, '2026-12-02 09:00:00', 'school_registry', 'Synthetic verification record', '2026-12-01 00:00:00', '2026-12-02 09:00:00', 1),
    (11, NULL, 'SYNTH-UNLINKED-001', 'Unlinked', 'Student', 'Allied Health', 'Second', 'B', 'verified', 3, '2026-12-03 09:00:00', 'school_registry', 'Synthetic unlinked verification record', '2026-12-01 00:00:00', '2026-12-03 09:00:00', 1);

INSERT INTO security_events (
    id, event_type, actor_user_id, target_user_id, ip_fingerprint, identifier_fingerprint, metadata, created_at, updated_at
)
VALUES (
    21, 'account.student_id_reviewed', 3, 1, 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
    'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb', '{"source":"fixture"}',
    '2026-12-03 10:00:00', '2026-12-03 10:00:00'
);

INSERT INTO clinic_providers (id, name, provider_type, is_active, created_by_user_id, created_at, updated_at)
VALUES
    (31, 'Synthetic Provider One', 'physician', 1, 3, '2026-12-01 00:00:00', '2026-12-01 00:00:00'),
    (32, 'Synthetic Provider Two', 'dentist', 1, 2, '2026-12-01 00:00:00', '2026-12-01 00:00:00');

INSERT INTO provider_schedules (
    id, clinic_provider_id, scheduled_date, start_time, end_time, availability_status, reason,
    created_by_user_id, updated_by_user_id, created_at, updated_at
)
VALUES
    (41, 31, '2026-12-07', '08:00:00', '17:00:00', 'available', NULL, 3, 3, '2026-12-01 00:00:00', '2026-12-01 00:00:00'),
    (42, 32, '2026-12-07', '10:00:00', '11:00:00', 'available', NULL, 2, 2, '2026-12-01 00:00:00', '2026-12-01 00:00:00');

INSERT INTO student_medical_schedule_reservations (
    id, student_profile_id, clinic_provider_id, student_medical_import_batch_id, scheduled_at,
    status, assigned_by_user_id, created_at, updated_at
)
VALUES (51, 10, 31, 61, '2026-12-07 09:30:00', 'reserved', 3, '2026-12-01 00:00:00', '2026-12-01 00:00:00');

INSERT INTO student_medical_import_batches (id) VALUES (61);
