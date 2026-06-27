# Online Automated Student Clearance System (OASCS)

This is a PHP-based web application. Below are the instructions to set up and run the project locally.

## Setup Instructions

### 1. Download Required Libraries
The project requires `PHPMailer` and `TCPDF` (saved in the `vendor/` directory). If you haven't downloaded them yet, run:
```bash
python download_libs.py
```

### 2. Database Migration (Supabase)
To set up the database tables, policies, and default users, run the migration script:
```bash
php migrate.php
```
*Note: Make sure your database connection details are correctly configured in `config.php` before running migrations.*

---

## How to Run the Project

Run the PHP built-in web server inside this project directory:

```bash
php -S localhost:8000
```

Once started, open your web browser and navigate to:
**[http://localhost:8000](http://localhost:8000)**

---

## Default Login Credentials

After migration, you can log in using these credentials:

- **Admin Dashboard:**
  - **Email:** `admin@oascs.edu.ng`
  - **Password:** `AdminPass123!`

- **Officer Dashboard:**
  - **Email:** `officer@oascs.edu.ng`
  - **Password:** `OfficerPass123!`

- **Student Dashboard:**
  - **Matric Number:** `22/10001`
  - **Password:** `12345`
