# OASCS — ADDITIONAL FEATURES PROMPT
## Build on top of the existing system. Do not rebuild what already exists.

---

## OVERVIEW

The core system is already built. This prompt adds 6 new features to the existing codebase. Read the existing files before making changes so nothing breaks. All new database changes should be added to schema.sql and migrated carefully.

---

## FEATURE 1: FORCE PASSWORD CHANGE ON FIRST LOGIN

### Database Change
Add one column to the existing `users` table:
```sql
ALTER TABLE users ADD COLUMN password_changed BOOLEAN DEFAULT FALSE;
```
For existing users (admin, officers) set this to TRUE since they already have real passwords. For students created via admin or CSV import, this defaults to FALSE.

### New File: student/change_password.php
A simple page with:
- Current password field
- New password field
- Confirm new password field
- Submit button

On submit:
- Verify current password matches bcrypt hash in DB
- Verify new password and confirm match
- Verify new password is at least 8 characters
- Update password_hash in users table with new bcrypt hash
- Set password_changed = TRUE
- Log action in audit_logs: action = 'PASSWORD_CHANGED'
- Redirect to student/dashboard.php with success message

### Login Flow Change (auth/login.php)
After successful student login, before redirecting to dashboard:
- Check if password_changed === FALSE
- If FALSE → redirect to student/change_password.php instead of dashboard
- Show message on change_password.php: "Your account was created with a default password. Please set a new password before continuing."
- Student cannot access any other page until password is changed. Add check in includes/auth_check.php: if role is student and password_changed is FALSE and current page is not change_password.php → redirect to change_password.php

---

## FEATURE 2: STUDENT SEES COMPLETED CLEARANCE + RE-DOWNLOAD CERTIFICATE

### Change to student/dashboard.php
The dashboard already handles active (in_progress/pending) requests. Extend it to also handle completed ones:

- If clearance_request status = 'approved':
  - Show a green banner: "Your clearance is complete!"
  - Show all 5 department cards with green APPROVED badges
  - Show the clearance completion date
  - Show a prominent button: "Download Clearance Certificate" → student/certificate.php
  - Do NOT show a "Submit New Request" button (clearance is done)

- If clearance_request status = 'rejected' (admin closed it):
  - Show a red banner explaining the request was closed
  - Show department cards with their final statuses

Make sure certificate.php does not regenerate a new PDF every visit — check if the request is approved, then generate and serve the PDF. The reference code stays the same (based on request_id so it never changes).

---

## FEATURE 3: ADMIN RESETS STUDENT PASSWORD

### Change to admin/users.php
In the Actions column of the users table, add a "Reset Password" button alongside Edit and Delete. This button only appears for users with role = 'student'.

On click:
- Show a confirmation dialog: "Reset [Student Name]'s password to the default (12345)? They will be required to change it on next login."
- On confirm → POST to a handler (can be at the bottom of users.php or a separate admin/reset_password.php)
- Handler:
  - Updates password_hash to bcrypt hash of '12345'
  - Sets password_changed = FALSE
  - Logs action in audit_logs: action = 'PASSWORD_RESET', affected_record_id = student's user_id
  - Returns success message

---

## FEATURE 4: STUDENT PROFILE PAGE

### New File: student/profile.php

**Layout:**
- Page title: "My Profile"
- A clean card showing the student's information (read-only, they cannot edit):
  - Full Name
  - Matric Number
  - Department
  - Level (e.g. 400L)
  - Email (if present, otherwise show "N/A")
  - Account created date
- A section below: "Security"
  - A button: "Change Password" → links to student/change_password.php

### Navigation
Add a "My Profile" link to the student dashboard header/navbar alongside the logout button.

---

## FEATURE 5: CSV BULK STUDENT IMPORT + DEMO SEED DATA

### New File: admin/import_students.php

**Page Layout:**
- Page title: "Import Students"
- A download link for a CSV template file with headers:
  `full_name, matric_no, department_name, level`
- A file upload form accepting .csv files only
- A "Import" button
- Below the form: show results after import (how many succeeded, how many failed and why)

**Import Logic:**
- Parse the uploaded CSV row by row
- For each row:
  - Validate full_name and matric_no are not empty
  - Check matric_no does not already exist in users table
  - Look up department_id from departments table by matching department_name (case-insensitive)
  - If department not found: skip row, log error "Unknown department: [name]"
  - Create user record:
    - role = 'student'
    - password_hash = bcrypt hash of '12345'
    - password_changed = FALSE
  - Log action in audit_logs: action = 'STUDENT_IMPORTED'
- After processing all rows: show summary table of results
- Add "Import Students" link in the admin navigation alongside Manage Users

### Demo Seed Data
Create a file: `seed_students.csv` in the project root with 25 realistic Nigerian student records across all 5 departments and levels 100L to 500L. Use realistic Nigerian names. Example format:

```
full_name,matric_no,department_name,level
Adewale Babatunde Segun,22/10001,Computer Science,400L
Chidinma Okafor Ngozi,22/10002,Computer Science,400L
Emeka Nwosu Chukwuemeka,21/10003,Computer Science,500L
Fatimah Abdullahi Lawal,22/10004,Computer Science,400L
Oluwaseun Adeleke Taiwo,22/10005,Computer Science,400L
Amaka Obi Chisom,21/10006,Computer Science,500L
Yusuf Ibrahim Musa,22/10007,Computer Science,400L
Blessing Eze Nkiruka,22/10008,Computer Science,400L
Tunde Akinwale Olamide,21/10009,Computer Science,500L
Nneka Okonkwo Adaeze,22/10010,Computer Science,400L
Suleiman Garba Usman,22/10011,Computer Science,400L
Ifeoma Chukwu Obiageli,22/10012,Computer Science,400L
Kayode Adeyemi Oluwafemi,21/10013,Computer Science,500L
Aisha Bello Hauwa,22/10014,Computer Science,400L
Chukwudi Eze Ifeanyi,22/10015,Computer Science,400L
Olabisi Ogunleye Folake,22/10016,Computer Science,400L
Abdulrahman Sani Idris,21/10017,Computer Science,500L
Temitope Oladele Omowunmi,22/10018,Computer Science,400L
Ugochi Nwosu Adanna,22/10019,Computer Science,400L
Rotimi Adebayo Oluwasegun,22/10020,Computer Science,400L
Zainab Umar Fatima,22/10021,Computer Science,400L
Obinna Onyeka Chinedu,21/10022,Computer Science,500L
Folasade Adesanya Kehinde,22/10023,Computer Science,400L
Musa Danjuma Haruna,22/10024,Computer Science,400L
Precious Okonkwo Adaora,22/10025,Computer Science,400L
```

Note: All students are in Computer Science since this is a Computer Science department project. The admin can use this CSV to bulk import all 25 students via the import page during the demo.

---

## FEATURE 6: PER-DEPARTMENT DOCUMENT UPLOAD (OPTIONAL)

### Database Change
Add one new table:
```sql
CREATE TABLE clearance_documents (
  document_id   UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  item_id       UUID REFERENCES clearance_items(item_id) NOT NULL,
  student_id    UUID REFERENCES users(user_id) NOT NULL,
  file_name     VARCHAR(255) NOT NULL,
  file_url      TEXT NOT NULL,
  uploaded_at   TIMESTAMP DEFAULT NOW()
);
```

Create a private Supabase Storage bucket called `clearance-documents`. Files in this bucket are not publicly accessible — they are accessed via signed URLs generated server-side.

### RLS on clearance_documents
- Students can INSERT and SELECT their own documents (where student_id = auth.uid())
- Officers can SELECT documents where the item's department_id matches their department
- Admins have full access

### Change to student/dashboard.php — Card Click Behaviour

Each department card is currently static. Make each card clickable. On click, open a **modal** (Bootstrap modal) showing:

**Modal content:**
- Department name and icon
- Current status badge (Pending / Approved / Rejected)
- If Rejected: show rejection reason
- A divider line
- Section title: "Supporting Document (Optional)"
- A small helper text explaining what this department may need:
  - Academic Department: "e.g. Course registration form, result printout"
  - Bursary: "e.g. Payment receipt, fee clearance letter. Note: The Bursary office will also verify independently."
  - Hostel Management: "e.g. Room handover confirmation"
  - Library: "e.g. Library clearance slip"
  - Registrar's Office: "e.g. Any relevant administrative document"
- If no document uploaded yet:
  - File input field (accepts PDF, JPG, PNG — max 5MB)
  - Optional note/message textarea: "Add a note to the officer (optional)"
  - Upload button: "Upload Document"
- If document already uploaded:
  - Show: "Document uploaded: [filename] on [date]"
  - A button: "Replace Document" (re-shows the file input)
- If status is APPROVED: hide upload section, show: "This department has approved your clearance."
- Upload is NEVER mandatory. If no document is uploaded, the request still goes through normally.

**Upload Handler: student/upload_document.php (POST)**
- Validate file type (PDF, JPG, PNG only) and size (max 5MB)
- Upload file to Supabase Storage bucket `clearance-documents` using the Supabase Storage API
  - File path in bucket: `{student_id}/{item_id}/{original_filename}`
- Get the file URL from Supabase Storage response
- Insert record into clearance_documents table
- Return JSON response: {success: true, file_name: "...", file_url: "..."}
- The modal updates to show the uploaded file confirmation without page refresh

### Change to officer/review.php — Show Uploaded Documents
In the student review panel, add a section:

**"Supporting Documents"**
- Query clearance_documents where item_id matches the current clearance_item
- If document exists:
  - Show filename and upload date
  - Generate a signed URL for the file (valid for 1 hour) using Supabase Storage signed URL API
  - Show a button: "View Document" → opens signed URL in new tab
  - If it's an image: show a small thumbnail preview
- If no document: show "No document uploaded by student."

---

## IMPORTANT NOTES FOR ANTIGRAVITY

1. **Do not touch** the existing core auth flow, session structure, or RLS policies except where explicitly stated above
2. **Database migrations** — add new columns and tables carefully. Do not drop or recreate existing tables
3. **Supabase Storage** — the signed URL generation for private files should happen server-side in PHP using the Supabase Storage REST API with the service role key (from config.php). Never expose the service role key to the frontend
4. The `level` field for students (100L, 200L etc.) needs to be added to the users table:
```sql
ALTER TABLE users ADD COLUMN level VARCHAR(10) DEFAULT NULL;
```
5. The CSV import page should be linked from the admin navigation. Add it next to "Manage Users"
6. For the demo: after importing the seed CSV, the admin should be able to log in as any student using matric number + password `12345` (they will be forced to change it on first login — for demo purposes the instructor may prefer to bypass this, so add a note in the admin panel: "Demo tip: students log in with their matric number and default password 12345")
7. All new pages must go through includes/auth_check.php role verification
8. File uploads should be validated on both client side (JS) and server side (PHP) — never trust client-side validation alone
