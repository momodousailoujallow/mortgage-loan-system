-- SailouMortgage Database
-- Author: Momodou Sailou Jallow
-- PostgreSQL
-- Installation script for a new database

BEGIN;

CREATE SCHEMA IF NOT EXISTS mortgage_app;

SET LOCAL search_path TO mortgage_app;

-- 1. Borrower

CREATE TABLE borrower (
    borrower_id SERIAL PRIMARY KEY,
    first_name VARCHAR(50) NOT NULL CHECK (BTRIM(first_name) <> ''),
    last_name VARCHAR(50) NOT NULL CHECK (BTRIM(last_name) <> ''),
    email VARCHAR(150) UNIQUE NOT NULL CHECK (POSITION('@' IN email) > 1),
    phone VARCHAR(20),
    date_of_birth DATE,
    employment_status VARCHAR(50),
    password_hash TEXT NOT NULL CHECK (BTRIM(password_hash) <> ''),
    reset_token_hash TEXT,
    reset_token_expires_at TIMESTAMPTZ,
    profile_image VARCHAR(255)
);

-- 2. Broker / Staff

CREATE TABLE broker (
    broker_id SERIAL PRIMARY KEY,
    first_name VARCHAR(50) NOT NULL CHECK (BTRIM(first_name) <> ''),
    last_name VARCHAR(50) NOT NULL CHECK (BTRIM(last_name) <> ''),
    email VARCHAR(150) UNIQUE NOT NULL CHECK (POSITION('@' IN email) > 1),
    phone VARCHAR(20),
    hire_date DATE,
    role VARCHAR(50) NOT NULL
        CHECK (role IN ('admin', 'supervisor', 'broker')),
    password_hash TEXT NOT NULL CHECK (BTRIM(password_hash) <> ''),
    supervisor_id INTEGER REFERENCES broker(broker_id),
    reset_token_hash TEXT,
    reset_token_expires_at TIMESTAMPTZ,
    profile_image VARCHAR(255),

    CHECK (supervisor_id IS NULL OR supervisor_id <> broker_id)
);

-- 3. Property

CREATE TABLE property (
    property_id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    street_address VARCHAR(255) NOT NULL CHECK (BTRIM(street_address) <> ''),
    city VARCHAR(255) NOT NULL,
    state VARCHAR(100) NOT NULL,
    zip_code VARCHAR(20) NOT NULL CHECK (BTRIM(zip_code) <> ''),
    property_type VARCHAR(100) NOT NULL,
    estimated_value NUMERIC(12,2) NOT NULL CHECK (estimated_value > 0)
);

-- 4. Loan Product

CREATE TABLE loanproduct (
    product_id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    product_name VARCHAR(100) NOT NULL UNIQUE,
    product_type VARCHAR(100) NOT NULL,
    term_years INTEGER NOT NULL CHECK (term_years > 0),
    minimum_down_payment NUMERIC(5,2) NOT NULL
        CHECK (minimum_down_payment BETWEEN 0 AND 100),
    base_interest_rate NUMERIC(5,2) NOT NULL
        CHECK (base_interest_rate BETWEEN 0 AND 100)
);

-- 5. Document Types

CREATE TABLE document (
    document_type VARCHAR(50) PRIMARY KEY CHECK (BTRIM(document_type) <> ''),
    description VARCHAR(255) NOT NULL CHECK (BTRIM(description) <> '')
);

-- 6. Loan Application

CREATE TABLE loanapplication (
    application_id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    application_date DATE NOT NULL DEFAULT CURRENT_DATE,
    application_type VARCHAR(20) NOT NULL DEFAULT 'Individual'
        CHECK (application_type IN ('Individual', 'Joint')),

    requested_loan_amount NUMERIC(12,2)
        CHECK (requested_loan_amount > 0),

    expected_closing_date DATE,
    actual_closing_date DATE,

    application_status VARCHAR(50) NOT NULL DEFAULT 'Draft'
        CHECK (application_status IN (
            'Draft', 'Pending', 'Submitted', 'Under Review',
            'Approved', 'Denied', 'Rejected', 'Closed'
        )),

    broker_id INTEGER REFERENCES broker(broker_id)
        ON DELETE RESTRICT,

    supervisor_id INTEGER REFERENCES broker(broker_id)
        ON DELETE RESTRICT,

    property_id INTEGER REFERENCES property(property_id)
        ON DELETE RESTRICT,

    CHECK (expected_closing_date >= application_date),
    CHECK (actual_closing_date >= application_date),

    CONSTRAINT chk_application_submission CHECK (
        application_status = 'Draft'
        OR (
            requested_loan_amount IS NOT NULL
            AND expected_closing_date IS NOT NULL
            AND property_id IS NOT NULL
            AND supervisor_id IS NOT NULL
            AND broker_id IS NOT NULL
        )
    )
);

-- 7. Submits (Borrower-Application Relationship)

CREATE TABLE submits (
    borrower_id INTEGER NOT NULL
        REFERENCES borrower(borrower_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,

    application_id INTEGER NOT NULL
        REFERENCES loanapplication(application_id)
        ON UPDATE CASCADE ON DELETE CASCADE,

    is_primary BOOLEAN NOT NULL DEFAULT TRUE,

    PRIMARY KEY (borrower_id, application_id)
);

CREATE UNIQUE INDEX uq_application_primary_borrower
ON submits (application_id)
WHERE is_primary = TRUE;

-- 8. Application Loan Product

CREATE TABLE applicationloanproduct (
    application_id INTEGER NOT NULL
        REFERENCES loanapplication(application_id)
        ON UPDATE CASCADE ON DELETE CASCADE,

    product_id INTEGER NOT NULL
        REFERENCES loanproduct(product_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,

    quoted_interest_rate NUMERIC(5,2) NOT NULL
        CHECK (quoted_interest_rate BETWEEN 0 AND 100),

    quoted_loan_amount NUMERIC(12,2) NOT NULL
        CHECK (quoted_loan_amount > 0),

    quoted_date DATE NOT NULL,
    is_selected BOOLEAN NOT NULL DEFAULT FALSE,
    staff_confirmed_at TIMESTAMPTZ,

    PRIMARY KEY (application_id, product_id),

    CONSTRAINT quote_confirmation_selected CHECK (
        staff_confirmed_at IS NULL OR is_selected IS TRUE
    )
);

CREATE UNIQUE INDEX uq_one_selected_product_per_application
ON applicationloanproduct (application_id)
WHERE is_selected = TRUE;

CREATE UNIQUE INDEX quote_one_confirmed
ON applicationloanproduct (application_id)
WHERE staff_confirmed_at IS NOT NULL;

-- 9. Application Document

CREATE TABLE applicationdocument (
    application_id INTEGER NOT NULL
        REFERENCES loanapplication(application_id)
        ON UPDATE CASCADE ON DELETE CASCADE,

    document_number INTEGER NOT NULL CHECK (document_number > 0),
    borrower_id INTEGER NOT NULL,

    status VARCHAR(50) NOT NULL CHECK (
        status IN (
            'Missing', 'Requested', 'Received',
            'Verified', 'Rejected'
        )
    ),

    expiration_date DATE,
    upload_date DATE,
    notes VARCHAR(255),
    storage_key VARCHAR(64),

    document_type VARCHAR(50) NOT NULL
        REFERENCES document(document_type)
        ON UPDATE CASCADE ON DELETE RESTRICT,

    PRIMARY KEY (application_id, document_number),

    FOREIGN KEY (borrower_id, application_id)
        REFERENCES submits(borrower_id, application_id)
        ON DELETE CASCADE,

    CHECK (expiration_date >= upload_date)
);

-- 10. Task

CREATE TABLE task (
    task_id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    description VARCHAR(255) NOT NULL CHECK (BTRIM(description) <> ''),
    due_date DATE NOT NULL,

    priority VARCHAR(50) NOT NULL
        CHECK (priority IN ('Low', 'Medium', 'High')),

    task_status VARCHAR(50) NOT NULL DEFAULT 'Not Started'
        CHECK (task_status IN (
            'Not Started', 'In Progress', 'Completed'
        )),

    completion_date DATE,

    application_id INTEGER NOT NULL
        REFERENCES loanapplication(application_id)
        ON UPDATE CASCADE ON DELETE CASCADE,

    assigned_broker_id INTEGER
        REFERENCES broker(broker_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,

    CHECK (
        (task_status = 'Completed' AND completion_date IS NOT NULL)
        OR
        (task_status <> 'Completed' AND completion_date IS NULL)
    )
);

-- 11. Borrower Quote Responses

CREATE TABLE quote_response (
    application_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    borrower_id INTEGER NOT NULL,

    response VARCHAR(8) NOT NULL
        CHECK (response IN ('Accepted', 'Rejected')),

    responded_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (application_id, product_id, borrower_id),

    FOREIGN KEY (application_id, product_id)
        REFERENCES applicationloanproduct(application_id, product_id)
        ON DELETE CASCADE,

    FOREIGN KEY (borrower_id, application_id)
        REFERENCES submits(borrower_id, application_id)
        ON DELETE CASCADE
);

CREATE UNIQUE INDEX quote_response_one_accept
ON quote_response (application_id, borrower_id)
WHERE response = 'Accepted';

-- 12. Joint Application Invitations

CREATE TABLE joint_application_invitation (
    invitation_id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,

    application_id INTEGER NOT NULL,
    invited_by_borrower_id INTEGER NOT NULL,
    invited_borrower_id INTEGER NOT NULL,

    invitation_status VARCHAR(20) NOT NULL DEFAULT 'Pending'
        CHECK (invitation_status IN (
            'Pending', 'Accepted', 'Declined', 'Cancelled'
        )),

    token_hash TEXT NOT NULL,

    invited_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMPTZ NOT NULL,
    responded_at TIMESTAMPTZ,

    CHECK (invited_by_borrower_id <> invited_borrower_id),

    UNIQUE (application_id, invited_borrower_id),

    FOREIGN KEY (invited_by_borrower_id, application_id)
        REFERENCES submits(borrower_id, application_id)
        ON DELETE CASCADE,

    FOREIGN KEY (invited_borrower_id)
        REFERENCES borrower(borrower_id)
        ON DELETE RESTRICT
);

COMMIT;