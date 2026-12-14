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
    'rent_due_title' => 'إيجار مستحق',
    'rent_overdue_title' => 'إيجار متأخر',
    'lease_renewal_title' => 'تجديد عقد الإيجار',
    'rent_due_soon' => "إيجار \u{200E}:amount عن :property مستحق بتاريخ :date",
    'rent_overdue' => "إيجار \u{200E}:amount عن :property كان مستحقًا بتاريخ :date ولم يُسدَّد بعد",
    'lease_renewal' => 'يتجدّد عقد إيجار :property بتاريخ :date',
    'maintenance_title' => 'الصيانة',
    'maintenance_status' => 'طلب الصيانة عن :property: :status',
    'admin_maintenance' => 'طلب صيانة جديد من :name عن :property',
    'admin_payment' => "دفعة بقيمة \u{200E}:amount عن :property، قبضها :name",
    'admin_rent_payment' => "دفعة إيجار بقيمة \u{200E}:amount عن :property، قبضها :name",
    'admin_rent_overdue' => "إيجار \u{200E}:amount من :name عن :property كان مستحقًا بتاريخ :date ولم يُسدَّد",
    'admin_lease_renewal' => 'يتجدّد عقد إيجار :name عن :property بتاريخ :date',
    'admin_contract_renewal' => 'يتجدّد عقد العميل :name بتاريخ :date',
    'apartment' => 'الشقة :name',
    'commercial_unit' => 'المحل :name',
    'list_separator' => '، ',
    'push_title' => ':app · :title',
];
