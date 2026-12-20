# SailouMortgage

**Mortgage Brokerage Loan Management System**

SailouMortgage is a PHP and PostgreSQL web application for managing the mortgage application lifecycle, from borrower registration and application submission to document review, loan quotations, staff assignment, approval and closing.

I developed this project for my Database Management Systems and Client/Server Web Development coursework at Idaho State University (Fall 2026).

## Features

| Role | Responsibilities |
| --- | --- |
| Administrator | Create staff accounts, assign supervisors, manage properties and loan products, maintain document types, view borrowers and staff, run reports, and browse application data. |
| Supervisor | Receive applications through workload-based assignment, assign applications to brokers, delegate tasks, and monitor progress. |
| Broker | Review assigned applications, request and verify documents, prepare loan quotations, confirm borrower agreements, update application status, and close eligible applications. |
| Borrower | Register and manage a profile, create individual or joint mortgage applications, invite co-borrowers, upload requested documents, respond to loan quotations, and track application progress. |

Joint applications support co-borrower invitations and require the agreement of all participating borrowers before staff can confirm a selected quote.

### Reports & Analytics

The administrator portal provides three parameterized reports:

- **Loan Pipeline by Status:** Review applications by their current status.
- **Outstanding Documents by Broker:** Identify documentation awaiting action for a selected broker.
- **Loan Product Activity:** Review quotations and selection status for a selected loan product.

Reports support printing through the browser.

### Data Management (CRUD)

The central administrator data management page displays 12 database tables with readable relationship labels. It reuses the application's dedicated create and edit pages for staff and catalog records. Unused properties, loan products and document types can be deleted after checking for related records. Application statuses, quote responses, invitations, tasks and document records remain read-only in this interface; changes are handled through their original workflows.

## Technology Stack

| Layer | Technology |
| --- | --- |
| Frontend | HTML5, CSS3, JavaScript |
| Backend | PHP 8.2+, PDO |
| Database | PostgreSQL, SQL |
| Email | PHPMailer, SMTP |
| Development | XAMPP / Apache, Composer, Git, GitHub |

## Database Design

The database uses the `mortgage_app` PostgreSQL schema. It contains 12 tables, including associative and dependent tables, with primary keys, foreign keys, unique constraints, validation checks and partial unique indexes.

- [Conceptual ER diagram](docs/Conceptual_ERD.png)
- [Relational schema diagram](docs/Relational_Schema.png)
- [Editable ERDPlus model](docs/MortgageER_Final.erdplus)
- [Relational schema and business rules](docs/RELATIONAL_SCHEMA.md)
- [PostgreSQL installation script](database/schema.sql)

![Relational database schema](docs/Relational_Schema.png)

## Project Structure

```text
mortgage-loan-system/
├── admin/           # Administration, reporting and data management
├── borrower/        # Borrower portal and application workflows
├── broker/          # Broker and supervisor workflows
├── staff/           # Staff profile functionality
├── assets/          # CSS, JavaScript and public images
├── includes/        # Shared server-side helpers
├── database/        # Database installation script
├── docs/            # ER diagrams and relational schema documentation
├── composer.json
├── composer.lock
├── index.php
└── README.md
```

## Local Installation

### Prerequisites

- PHP 8.2 or later with the PDO PostgreSQL driver (`pdo_pgsql`)
- PostgreSQL server and a client such as pgAdmin
- Apache (XAMPP is suitable for Windows)
- Composer and Git

### 1. Clone the repository

From PowerShell, while in your Apache document root (for example, `C:\xampp\htdocs`):

```powershell
git clone https://github.com/momodousailoujallow/mortgage-loan-system.git
cd mortgage-loan-system
composer install
```

For an active pull request, check out its feature branch before testing.

### 2. Initialize PostgreSQL

Create a new empty PostgreSQL database (for example, `sailou_mortgage`) and connect to it using pgAdmin. Open and execute [database/schema.sql](database/schema.sql) in that database to create the `mortgage_app` schema and its tables.

The script contains the database structure, not sample users or private records. Do not run it against an existing populated installation.

### 3. Configure the application locally

The application expects a local `includes/db.php` that initializes a PDO connection as `$pdo`. Supply your own PostgreSQL connection settings and use the database created above.

Keep database credentials and SMTP settings outside the public web root and out of Git. The current Windows development installation uses private locations such as:

- `C:\xampp\private\mortgage-documents` — uploaded application documents
- `C:\xampp\private\mortgage-uploads\profiles` — profile pictures
- `C:\xampp\private\mortgage-config.php` — local database configuration
- `C:\xampp\private\mortgage-mail.php` — local mail configuration

Create the private storage directories and allow the PHP process appropriate access to them. Configure PHPMailer with a test SMTP account if testing email features. Adapt these paths for a different environment.

A fresh installation also needs an initial administrator account in `mortgage_app.broker` with a securely generated PHP password hash. Private configuration and the local administrator provisioning script are intentionally not included. A portable example configuration and reproducible administrator setup are planned improvements.

### 4. Run the application

Start Apache and the PostgreSQL server, then open:

```text
http://localhost/mortgage-loan-system/
```

XAMPP's bundled MySQL service is not required. The application uses PostgreSQL.

## Security and Privacy

Implemented controls include role-based access checks, password hashing, prepared SQL statements, CSRF tokens, session-based authentication, expiring single-use password reset tokens, private upload storage, and authenticated document access.

No real borrower records, database credentials, SMTP secrets or private uploaded files should be committed to this repository. The project is an academic prototype and has not undergone an independent security audit; it should not be used to process actual mortgage applications without further review.

## Testing and Project Status

Manual local testing has covered the core individual and joint application workflows, the administrator reports, browsing all 12 data management tables, and creating, editing and deleting an unused test loan product.

Areas for further development and code review:

- Portable configuration and repeatable installation with an initial administrator.
- Automated tests for authorization, database constraints and application workflow transitions.
- Additional input validation and consistent error handling.
- Verified email changes, improved notifications, and user interface refinements.

Payment processing is outside the current project scope.

## Author

**Momodou Sailou Jallow**  
Computer Science, Idaho State University  
Fall 2026
