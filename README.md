# SAMS — Student Accommodation Maintenance System
### National Institute of Public Administration (NIPA)

---

## 📋 Project Overview

SAMS is a role-based web application for managing student accommodation maintenance requests. It supports three user roles:

| Role | Description |
|------|------------|
| **Student** | Submit requests, track status, submit feedback |
| **Staff** | Manage assigned tasks, update status, request inventory |
| **Admin** | Full system control: tickets, users, inventory, reports, SLA, audit |

---

## 🚀 Quick Setup (XAMPP/WAMP)

### Step 1 — Copy Files
Place the `/sams` folder inside your web root:
- **XAMPP:** `C:/xampp/htdocs/sams/`
- **WAMP:** `C:/wamp64/www/sams/`

### Step 2 — Create the Database
1. Open **phpMyAdmin** → `http://localhost/phpmyadmin`
2. Create a new database called `sams_db`
3. Import `sams_database.sql` from the project root
4. This will create all tables and seed demo data

### Step 3 — Configure Database
Edit `/config/database.php`:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'sams_db');
define('DB_USER', 'root');       // your MySQL username
define('DB_PASS', '');           // your MySQL password (blank for XAMPP default)
define('BASE_URL', 'http://localhost/sams');
```

### Step 4 — Set Correct Passwords
The SQL seeds use a placeholder hash. Run this SQL to set proper passwords:
```sql
-- Set all demo accounts password to: Admin@123
UPDATE users SET password = '$2y$10$TKh8H1.PfQx37YgCzwiKb.KjNyWgaHb9cbcoQgdIVFlYg7B9tKbui' WHERE 1;
```
Or use the forgot password / admin reset password feature.

### Step 5 — Create Uploads Folder
Create this folder and ensure it is writable:
```
/sams/assets/images/uploads/
/sams/assets/images/uploads/tickets/
```
On Linux/Mac: `chmod 755 assets/images/uploads/`

### Step 6 — Open in Browser
Navigate to: `http://localhost/sams`

---

## 🔑 Demo Login Credentials

| Role | Email | Password |
|------|-------|----------|
| Admin | admin@nipa.ac.zm | password |
| Staff | staff@nipa.ac.zm | password |
| Student | student@nipa.ac.zm | password |

> **Note:** Default demo password is `password` (the SQL uses Laravel's default hash for testing). Change all passwords after setup.

---

## 📁 Project Structure

```
/sams/
├── /config/
│   └── database.php          — DB connection + app constants
│
├── /includes/
│   ├── header.php            — HTML head
│   ├── footer.php            — HTML foot + scripts
│   ├── auth.php              — Session, login, role guards
│   └── functions.php         — Helpers: flash, badges, paginate, upload
│
├── /assets/
│   ├── /css/style.css        — Full UI stylesheet (blue/white theme)
│   ├── /js/script.js         — Sidebar, modals, tables, charts, timer
│   └── /images/uploads/      — Uploaded before/after photos
│
├── /modules/
│   ├── /auth/
│   │   ├── login.php         — Role-based login
│   │   ├── logout.php        — Session destroy
│   │   └── forgot_password.php
│   │
│   ├── /student/
│   │   ├── dashboard.php     — Stats + recent requests
│   │   ├── submit_request.php — New maintenance request form
│   │   ├── my_requests.php   — List + single view + timeline
│   │   ├── feedback.php      — Rate resolved tickets
│   │   └── profile.php       — Update info + change password
│   │
│   ├── /staff/
│   │   ├── dashboard.php     — Active tasks + overdue alerts
│   │   ├── tasks.php         — Filtered task list
│   │   ├── update_task.php   — Status update + time tracking + photos
│   │   ├── task_history.php  — Completed tasks + ratings
│   │   ├── inventory_request.php — Request supplies
│   │   └── profile.php
│   │
│   └── /admin/
│       ├── dashboard.php     — Full analytics + charts + staff workload
│       ├── tickets.php       — Assign + close + auto-assign
│       ├── users.php         — CRUD users + reset passwords
│       ├── inventory.php     — Manage stock + approve requests
│       ├── reports.php       — Date-range reports + charts
│       ├── sla.php           — Live SLA breach tracking
│       ├── feedback.php      — Star ratings overview
│       ├── audit_logs.php    — Full action history
│       └── settings.php      — Announcements + admin profile
│
├── /layouts/
│   ├── student_sidebar.php
│   ├── staff_sidebar.php
│   └── admin_sidebar.php
│
├── index.php                 — Entry point (auto-redirect)
├── sams_database.sql         — Full DB schema + seed data
└── README.md
```

---

## ⚙️ Key Features

### 🎓 Student
- Submit categorized maintenance requests with priority
- Real-time status tracking with activity timeline
- Submit star ratings + comments when resolved
- Profile management + password change

### 🔧 Staff
- View assigned tasks sorted by priority + SLA urgency
- Update status with public/private notes
- Upload before/after repair photos
- Live task timer (tracks time_started → time_completed)
- Request inventory items from stock

### 🛠️ Admin
- Full dashboard with Chart.js analytics
- Manual or **auto-assign** tickets by staff workload
- SLA monitoring with breach alerts (emergency=4h, high=8h, medium=24h, low=72h)
- Inventory management + approve/reject staff supply requests
- Date-range reports with staff performance table
- Feedback aggregation with distribution chart
- Full audit logs with IP tracking
- System announcements by role

---

## 🔐 Security Features
- `password_hash()` / `password_verify()` for all passwords
- PDO prepared statements — no SQL injection
- `htmlspecialchars()` on all output (`e()` helper)
- Role-based access control on every page
- Session regeneration on login
- Audit logging of all actions

---

## 🧰 Tech Stack
- **Backend:** PHP 8.x (Core, no frameworks)
- **Database:** MySQL 8.x with PDO
- **Frontend:** HTML5, CSS3 (custom), Vanilla JS
- **Charts:** Chart.js 4.x (CDN)
- **Fonts:** Google Fonts — Inter

---

## 📞 Support
For issues, contact the NIPA IT Department or refer to system documentation.
