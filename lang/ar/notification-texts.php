<?php

// إشعارات العملاء (داخل التطبيق وعلى الهاتف)، بلغة العميل. تُملأ المتغيرات في App\Notifications.
// \u{200E} (علامة اتجاه من اليسار إلى اليمين، غير مرئية) قبل كل مبلغ: يبقى "$95.00" كما هو داخل النص العربي.
return [
    'announcement_title' => 'إعلان جديد',
    'expense_title' => 'مصروف جديد',
    'balance_title' => 'تذكير شهري',
    'renewal_title' => 'تجديد العقد',
    'new_expense' => "مصروف جديد: :title، حصتك \u{200E}:amount عن :property",
    'balance' => "رصيدك المستحق \u{200E}:amount",
    'balance_properties' => "رصيدك المستحق \u{200E}:amount (:apartments)",
    'balance_property' => ":property: \u{200E}:amount",
    'renewal' => 'يتجدّد عقدك السنوي بتاريخ :date',
    'renewal_fee' => "يتجدّد عقدك السنوي بتاريخ :date. الرسم السنوي: \u{200E}:amount",
    'apartment' => 'الشقة :name',
    'commercial_unit' => 'المحل :name',
    'list_separator' => '، ',
    'push_title' => ':app · :title',
];
