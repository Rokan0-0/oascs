-- ============================================================================
-- OASCS — Supabase RPC Functions
-- Run this entire file in the Supabase SQL Editor (Dashboard → SQL Editor)
-- These replace the multi-table JOIN queries that PDO handled before.
-- All functions use SECURITY DEFINER so they bypass RLS and work with the
-- service_role key from the PHP backend.
-- ============================================================================


-- ----------------------------------------------------------------------------
-- 1. get_officer_queue(dept_id)
--    Used by: officer/dashboard.php
--    Returns: pending clearance items for a department, with student info
-- ----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION get_officer_queue(p_department_id uuid)
RETURNS TABLE (
    item_id                  uuid,
    request_id               uuid,
    department_id            uuid,
    status                   text,
    resubmission_explanation text,
    student_name             text,
    matric_no                text,
    request_date             timestamptz
)
LANGUAGE sql SECURITY DEFINER AS $$
    SELECT
        ci.item_id,
        ci.request_id,
        ci.department_id,
        ci.status::text,
        ci.resubmission_explanation,
        u.full_name  AS student_name,
        u.matric_no,
        cr.created_at AS request_date
    FROM clearance_items ci
    JOIN clearance_requests cr ON ci.request_id = cr.request_id
    JOIN users u ON cr.student_id = u.user_id
    WHERE ci.department_id = p_department_id
      AND ci.status = 'pending'
    ORDER BY cr.created_at ASC;
$$;


-- ----------------------------------------------------------------------------
-- 2. get_clearance_item_detail(item_id)
--    Used by: officer/review.php
--    Returns: one clearance item with department, request, and student data
-- ----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION get_clearance_item_detail(p_item_id uuid)
RETURNS TABLE (
    item_id                  uuid,
    request_id               uuid,
    department_id            uuid,
    status                   text,
    rejection_reason         text,
    resubmission_explanation text,
    reviewed_by              uuid,
    reviewed_at              timestamptz,
    department_name          text,
    request_date             timestamptz,
    student_name             text,
    matric_no                text,
    student_email            text,
    student_user_id          uuid
)
LANGUAGE sql SECURITY DEFINER AS $$
    SELECT
        ci.item_id,
        ci.request_id,
        ci.department_id,
        ci.status::text,
        ci.rejection_reason,
        ci.resubmission_explanation,
        ci.reviewed_by,
        ci.reviewed_at,
        d.department_name,
        cr.created_at   AS request_date,
        u.full_name     AS student_name,
        u.matric_no,
        u.email         AS student_email,
        u.user_id       AS student_user_id
    FROM clearance_items ci
    JOIN departments d       ON ci.department_id = d.department_id
    JOIN clearance_requests cr ON ci.request_id  = cr.request_id
    JOIN users u             ON cr.student_id    = u.user_id
    WHERE ci.item_id = p_item_id
    LIMIT 1;
$$;


-- ----------------------------------------------------------------------------
-- 3. get_student_clearance_items(request_id)
--    Used by: student/dashboard.php, student/certificate.php
--    Returns: all clearance items for a request, with department + doc info
-- ----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION get_student_clearance_items(p_request_id uuid)
RETURNS TABLE (
    item_id         uuid,
    request_id      uuid,
    department_id   uuid,
    status          text,
    rejection_reason text,
    resubmission_explanation text,
    reviewed_by     uuid,
    reviewed_at     timestamptz,
    department_name text,
    file_name       text,
    file_url        text,
    doc_uploaded_at timestamptz
)
LANGUAGE sql SECURITY DEFINER AS $$
    SELECT
        ci.item_id,
        ci.request_id,
        ci.department_id,
        ci.status::text,
        ci.rejection_reason,
        ci.resubmission_explanation,
        ci.reviewed_by,
        ci.reviewed_at,
        d.department_name,
        cd.file_name,
        cd.file_url,
        cd.uploaded_at AS doc_uploaded_at
    FROM clearance_items ci
    JOIN departments d        ON ci.department_id = d.department_id
    LEFT JOIN clearance_documents cd ON ci.item_id = cd.item_id
    WHERE ci.request_id = p_request_id
    ORDER BY d.department_name ASC;
$$;


-- ----------------------------------------------------------------------------
-- 4. check_all_items_approved(request_id)
--    Used by: officer/review.php (after approve action)
--    Returns: true if every clearance_item in the request is 'approved'
-- ----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION check_all_items_approved(p_request_id uuid)
RETURNS boolean
LANGUAGE sql SECURITY DEFINER AS $$
    SELECT NOT EXISTS (
        SELECT 1 FROM clearance_items
        WHERE request_id = p_request_id
          AND status != 'approved'
    );
$$;


-- ----------------------------------------------------------------------------
-- 5. get_all_clearance_requests()
--    Used by: admin/dashboard.php
--    Returns: all requests with student name and matric_no, newest first
-- ----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION get_all_clearance_requests()
RETURNS TABLE (
    request_id   uuid,
    student_id   uuid,
    status       text,
    created_at   timestamptz,
    updated_at   timestamptz,
    student_name text,
    matric_no    text
)
LANGUAGE sql SECURITY DEFINER AS $$
    SELECT
        cr.request_id,
        cr.student_id,
        cr.status::text,
        cr.created_at,
        cr.updated_at,
        u.full_name AS student_name,
        u.matric_no
    FROM clearance_requests cr
    JOIN users u ON cr.student_id = u.user_id
    ORDER BY cr.created_at DESC;
$$;


-- ----------------------------------------------------------------------------
-- 6. get_clearance_summary()
--    Used by: admin/dashboard.php (stats cards)
--    Returns: counts for total, approved, pending/in_progress, rejected
-- ----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION get_clearance_summary()
RETURNS TABLE (
    total            bigint,
    approved         bigint,
    pending_progress bigint,
    rejected         bigint
)
LANGUAGE sql SECURITY DEFINER AS $$
    SELECT
        COUNT(*)                                                          AS total,
        COUNT(*) FILTER (WHERE status = 'approved')                      AS approved,
        COUNT(*) FILTER (WHERE status IN ('pending', 'in_progress'))     AS pending_progress,
        COUNT(*) FILTER (WHERE status = 'rejected')                      AS rejected
    FROM clearance_requests;
$$;


-- ----------------------------------------------------------------------------
-- 7. get_request_with_items(request_id)
--    Used by: admin/override.php
--    Returns: all clearance items for a request with department names
-- ----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION get_request_with_items(p_request_id uuid)
RETURNS TABLE (
    item_id          uuid,
    request_id       uuid,
    department_id    uuid,
    status           text,
    rejection_reason text,
    resubmission_explanation text,
    reviewed_by      uuid,
    reviewed_at      timestamptz,
    department_name  text
)
LANGUAGE sql SECURITY DEFINER AS $$
    SELECT
        ci.item_id,
        ci.request_id,
        ci.department_id,
        ci.status::text,
        ci.rejection_reason,
        ci.resubmission_explanation,
        ci.reviewed_by,
        ci.reviewed_at,
        d.department_name
    FROM clearance_items ci
    JOIN departments d ON ci.department_id = d.department_id
    WHERE ci.request_id = p_request_id
    ORDER BY d.department_name ASC;
$$;


-- ----------------------------------------------------------------------------
-- 8. get_users_with_departments()
--    Used by: admin/users.php
--    Returns: all users joined with their department name
-- ----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION get_users_with_departments()
RETURNS TABLE (
    user_id          uuid,
    full_name        text,
    email            text,
    matric_no        text,
    role             text,
    department_id    uuid,
    academic_program text,
    level            text,
    password_changed boolean,
    created_at       timestamptz,
    department_name  text
)
LANGUAGE sql SECURITY DEFINER AS $$
    SELECT
        u.user_id,
        u.full_name,
        u.email,
        u.matric_no,
        u.role::text,
        u.department_id,
        u.academic_program,
        u.level,
        u.password_changed,
        u.created_at,
        d.department_name
    FROM users u
    LEFT JOIN departments d ON u.department_id = d.department_id
    ORDER BY u.role DESC, u.full_name ASC;
$$;


-- ----------------------------------------------------------------------------
-- 9. get_audit_log(limit, offset, action_filter, date_from, date_to)
--    Used by: admin/audit.php
--    Returns: audit log entries with user name and role, paginated
-- ----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION get_audit_log(
    p_limit     int     DEFAULT 25,
    p_offset    int     DEFAULT 0,
    p_action    text    DEFAULT NULL,
    p_date_from text    DEFAULT NULL,
    p_date_to   text    DEFAULT NULL
)
RETURNS TABLE (
    log_id             uuid,
    user_id            uuid,
    action             text,
    affected_table     text,
    affected_record_id uuid,
    ts                 timestamptz,
    full_name          text,
    role               text
)
LANGUAGE sql SECURITY DEFINER AS $$
    SELECT
        al.log_id,
        al.user_id,
        al.action,
        al.affected_table,
        al.affected_record_id,
        al.timestamp          AS ts,
        u.full_name,
        u.role::text
    FROM audit_logs al
    JOIN users u ON al.user_id = u.user_id
    WHERE (p_action    IS NULL OR al.action    = p_action)
      AND (p_date_from IS NULL OR al.timestamp >= p_date_from::timestamptz)
      AND (p_date_to   IS NULL OR al.timestamp <= (p_date_to::date + interval '1 day')::timestamptz)
    ORDER BY al.timestamp DESC
    LIMIT  p_limit
    OFFSET p_offset;
$$;


-- ----------------------------------------------------------------------------
-- 10. count_audit_log(action_filter, date_from, date_to)
--     Used by: admin/audit.php (pagination)
-- ----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION count_audit_log(
    p_action    text DEFAULT NULL,
    p_date_from text DEFAULT NULL,
    p_date_to   text DEFAULT NULL
)
RETURNS bigint
LANGUAGE sql SECURITY DEFINER AS $$
    SELECT COUNT(*)
    FROM audit_logs al
    WHERE (p_action    IS NULL OR al.action    = p_action)
      AND (p_date_from IS NULL OR al.timestamp >= p_date_from::timestamptz)
      AND (p_date_to   IS NULL OR al.timestamp <= (p_date_to::date + interval '1 day')::timestamptz);
$$;
