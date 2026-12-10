<?php

// إشعارات المالكين (داخل التطبيق وعلى الهاتف)، بلغة المالك. تُملأ المتغيرات في App\Notifications.
// \u{200E} (علامة اتجاه من اليسار إلى اليمين، غير مرئية) قبل كل مبلغ: يبقى "$95.00" كما هو داخل النص العربي.
return [
    'announcement_title' => 'إعلان جديد',
    'expense_title' => 'مصروف جديد',
    'balance_title' => 'تذكير شهري',
    'new_expense' => "مصروف جديد: :title، حصتك \u{200E}:amount عن الشقة :apartment",
    'balance' => "رصيدك المستحق \u{200E}:amount",
    'balance_apartments' => "رصيدك المستحق \u{200E}:amount (:apartments)",
    'balance_apartment' => "الشقة :apartment: \u{200E}:amount",
    'list_separator' => '، ',
    'push_title' => ':app · :title',
];
