<?php
// Explicitly list the tables and columns that administrators can view.
// Sensitive fields (password hashes, reset tokens, storage keys, etc.) are
// intentionally NOT selected. Table names never come directly from user input.
//
// Existing dedicated pages handle creation and editing. Only unused catalog
// records may be deleted through Data Management.
return [
    'borrower' => [
        'title' => 'Borrowers',
        'pk' => ['borrower_id'],
        'columns' => ['borrower_id', 'first_name', 'last_name', 'email', 'phone', 'employment_status'],
        'manage' => 'view_borrowers.php',
    ],
    'broker' => [
        'title' => 'Staff',
        'pk' => ['broker_id'],
        'columns' => ['broker_id', 'first_name', 'last_name', 'email', 'role', 'hire_date', 'supervisor_id'],
        'relations' => ['supervisor_id' => 'staff'],
        'manage' => 'view_staff.php',
        'create' => 'create_broker.php',
        'edit' => 'edit_staff.php?id=',
        'description' => 'Manage accounts, assignments and permitted staff deletions through Staff Management.',
    ],
    'property' => [
        'title' => 'Properties',
        'pk' => ['property_id'],
        'columns' => ['property_id', 'street_address', 'city', 'state', 'zip_code', 'property_type', 'estimated_value'],
        'manage' => 'view_properties.php',
        'create' => 'add_property.php',
        'edit' => 'edit_property.php?id=',
        'delete' => true,
        'references' => [
            'SELECT 1 FROM mortgage_app.loanapplication WHERE property_id = :id LIMIT 1'
        ],
    ],
    'loanproduct' => [
        'title' => 'Loan Products',
        'pk' => ['product_id'],
        'columns' => ['product_id', 'product_name', 'product_type', 'term_years', 'minimum_down_payment', 'base_interest_rate'],
        'manage' => 'view_loan_products.php',
        'create' => 'add_loan_product.php',
        'edit' => 'edit_loan_product.php?id=',
        'delete' => true,
        'references' => [
            'SELECT 1 FROM mortgage_app.applicationloanproduct WHERE product_id = :id LIMIT 1'
        ],
    ],
    'document' => [
        'title' => 'Document Types',
        'pk' => ['document_type'],
        'columns' => ['document_type', 'description'],
        'manage' => 'view_document_types.php',
        'create' => 'add_document_type.php',
        'edit' => 'edit_document_type.php?type=',
        'delete' => true,
        'references' => [
            'SELECT 1 FROM mortgage_app.applicationdocument WHERE document_type = :id LIMIT 1'
        ],
    ],
    'loanapplication' => [
        'title' => 'Loan Applications',
        'pk' => ['application_id'],
        'columns' => ['application_id', 'application_type', 'application_date', 'application_status', 'requested_loan_amount', 'expected_closing_date', 'actual_closing_date', 'broker_id', 'supervisor_id', 'property_id'],
        'relations' => ['broker_id' => 'staff', 'supervisor_id' => 'staff', 'property_id' => 'property'],
        'description' => 'Read-only here. Applications are created and advanced through the borrower and staff workflows.',
    ],
    'submits' => [
        'title' => 'Application Borrowers',
        'pk' => ['application_id', 'borrower_id'],
        'columns' => ['application_id', 'borrower_id', 'is_primary'],
        'relations' => ['borrower_id' => 'borrower'],
    ],
    'applicationloanproduct' => [
        'title' => 'Loan Quotations',
        'pk' => ['application_id', 'product_id'],
        'columns' => ['application_id', 'product_id', 'quoted_interest_rate', 'quoted_loan_amount', 'quoted_date', 'is_selected', 'staff_confirmed_at'],
        'relations' => ['product_id' => 'product'],
    ],
    'applicationdocument' => [
        'title' => 'Application Documents',
        'pk' => ['application_id', 'document_number'],
        'columns' => ['application_id', 'document_number', 'borrower_id', 'document_type', 'status', 'expiration_date', 'upload_date'],
        'relations' => ['borrower_id' => 'borrower'],
    ],
    'task' => [
        'title' => 'Broker Tasks',
        'pk' => ['task_id'],
        'columns' => ['task_id', 'description', 'due_date', 'priority', 'task_status', 'completion_date', 'application_id', 'assigned_broker_id'],
        'relations' => ['assigned_broker_id' => 'staff'],
    ],
    'quote_response' => [
        'title' => 'Quote Responses',
        'pk' => ['application_id', 'product_id', 'borrower_id'],
        'columns' => ['application_id', 'product_id', 'borrower_id', 'response', 'responded_at'],
        'relations' => ['product_id' => 'product', 'borrower_id' => 'borrower'],
    ],
    'joint_application_invitation' => [
        'title' => 'Co-Borrower Invitations',
        'pk' => ['invitation_id'],
        'columns' => ['invitation_id', 'application_id', 'invited_by_borrower_id', 'invited_borrower_id', 'invitation_status', 'expires_at', 'responded_at'],
        'relations' => ['invited_by_borrower_id' => 'borrower', 'invited_borrower_id' => 'borrower'],
    ],
];
