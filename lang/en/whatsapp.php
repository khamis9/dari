<?php

// WhatsApp messages sent to owners, signed with the app name (:app). Placeholders are filled in by App\Support\WhatsApp.
return [
    'receipt' => "Payment receipt\nBuilding: :building\nApartment: :apartment\nAmount received: :amount\nDate: :date\n:balance\nThank you.\n:app",
    'reminder' => "Hello,\nBuilding: :building\nApartment: :apartment\n:balance\nWe kindly ask you to pay at your earliest convenience. Thank you.\n:app",
    'reminder_several' => "Hello,\n\n:apartments\n\nWe kindly ask you to pay at your earliest convenience. Thank you.\n:app",
    'reminder_line' => "Building: :building\nApartment: :apartment\n:balance",
    'balance_due' => 'Remaining balance: :amount',
    'credit' => 'Credit: :amount',
    'paid_up' => 'Balance: :amount (fully paid)',
    'invite' => "Hello :name,\nYour account on :app is ready. Open this link to create your password (valid for :days days, works once):\n:link\nThen log in with your phone number :phone and your password.\n:app",
];
