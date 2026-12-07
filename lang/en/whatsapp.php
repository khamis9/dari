<?php

// WhatsApp messages sent to owners. Placeholders are filled in by App\Support\WhatsApp.
return [
    'receipt' => "Payment receipt\nBuilding: :building\nApartment: :apartment\nAmount received: :amount\nDate: :date\n:balance\nThank you.",
    'reminder' => "Hello,\nBuilding: :building\nApartment: :apartment\n:balance\nWe kindly ask you to pay at your earliest convenience. Thank you.",
    'balance_due' => 'Remaining balance: :amount',
    'credit' => 'Credit: :amount',
    'paid_up' => 'Balance: :amount (fully paid)',
];
