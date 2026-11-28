# After-Sales Service Information System (ASSIS)

**Candidate:** Najma Hassan (ADM: BIT/2024/48669)  
**Institution:** Mount Kenya University – School of Computing and Informatics  
**Architecture:** Three-Tier Architecture (Presentation: HTML5/Bootstrap 5; Application: PHP; Data: MySQL)  
**Methodological Model:** Rapid Application Development (RAD) (Martin, 1991)

---

## 1. Project Directory Structure

```
after-sales-system/
├── config/
│   └── database.php           # mysqli connection, base URL helper, session & CSRF security
├── database/
│   └── schema.sql             # Complete 3NF DDL schema for all 10 core tables + USERS
├── DATABASE_DOCUMENTATION.md  # As-built ERD, data dictionary, table and relationship reference
├── includes/
│   ├── auth.php               # Role-Based Access Control (RBAC) & session guards
│   ├── header.php             # Responsive Bootstrap 5 header & dynamic RBAC navbar
│   └── footer.php             # Common footer, copyright, and script links
├── assets/
│   ├── css/
│   │   └── style.css          # Cohesive UI styling, stat cards, badges & print styles
│   └── js/
│       └── main.js            # Auto-dismissing alerts, confirm guards, print triggers
├── auth/
│   ├── login.php              # Secure login interface (Figure 5.2 in proposal)
│   └── logout.php             # Session termination script
├── customers/
│   ├── index.php              # Customer directory with search & product counter
│   ├── create.php             # Customer registration form (Figure 5.3 in proposal)
│   └── view.php               # Customer profile with linked requests and service records (not an audit history)
├── products/
│   ├── index.php              # Equipment registry with warranty status indicators
│   └── create.php             # Product registration linked to customer & warranty terms
├── requests/
│   ├── index.php              # Service request list with status & priority filters
│   ├── create.php             # Request logging with in-flow equipment registration
│   └── view.php               # Complete lifecycle ticket view & technician assignment
├── technicians/
│   ├── index.php              # Technician specialist directory & workload counters
│   └── workbench.php          # Technician repair workbench & atomic parts deduction
├── inventory/
│   └── index.php              # Spare parts inventory, reorder alerts, and stock-in
├── billing/
│   ├── index.php              # Invoices directory with payment status filters
│   └── view.php               # Printable official service invoice (Labour + Parts total)
├── feedback/
│   ├── index.php              # Customer feedback list & average CSAT rating
│   └── create.php             # Customer rating (1-5 stars) and comments capture
├── reports/
│   ├── index.php              # Management reporting dashboard
│   ├── status.php             # Service Request Status Report (Figure 5.5 wireframe)
│   ├── workload.php           # Technician workload & throughput report
│   └── inventory.php          # Spare parts inventory valuation & reorder report
├── dashboard.php              # Role-tailored operational KPI dashboard
├── index.php                  # Entry router (redirects to dashboard or login)
├── ROADMAP.md                 # 21-Week RAD project implementation roadmap
└── TECHNICAL_SPECIFICATION.md # Complete technical specification document
```

---

## 2. Local Setup & Execution Guide (XAMPP Environment)

### Step 1: Copy to Web Root

Copy or link the `after-sales-system` directory into your XAMPP web server directory:

```
C:\xampp\htdocs\after-sales-system
```

### Step 2: Database Initialization

1. Start **Apache** and **MySQL** in your XAMPP Control Panel.
2. Open **phpMyAdmin** in your browser (`http://localhost/phpmyadmin`).
3. Click on **Import** and select [`database/schema.sql`](./database/schema.sql) (Creates `assis_db` and all relational tables).

   _(Note: Alternatively, ASSIS automatically creates the database and executes `schema.sql` on first launch only when the configured database does not exist.)_

   If the database already exists but its tables are missing, automatic initialization will not run. Import [`database/schema.sql`](./database/schema.sql) manually through phpMyAdmin to create the tables. The schema targets `assis_db`, so make sure this matches the database configured by `DB_NAME`.

   For an existing database, also run [`database/migrations/002_add_warranty_invoice_coverage.sql`](./database/migrations/002_add_warranty_invoice_coverage.sql) in phpMyAdmin.

   Warranty coverage is applied automatically when a repair is completed between the registered warranty start and end dates, inclusive. Covered invoices show `No Charge` with a zero balance; warranty terms are stored for reference and are not interpreted by the system.

### Step 3: First-Run Administrator Registration

1. Navigate to the application in a web browser:
   ```
   http://localhost/after-sales-system/
   ```
2. On a fresh installation, the sign-in page shows a link to the **Administrator Setup** screen (`/auth/register.php`); the setup screen links back to sign-in.
3. Enter the **Full Name**, **Username**, and **Password** to register the primary Administrator account. No setup key is required. The first successful registration creates the Admin account; the setup screen closes once any user account exists.
4. Sign in to access the system. You can then register Front Desk and Technician staff via **Settings > Staff User Management** (`/users/index.php`).

**Initial setup security:** On a fresh database, the first person who can reach the setup page can create the Admin account. Keep the application on a trusted network until setup is complete and use a strong password.

### Production security

- Serve the application only over HTTPS. In production, set `APP_ENV=production` in the PHP/Apache environment so session cookies are marked `Secure`, including when TLS terminates at a trusted reverse proxy.
- If deployed behind a reverse proxy, configure the web server to populate `REMOTE_ADDR` with the verified client address; the application does not trust user-supplied forwarding headers.
- Session cookies use `HttpOnly`, `SameSite=Lax`, strict session IDs, and cookie-only transport.
- Authenticated sessions are revalidated against the user's active account on each protected request and expire after 30 minutes of inactivity.
- Application-generated report times use the `Africa/Nairobi` timezone.
- New and reset passwords must be at least 8 characters and no more than 72 bytes (the current bcrypt input limit). Existing accounts are not forcibly reset.

---

## 3. User Roles & Access Control

ASSIS strictly enforces Role-Based Access Control (RBAC) across three operational roles:

| Role                        | Operational Scope                                                                                                                  | Account Creation                                                                                           |
| --------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| **Service Manager (Admin)** | Full administrative control, technician management, inventory, management reports, and staff user management.                      | Created during initial system setup (`/auth/register.php`).                                                |
| **Front Desk / Reception**  | Customer registration, equipment linking, service request logging, invoice distribution, feedback collection.                      | Registered by Administrator under **Settings > Staff Users**.                                              |
| **Technician**              | Access assigned work orders on the Technician Workbench (`/technicians/workbench.php`), record actions taken, consume spare parts. | Registered by Administrator under **Settings > Staff Users** and linked to a Technician specialist record. |

---

## 4. Key Proposal Compliance Highlights

- **RAD Model:** Organized cleanly across modular slices corresponding to the 4 RAD phases defined in [ROADMAP.md](./ROADMAP.md).
- **Three-Tier Architecture:** Complete separation of presentation (HTML5/Bootstrap 5), application logic (PHP), and data persistence (MySQL).
- **Wireframe Fidelity:** Interfaces faithfully reproduce Figure 5.2 (Login), Figure 5.3 (Customer Registration), Figure 5.4 (Service Request Form), and Figure 5.5 (Service Request Status Report).
- **Scope Discipline:** Strictly internal after-sales workflow without external payment gateway dependencies, customer self-service portals, or mobile app distractions.
