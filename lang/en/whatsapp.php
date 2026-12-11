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
    'statement' => "Hello :name,\nYour account statement from :from to :to\n:place\n\nThe statement (PDF, link valid for :days days):\n:link\n\n:app",
    'statement_all' => 'All your properties',
];
