<?php

// WhatsApp messages sent to clients and building contacts, signed with the app name (:app). Placeholders are filled in by App\Support\WhatsApp.
return [
    'receipt' => "Payment receipt\n:place\nAmount received: :amount\nDate: :date\n:balance\nThank you.\n:app",
    'reminder' => "Hello,\n:place\n:balance\nWe kindly ask you to pay at your earliest convenience. Thank you.\n:app",
    'reminder_several' => "Hello,\n\n:apartments\n\nWe kindly ask you to pay at your earliest convenience. Thank you.\n:app",
    'reminder_line' => ":place\n:balance",
    'unit_place' => "Building: :building\nApartment: :unit",
    'commercial_place' => "Building: :building\nCommercial unit: :unit",
    'property_place' => 'Property: :property',
    'balance_due' => 'Remaining balance: :amount',
    'credit' => 'Credit: :amount',
    'paid_up' => 'Balance: :amount (fully paid)',
    'invite' => "Hello :name,\nYour account on :app is ready. Open this link to create your password (valid for :days days, works once):\n:link\nThen log in with your phone number :phone and your password.\n:app",
    'renewal' => "Hello :name,\nYour yearly contract with :app renews on :date.:fee\nThank you.\n:app",
    'renewal_fee' => 'Yearly fee: :amount',
    'receipt_pdf' => "Receipt voucher :number\n:place\nAmount received: :amount\nDate: :date\n\nThe receipt (PDF, link valid for :days days):\n:link\n\nThank you.\n:app",
    'statement' => "Hello :name,\nYour statement of account from :from to :to\n:place\n\nThe statement (PDF, link valid for :days days):\n:link\n\n:app",
    'statement_all' => 'All your properties',
    'rent_due' => "Hello :name,\nRent for:\n:place\nAmount: :amount\nDue on: :date\nThank you.\n:app",
    'rent_overdue' => "Hello :name,\nRent for:\n:place\nAmount still due: :amount\nIt was due on :date. We kindly ask you to pay at your earliest convenience. Thank you.\n:app",
    'rent_overdue_total' => "Hello :name,\nRent for:\n:place\nTotal overdue: :amount\nThe oldest amount was due on :date. We kindly ask you to pay at your earliest convenience. Thank you.\n:app",
    'lease_renewal' => "Hello :name,\nYour lease of:\n:place\nrenews on :date. Please contact us to agree on the renewal.\nThank you.\n:app",
    'rent_receipt' => "Rent receipt\n:place\nPeriod: :period\nAmount received: :amount\nDate: :date\n:remaining\nThank you.\n:app",
    'rent_receipt_pdf' => "Receipt voucher :number\nRent for:\n:place\nPeriod: :period\nAmount received: :amount\nDate: :date\n\nThe receipt (PDF, link valid for :days days):\n:link\n\nThank you.\n:app",
    'rent_remaining' => 'Still due for this period: :amount',
    'rent_paid' => 'This period is fully paid.',
];
