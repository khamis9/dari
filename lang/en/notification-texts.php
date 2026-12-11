<?php

// Notifications sent to clients (in-app and push), in the client's language. Filled in by App\Notifications.
return [
    'announcement_title' => 'New announcement',
    'expense_title' => 'New expense',
    'balance_title' => 'Monthly reminder',
    'renewal_title' => 'Contract renewal',
    'new_expense' => 'New expense: :title, your share :amount for :property',
    'balance' => 'Your balance is :amount',
    'balance_properties' => 'Your balance is :amount (:apartments)',
    'balance_property' => ':property: :amount',
    'renewal' => 'Your yearly contract renews on :date',
    'renewal_fee' => 'Your yearly contract renews on :date. Yearly fee: :amount',
    'apartment' => 'apartment :name',
    'commercial_unit' => 'commercial unit :name',
    'list_separator' => ', ',
    'push_title' => ':app · :title',
];
