# ONLINE AUTOMATED STUDENT CLEARANCE SYSTEM
## Master Build Prompt — Full Stack Web Application

---

## PROJECT OVERVIEW

Build a complete, production-ready **Online Automated Student Clearance System (OASCS)** for a Nigerian university. This is a multi-user web application that replaces the manual paper-based student clearance process with a digital workflow. Students submit clearance requests online, departmental officers review and act on them, and the system handles all notifications and record-keeping automatically.

The system has **three user roles**: Student, Departmental Officer, and System Administrator. Each role has its own login, dashboard, and set of permitted actions.

---

## TECH STACK

- **Frontend:** HTML5, CSS3, JavaScript, Bootstrap 5
- **Backend:** PHP 8.1
- **Database & Auth:** Supabase (PostgreSQL)
- **Email:** PHPMailer with SMTP
- **PDF Generation:** TCPDF
- **Version Control:** Git

Do not use any JavaScript frameworks (no React, Vue, Angular). Plain JavaScript only.

---

## DATABASE SCHEMA

Create the following tables in Supabase. Enable Row Level Security (RLS) on all tables.

### Table: users
```
user_id       UUID PRIMARY KEY DEFAULT uuid_generate_v4()
full_name     VARCHAR(255) NOT NULL
email         VARCHAR(255) UNIQUE (for officers and admin only)
matric_no     VARCHAR(50) UNIQUE (for students only, nullable for others)
password_hash VARCHAR(255) NOT NULL
role          ENUM('student', 'officer', 'admin') NOT NULL
department_id UUID REFERENCES departments(department_id) (nullable, only for officers)
created_at    TIMESTAMP DEFAULT NOW()
```

### Table: departments
```
department_id   UUID PRIMARY KEY DEFAULT uuid_generate_v4()
department_name VARCHAR(255) NOT NULL
officer_id      UUID REFERENCES users(user_id)
```

Seed these 5 departments on setup:
1. Library
2. Bursary
3. Hostel Management
4. Academic Department
5. Registrar's Office

### Table: clearance_requests
```
request_id  UUID PRIMARY KEY DEFAULT uuid_generate_v4()
student_id  UUID REFERENCES users(user_id) NOT NULL
status      ENUM('pending', 'in_progress', 'approved', 'rejected') DEFAULT 'pending'
created_at  TIMESTAMP DEFAULT NOW()
updated_at  TIMESTAMP DEFAULT NOW()
```

### Table: clearance_items
```
item_id          UUID PRIMARY KEY DEFAULT uuid_generate_v4()
request_id       UUID REFERENCES clearance_requests(request_id) NOT NULL
department_id    UUID REFERENCES departments(department_id) NOT NULL
status           ENUM('pending', 'approved', 'rejected') DEFAULT 'pending'
rejection_reason TEXT (nullable)
reviewed_by      UUID REFERENCES users(user_id) (nullable)
reviewed_at      TIMESTAMP (nullable)
```

### Table: audit_logs
```
log_id            UUID PRIMARY KEY DEFAULT uuid_generate_v4()
user_id           UUID REFERENCES users(user_id) NOT NULL
action            VARCHAR(100) NOT NULL
affected_table    VARCHAR(100)
affected_record_id UUID
timestamp         TIMESTAMP DEFAULT NOW()
```

Action types to use: SUBMIT_REQUEST, APPROVE_ITEM, REJECT_ITEM, RESUBMIT_ITEM, ADMIN_OVERRIDE, GENERATE_CERTIFICATE

### Table: notifications
```
notification_id UUID PRIMARY KEY DEFAULT uuid_generate_v4()
user_id         UUID REFERENCES users(user_id) NOT NULL
message         TEXT NOT NULL
email_sent      BOOLEAN DEFAULT FALSE
sent_at         TIMESTAMP (nullable)
created_at      TIMESTAMP DEFAULT NOW()
```

---

## ROW LEVEL SECURITY POLICIES

Apply these RLS policies in Supabase:

**Students** can only:
- Read their own user record
- Read their own clearance_requests
- Read clearance_items linked to their own requests
- Insert into clearance_requests (one active request at a time)
- Read their own notifications

**Officers** can only:
- Read their own user record
- Read clearance_items where department_id matches their assigned department
- Update clearance_items where department_id matches their assigned department
- Insert into audit_logs

**Admins** have unrestricted read/write access to all tables.

---

## AUTHENTICATION

- **Students log in with:** Matric Number + Password
- **Officers log in with:** Email + Password
- **Admin logs in with:** Email + Password

Use Supabase Auth for session management and JWT tokens. On the login page, show two tabs: "Student Login" (matric number field) and "Staff Login" (email field). Both tabs submit to the same PHP authentication handler which checks the role and redirects accordingly.

Hash all passwords with PHP `password_hash()` using `PASSWORD_BCRYPT` with cost factor 12. Never store plaintext passwords.

After login, store the user's role, user_id, full_name, and department_id (if officer) in a PHP session. All protected pages must check session validity at the top of the file and redirect to login if not authenticated.

---

## FILE & FOLDER STRUCTURE

```
/oascs
  /assets
    /css
      style.css
    /js
      main.js
    /img
      logo.png (placeholder)
  /auth
    login.php
    logout.php
    register.php (admin use only)
  /student
    dashboard.php
    submit.php
    resubmit.php
    certificate.php
  /officer
    dashboard.php
    review.php
  /admin
    dashboard.php
    users.php
    override.php
    audit.php
  /includes
    db.php          (Supabase connection config)
    auth_check.php  (session validation)
    mailer.php      (PHPMailer setup)
    functions.php   (shared utility functions)
  /certificates
    (generated PDF certificates stored here temporarily)
  index.php         (redirects to login)
  config.php        (environment variables: DB URL, API key, SMTP credentials)
```

---

## PAGE-BY-PAGE REQUIREMENTS

---

### LOGIN PAGE (auth/login.php)

**Layout:**
- Centered card on a clean background
- University name and system title at the top
- Two tabs: "Student Login" and "Staff Login"

**Student Login tab:**
- Field: Matric Number (text input)
- Field: Password
- Button: Log In
- On success → redirect to /student/dashboard.php
- On fail → show inline error: "Invalid matric number or password"

**Staff Login tab:**
- Field: Email Address
- Field: Password
- Button: Log In
- On success → redirect based on role:
  - officer → /officer/dashboard.php
  - admin → /admin/dashboard.php
- On fail → show inline error: "Invalid email or password"

No public registration. All accounts are created by the admin.

---

### STUDENT DASHBOARD (student/dashboard.php)

**Header:** Student's full name, matric number, logout button

**Main content — if no active clearance request:**
- A message: "You have not submitted a clearance request yet."
- A button: "Submit Clearance Request"
- Clicking the button triggers submit.php which:
  - Creates one clearance_requests record
  - Creates one clearance_items record per department (all status = pending)
  - Logs SUBMIT_REQUEST in audit_logs
  - Redirects back to dashboard

**Main content — if active clearance request exists:**
- Show a progress bar at the top: "X of 5 departments approved"
- Show 5 department cards in a grid, one per department. Each card shows:
  - Department name
  - Status badge: PENDING (grey), APPROVED (green), REJECTED (red)
  - If REJECTED: show the rejection reason text below the badge
  - If REJECTED: show a "Resubmit" button that links to resubmit.php?department_id=XXX
- If ALL 5 items are approved:
  - Show a green success banner: "Your clearance is complete!"
  - Show a button: "Download Clearance Certificate" → links to certificate.php

Use Supabase real-time subscription (JavaScript client) to update card statuses without page refresh when an officer acts on a request.

---

### RESUBMIT PAGE (student/resubmit.php)

Accessed via: resubmit.php?department_id=XXX

**Content:**
- Show department name
- Show original rejection reason
- A textarea: "Explain how you have resolved this issue"
- Button: "Resubmit to [Department Name]"

On submit:
- Update the clearance_item status back to 'pending'
- Clear the rejection_reason field
- Log RESUBMIT_ITEM in audit_logs
- Trigger email notification to the officer of that department (PHPMailer):
  - Subject: "Clearance Resubmission — [Student Full Name]"
  - Body: "[Student Name] (Matric: [matric_no]) has resubmitted their clearance request to your department. Please log in to review."
- Redirect back to student dashboard with success message

---

### CERTIFICATE PAGE (student/certificate.php)

Only accessible if all clearance_items for the student's request are approved. If not, redirect to dashboard.

On load:
- Generate a PDF using TCPDF
- Certificate content:
  - University name at top
  - Title: "CLEARANCE CERTIFICATE"
  - Student Full Name
  - Matric Number
  - Department: Computer Science
  - Date of Clearance: [date all items were approved]
  - Unique Reference Code: CU-[year]-[first 8 chars of request_id uppercase]
  - A statement: "This is to certify that the above-named student has successfully completed all clearance requirements and has no outstanding obligations to the university."
  - Signature lines for Registrar and HOD
- Log GENERATE_CERTIFICATE in audit_logs
- Output the PDF as a download

---

### OFFICER DASHBOARD (officer/dashboard.php)

**Header:** Officer name, department name, logout button

**Main content:**
- Page title: "Pending Clearance Requests"
- A table showing all clearance_items for this officer's department where status = 'pending'
- Table columns: Student Name | Matric Number | Date Submitted | Action
- "Action" column has a button: "Review" → links to review.php?item_id=XXX
- If no pending items: show "No pending requests at this time."

---

### OFFICER REVIEW PAGE (officer/review.php)

Accessed via: review.php?item_id=XXX

**Content:**
- Student full name
- Matric number
- Date request submitted
- If this is a resubmission: show a note "This is a resubmission" and show the student's resubmission explanation

**Actions:**
- Button: "Approve" (green)
- Button: "Reject" (red) — clicking this reveals a textarea: "Reason for rejection (required)"

**On Approve:**
- Update clearance_item status to 'approved'
- Update reviewed_by = officer's user_id, reviewed_at = NOW()
- Log APPROVE_ITEM in audit_logs
- Send email to student (PHPMailer):
  - Subject: "Clearance Update — [Department Name] Approved"
  - Body: "Dear [Student Name], your clearance request has been approved by the [Department Name]. Please log in to check your overall clearance status."
- Check if ALL clearance_items for the request are now approved. If yes:
  - Update clearance_request status to 'approved'
- Redirect to officer dashboard with success message

**On Reject:**
- Require rejection reason field to be filled (validate server-side)
- Update clearance_item status to 'rejected', save rejection_reason
- Update reviewed_by = officer's user_id, reviewed_at = NOW()
- Log REJECT_ITEM in audit_logs
- Send email to student (PHPMailer):
  - Subject: "Clearance Update — [Department Name] Rejected"
  - Body: "Dear [Student Name], your clearance request has been rejected by the [Department Name]. Reason: [rejection_reason]. Please log in to view the details and resubmit."
- Redirect to officer dashboard with message

---

### ADMIN DASHBOARD (admin/dashboard.php)

**Header:** Admin name, navigation links, logout button

**Navigation links:** Dashboard | Manage Users | Audit Log

**Dashboard content — summary cards at the top:**
- Total Clearance Requests
- Approved
- Pending / In Progress
- Rejected

**Below cards — a table of all clearance_requests:**
- Columns: Student Name | Matric No | Status | Date Submitted | Action
- Status shown as coloured badge
- "Action" column: "View / Override" → links to override.php?request_id=XXX

---

### ADMIN OVERRIDE PAGE (admin/override.php)

Accessed via: override.php?request_id=XXX

**Content:**
- Student name, matric number, overall request status
- A table showing all 5 clearance_items with their current status and any rejection reasons

**Per item:**
- A dropdown to manually set status: Pending / Approved / Rejected
- If setting to Rejected: show a text input for reason
- Button: "Apply Override" per item

On override:
- Update the clearance_item directly
- Log ADMIN_OVERRIDE in audit_logs with the admin's user_id
- If all items now approved after override: update clearance_request status to 'approved'
- Redirect back to same page with success message

---

### ADMIN MANAGE USERS (admin/users.php)

**Content:**
- A table of all users with columns: Full Name | Role | Matric No / Email | Department (if officer) | Actions
- "Actions" column: Edit | Delete (with confirmation prompt before delete)
- A button at top: "Add New User" → opens a form (on same page, toggle visibility) with fields:
  - Full Name
  - Role (dropdown: student / officer / admin)
  - If student: Matric Number field appears
  - If officer or admin: Email field appears
  - If officer: Department dropdown appears
  - Password (will be bcrypt hashed on save)
- On save: insert into users table with hashed password

---

### ADMIN AUDIT LOG (admin/audit.php)

**Content:**
- Page title: "System Audit Log"
- A filterable table showing all audit_log entries
- Columns: Timestamp | User Name | Role | Action | Affected Record ID
- Filter bar at top: filter by Action type or by date range
- Entries sorted newest first
- Pagination: 25 entries per page

---

## EMAIL NOTIFICATIONS

Configure PHPMailer in /includes/mailer.php with the following settings:

```php
$mail->isSMTP();
$mail->Host       = SMTP_HOST;       // from config.php
$mail->SMTPAuth   = true;
$mail->Username   = SMTP_USER;       // from config.php
$mail->Password   = SMTP_PASS;       // from config.php
$mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
$mail->Port       = 587;
$mail->setFrom(SMTP_FROM, 'Caleb University Clearance System');
$mail->isHTML(true);
```

All email sending should be wrapped in try/catch. If sending fails, log the failure to the notifications table (email_sent = false) but do NOT roll back the clearance action. The action is recorded regardless.

---

## UI DESIGN GUIDELINES

- Clean, professional look appropriate for a university administrative system
- Colour scheme: navy blue (#003366) as primary, white backgrounds, green (#28a745) for approved, red (#dc3545) for rejected, grey (#6c757d) for pending
- Bootstrap 5 for all layout and components
- Mobile responsive — must work correctly on screens from 375px wide upward
- All forms must validate client-side (HTML5 required attributes + JS) AND server-side (PHP)
- Success messages: green alert box at top of page
- Error messages: red alert box at top of page
- All tables should be striped and hoverable (Bootstrap table-striped table-hover)

---

## SECURITY REQUIREMENTS

- All pages (except login) must check PHP session at the top and redirect to login if not authenticated
- Role enforcement: student pages check role === 'student', officer pages check role === 'officer', admin pages check role === 'admin'. Wrong role → redirect to correct dashboard
- All user inputs must be sanitised before use in queries (use prepared statements or Supabase API — never raw string concatenation in SQL)
- CSRF protection: include a CSRF token in all forms, validate on submission
- Passwords: bcrypt only, never logged or displayed anywhere
- Certificate page: verify all clearance_items are approved before generating — never generate for an incomplete clearance

---

## CONSTRAINTS & NOTES

- A student can only have ONE active clearance request at a time. If they already have one, the submit button should not appear — show their current request status instead
- Resubmission only targets the specific rejected department — other departments' approved statuses are not affected
- The overall clearance_request status updates to 'approved' automatically only when ALL 5 clearance_items are approved
- Officers only see requests assigned to their department — they cannot see other departments' queues
- The certificate reference code format is: CU-[YEAR]-[FIRST 8 CHARS OF REQUEST_ID IN UPPERCASE]
- All timestamps should be stored and displayed in West Africa Time (WAT, UTC+1)
- Config values (DB URL, API key, SMTP credentials) must be in config.php and never hardcoded in other files
- No student registration on the public site — all accounts created by admin only

---

## DELIVERABLES

Build all pages listed above as working PHP files. Each page should be fully functional end-to-end — not mockups or placeholders. The database interactions, session handling, email sending, PDF generation, and real-time updates should all work.

Start with:
1. config.php and database setup (Supabase tables + RLS)
2. /includes/ files (db.php, auth_check.php, mailer.php, functions.php)
3. auth/login.php and auth/logout.php
4. Student flow (dashboard, submit, resubmit, certificate)
5. Officer flow (dashboard, review)
6. Admin flow (dashboard, users, override, audit)
