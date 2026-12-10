<?php

// Notifications sent to owners (in-app and push), in the owner's language. Filled in by App\Notifications.
return [
    'announcement_title' => 'New announcement',
    'expense_title' => 'New expense',
    'balance_title' => 'Monthly reminder',
    'new_expense' => 'New expense: :title, your share :amount for apartment :apartment',
    'balance' => 'Your balance is :amount',
    'balance_apartments' => 'Your balance is :amount (:apartments)',
    'balance_apartment' => 'apartment :apartment: :amount',
    'list_separator' => ', ',
    'push_title' => ':app · :title',
];
