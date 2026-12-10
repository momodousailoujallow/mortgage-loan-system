# SailouMortgage

Mortgage Brokerage Loan Management System

## Project Overview

SailouMortgage is a web-based mortgage brokerage management system designed to simplify mortgage applications, document management, broker assignments, and loan processing.

This project was developed for my Database Management Systems and Client/Server Web Development coursework at Idaho State University.

## Technologies Used

- PHP
- PostgreSQL
- HTML5
- CSS3
- JavaScript
- PDO
- PHPMailer
- Composer
- Apache and XAMPP

## User Roles

### Administrator
- Create broker and supervisor accounts.
- Assign brokers to supervisors.
- Manage properties.
- Manage loan products and document types.
- View registered borrowers and staff.

### Supervisor
- Receive mortgage applications through automatic workload-based assignment.
- Assign applications to brokers.
- Create and assign tasks.
- Monitor broker workload and application progress.

### Broker
- Review assigned mortgage applications.
- Request and review borrower documents.
- Create and manage loan quotes.
- Update application status.
- Manage assigned tasks.
- Close approved applications.

### Borrower
- Register and manage an account.
- Create and submit mortgage applications.
- Track application progress.
- Upload requested documents.
- View loan quotes.
- Manage profile and password.

## Security Features

- Role-based access control.
- Password hashing.
- Prepared SQL statements.
- CSRF protection.
- Session-based authentication.
- Email-based password recovery.
- Expiring, single-use password reset tokens.
- Private document storage.
- Authenticated document preview and download.

## Email Integration

The system uses PHPMailer and Gmail SMTP for password recovery and application workflow notifications. Additional notification features are under development.

## Installation Requirements

- PHP 8.2 or later
- PostgreSQL
- Apache or XAMPP
- Composer

Install PHP dependencies using:

`composer install`

Database connections and email credentials must be configured separately. Private configuration files and sensitive documents are excluded from this repository.

## Author

Momodou Sailou Jallow

Computer Science

Idaho State University

Fall 2026