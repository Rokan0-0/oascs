-- ONLINE AUTOMATED STUDENT CLEARANCE SYSTEM (OASCS)
-- Database Schema for Supabase (PostgreSQL)

-- Enable UUID extension
CREATE EXTENSION IF NOT EXISTS "uuid-ossp";

-- Drop existing tables and types if they exist (for clean migrations)
DROP TABLE IF EXISTS clearance_documents CASCADE;
DROP TABLE IF EXISTS clearance_logs CASCADE;
DROP TABLE IF EXISTS notifications CASCADE;
DROP TABLE IF EXISTS audit_logs CASCADE;
DROP TABLE IF EXISTS clearance_items CASCADE;
DROP TABLE IF EXISTS clearance_requests CASCADE;
DROP TABLE IF EXISTS departments CASCADE;
DROP TABLE IF EXISTS users CASCADE;

DROP TYPE IF EXISTS role_type CASCADE;
DROP TYPE IF EXISTS request_status CASCADE;
DROP TYPE IF EXISTS item_status CASCADE;

-- Create Custom Types
CREATE TYPE role_type AS ENUM ('student', 'officer', 'admin');
CREATE TYPE request_status AS ENUM ('pending', 'in_progress', 'approved', 'rejected');
CREATE TYPE item_status AS ENUM ('pending', 'approved', 'rejected');

-- Create Tables
CREATE TABLE users (
    user_id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    full_name VARCHAR(255) NOT NULL,
    email VARCHAR(255) UNIQUE, -- null for students, unique for staff
    matric_no VARCHAR(50) UNIQUE, -- null for staff, unique for students
    password_hash VARCHAR(255) NOT NULL,
    role role_type NOT NULL,
    department_id UUID, -- null for students/admins, assigned for officers
    academic_program VARCHAR(255) DEFAULT NULL, -- E.g., 'Computer Science' for students
    password_changed BOOLEAN DEFAULT FALSE,
    level VARCHAR(10) DEFAULT NULL,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT TIMEZONE('Africa/Lagos', NOW())
);

CREATE TABLE departments (
    department_id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    department_name VARCHAR(255) NOT NULL,
    officer_id UUID REFERENCES users(user_id) ON DELETE SET NULL
);

-- Add foreign key constraint to users table
ALTER TABLE users 
ADD CONSTRAINT fk_users_department 
FOREIGN KEY (department_id) REFERENCES departments(department_id) ON DELETE SET NULL;

CREATE TABLE clearance_requests (
    request_id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    student_id UUID REFERENCES users(user_id) ON DELETE CASCADE NOT NULL,
    status request_status DEFAULT 'pending',
    created_at TIMESTAMP WITH TIME ZONE DEFAULT TIMEZONE('Africa/Lagos', NOW()),
    updated_at TIMESTAMP WITH TIME ZONE DEFAULT TIMEZONE('Africa/Lagos', NOW())
);

CREATE TABLE clearance_items (
    item_id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    request_id UUID REFERENCES clearance_requests(request_id) ON DELETE CASCADE NOT NULL,
    department_id UUID REFERENCES departments(department_id) ON DELETE RESTRICT NOT NULL,
    status item_status DEFAULT 'pending',
    rejection_reason TEXT,
    resubmission_explanation TEXT,
    reviewed_by UUID REFERENCES users(user_id) ON DELETE SET NULL,
    reviewed_at TIMESTAMP WITH TIME ZONE
);

CREATE TABLE audit_logs (
    log_id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    user_id UUID REFERENCES users(user_id) ON DELETE CASCADE NOT NULL,
    action VARCHAR(100) NOT NULL, -- SUBMIT_REQUEST, APPROVE_ITEM, REJECT_ITEM, RESUBMIT_ITEM, ADMIN_OVERRIDE, GENERATE_CERTIFICATE
    affected_table VARCHAR(100),
    affected_record_id UUID,
    timestamp TIMESTAMP WITH TIME ZONE DEFAULT TIMEZONE('Africa/Lagos', NOW())
);

CREATE TABLE notifications (
    notification_id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    user_id UUID REFERENCES users(user_id) ON DELETE CASCADE NOT NULL,
    message TEXT NOT NULL,
    email_sent BOOLEAN DEFAULT FALSE,
    sent_at TIMESTAMP WITH TIME ZONE,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT TIMEZONE('Africa/Lagos', NOW())
);

CREATE TABLE clearance_documents (
    document_id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    item_id UUID REFERENCES clearance_items(item_id) ON DELETE CASCADE NOT NULL,
    student_id UUID REFERENCES users(user_id) ON DELETE CASCADE NOT NULL,
    file_name VARCHAR(255) NOT NULL,
    file_url TEXT NOT NULL,
    uploaded_at TIMESTAMP WITH TIME ZONE DEFAULT TIMEZONE('Africa/Lagos', NOW())
);

-- Seed Departments (8 Caleb University clearance offices)
INSERT INTO departments (department_id, department_name) VALUES 
('d1111111-1111-1111-1111-111111111111', 'Academic Affairs'),
('d2222222-2222-2222-2222-222222222222', 'Bursary'),
('d3333333-3333-3333-3333-333333333333', 'Student Affairs'),
('d4444444-4444-4444-4444-444444444444', 'College'),
('d5555555-5555-5555-5555-555555555555', 'ICT'),
('d6666666-6666-6666-6666-666666666666', 'Counselling'),
('d7777777-7777-7777-7777-777777777777', 'Library'),
('d8888888-8888-8888-8888-888888888888', 'Medical');

-- ================================================================
-- Seed Default Users (permanent — recreated on every migration)
-- ================================================================
-- Password key:
--   admin@oascs.edu.ng   => AdminPass123!
--   officer@oascs.edu.ng => OfficerPass123!
--   22/10001 (student)   => 12345

-- Admin
INSERT INTO users (user_id, full_name, email, matric_no, password_hash, role, password_changed)
VALUES (
    'a0000000-0000-0000-0000-000000000001',
    'System Administrator',
    'admin@oascs.edu.ng',
    NULL,
    '$2y$12$AWKmnU2EBSN.7PsH.htAyOIwHM6gRTD7t5z.qUP5BMsHtG28QL78.',
    'admin',
    TRUE
);

-- Bursary Officer (mapped to the Bursary department)
INSERT INTO users (user_id, full_name, email, matric_no, password_hash, role, department_id, password_changed)
VALUES (
    'b0000000-0000-0000-0000-000000000001',
    'Dr. Ngozi Okafor',
    'officer@oascs.edu.ng',
    NULL,
    '$2y$12$aAQZ7pTLDNRS94tfAViQVOAAx5MfAis.kPZbbY.UkG9zkPSAA718O',
    'officer',
    'd2222222-2222-2222-2222-222222222222',
    TRUE
);

-- Sample Student (matric: 22/10001, password: 12345)
INSERT INTO users (user_id, full_name, email, matric_no, password_hash, role, department_id, academic_program, level, password_changed)
VALUES (
    'c0000000-0000-0000-0000-000000000001',
    'Adewale Babatunde',
    NULL,
    '22/10001',
    '$2y$12$71UnqkKVxtbCor6qsVbV8ezeYVz1qhyCUlXg3XpI4eoOm8vLRPIPu',
    'student',
    NULL,
    'Computer Science',
    '400L',
    FALSE
);

-- Row Level Security (RLS) Configuration
ALTER TABLE users ENABLE ROW LEVEL SECURITY;
ALTER TABLE departments ENABLE ROW LEVEL SECURITY;
ALTER TABLE clearance_requests ENABLE ROW LEVEL SECURITY;
ALTER TABLE clearance_items ENABLE ROW LEVEL SECURITY;
ALTER TABLE audit_logs ENABLE ROW LEVEL SECURITY;
ALTER TABLE notifications ENABLE ROW LEVEL SECURITY;
ALTER TABLE clearance_documents ENABLE ROW LEVEL SECURITY;

-- ----------------------------------------------------
-- RLS Policies for "users"
-- ----------------------------------------------------
-- Admin: full access
CREATE POLICY admin_users_all ON users 
    FOR ALL TO authenticated USING (auth.jwt() ->> 'role' = 'admin');

-- Students: can select their own user record
CREATE POLICY student_users_select ON users 
    FOR SELECT TO authenticated USING (user_id = auth.uid());

-- Officers: can select their own user record
CREATE POLICY officer_users_select ON users 
    FOR SELECT TO authenticated USING (user_id = auth.uid());

-- ----------------------------------------------------
-- RLS Policies for "departments"
-- ----------------------------------------------------
-- Admin: full access
CREATE POLICY admin_departments_all ON departments 
    FOR ALL TO authenticated USING (auth.jwt() ->> 'role' = 'admin');

-- Students: read all departments
CREATE POLICY student_departments_select ON departments 
    FOR SELECT TO authenticated USING (true);

-- Officers: read all departments
CREATE POLICY officer_departments_select ON departments 
    FOR SELECT TO authenticated USING (true);

-- ----------------------------------------------------
-- RLS Policies for "clearance_requests"
-- ----------------------------------------------------
-- Admin: full access
CREATE POLICY admin_requests_all ON clearance_requests 
    FOR ALL TO authenticated USING (auth.jwt() ->> 'role' = 'admin');

-- Students: read own, insert own
CREATE POLICY student_requests_select ON clearance_requests 
    FOR SELECT TO authenticated USING (student_id = auth.uid());

CREATE POLICY student_requests_insert ON clearance_requests 
    FOR INSERT TO authenticated WITH CHECK (student_id = auth.uid());

-- Officers: read all requests (to review)
CREATE POLICY officer_requests_select ON clearance_requests 
    FOR SELECT TO authenticated USING (auth.jwt() ->> 'role' = 'officer');

-- ----------------------------------------------------
-- RLS Policies for "clearance_items"
-- ----------------------------------------------------
-- Admin: full access
CREATE POLICY admin_items_all ON clearance_items 
    FOR ALL TO authenticated USING (auth.jwt() ->> 'role' = 'admin');

-- Students: read own items (linked via clearance_requests)
CREATE POLICY student_items_select ON clearance_items 
    FOR SELECT TO authenticated USING (
        request_id IN (
            SELECT request_id FROM clearance_requests WHERE student_id = auth.uid()
        )
    );

-- Students: update own items to resubmit (status -> pending)
CREATE POLICY student_items_update ON clearance_items 
    FOR UPDATE TO authenticated USING (
        request_id IN (
            SELECT request_id FROM clearance_requests WHERE student_id = auth.uid()
        )
    ) WITH CHECK (
        request_id IN (
            SELECT request_id FROM clearance_requests WHERE student_id = auth.uid()
        )
    );

-- Officers: read and update items for their department
CREATE POLICY officer_items_select ON clearance_items 
    FOR SELECT TO authenticated USING (
        department_id = (
            SELECT department_id FROM users WHERE user_id = auth.uid()
        )
    );

CREATE POLICY officer_items_update ON clearance_items 
    FOR UPDATE TO authenticated USING (
        department_id = (
            SELECT department_id FROM users WHERE user_id = auth.uid()
        )
    ) WITH CHECK (
        department_id = (
            SELECT department_id FROM users WHERE user_id = auth.uid()
        )
    );

-- ----------------------------------------------------
-- RLS Policies for "audit_logs"
-- ----------------------------------------------------
-- Admin: full access
CREATE POLICY admin_audit_all ON audit_logs 
    FOR ALL TO authenticated USING (auth.jwt() ->> 'role' = 'admin');

-- Officers: insert audit logs
CREATE POLICY officer_audit_insert ON audit_logs 
    FOR INSERT TO authenticated WITH CHECK (user_id = auth.uid());

-- Students: insert audit logs (for submit/resubmit)
CREATE POLICY student_audit_insert ON audit_logs 
    FOR INSERT TO authenticated WITH CHECK (user_id = auth.uid());

-- ----------------------------------------------------
-- RLS Policies for "notifications"
-- ----------------------------------------------------
-- Admin: full access
CREATE POLICY admin_notifications_all ON notifications 
    FOR ALL TO authenticated USING (auth.jwt() ->> 'role' = 'admin');

-- Students: read their own notifications
CREATE POLICY student_notifications_select ON notifications 
    FOR SELECT TO authenticated USING (user_id = auth.uid());

-- ----------------------------------------------------
-- RLS Policies for "clearance_documents"
-- ----------------------------------------------------
-- Admin: full access
CREATE POLICY admin_documents_all ON clearance_documents 
    FOR ALL TO authenticated USING (auth.jwt() ->> 'role' = 'admin');

-- Students: insert and select own documents
CREATE POLICY student_documents_select ON clearance_documents 
    FOR SELECT TO authenticated USING (student_id = auth.uid());

CREATE POLICY student_documents_insert ON clearance_documents 
    FOR INSERT TO authenticated WITH CHECK (student_id = auth.uid());

-- Officers: read documents for their department items
CREATE POLICY officer_documents_select ON clearance_documents 
    FOR SELECT TO authenticated USING (
        item_id IN (
            SELECT item_id FROM clearance_items WHERE department_id = (
                SELECT department_id FROM users WHERE user_id = auth.uid()
            )
        )
    );
