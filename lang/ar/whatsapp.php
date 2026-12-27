<?php

// رسائل واتساب إلى العملاء وجهات اتصال البنايات. تُملأ المتغيرات في App\Support\WhatsApp.
// \u{200E} (علامة اتجاه من اليسار إلى اليمين، غير مرئية) قبل كل مبلغ: يبقى "$95.00" كما هو داخل النص العربي.
return [
    'receipt' => "إيصال دفع\n:place\nالمبلغ المستلم: \u{200E}:amount\nالتاريخ: :date\n:balance\nشكرًا لك.\n:app",
    'reminder' => "مرحبًا،\n:place\n:balance\nنرجو منك التكرّم بتسديد المبلغ في أقرب وقت ممكن. شكرًا لك.\n:app",
    'reminder_several' => "مرحبًا،\n\n:apartments\n\nنرجو منك التكرّم بتسديد المبلغ في أقرب وقت ممكن. شكرًا لك.\n:app",
    'reminder_line' => ":place\n:balance",
    'unit_place' => "البناية: :building\nالشقة: :unit",
    'commercial_place' => "البناية: :building\nالوحدة التجارية: :unit",
    'typed_place' => "البناية: :building\n:type: :unit",
    'property_place' => 'العقار: :property',
    'balance_due' => "الرصيد المتبقي: \u{200E}:amount",
    'credit' => "رصيد دائن لك: \u{200E}:amount",
    'paid_up' => "الرصيد: \u{200E}:amount (مسدَّد بالكامل)",
    'invite' => "مرحبًا :name،\nحسابك على :app جاهز. افتح هذا الرابط لإنشاء كلمة المرور الخاصة بك (صالح لمدة :days أيام، ولمرة واحدة فقط):\n:link\nبعدها سجّل الدخول برقم هاتفك \u{200E}:phone وكلمة المرور.\n:app",
    'renewal' => "مرحبًا :name،\nيتجدّد عقدك السنوي مع :app بتاريخ :date.:fee\nشكرًا لك.\n:app",
    'renewal_fee' => "الرسم السنوي: \u{200E}:amount",
    'receipt_pdf' => "سند قبض رقم \u{200E}:number\n:place\nالمبلغ المستلم: \u{200E}:amount\nالتاريخ: :date\n\nسند القبض (PDF، الرابط صالح لمدة :days أيام):\n:link\n\nشكرًا لك.\n:app",
    'statement' => "مرحبًا :name،\nكشف حسابك من :from إلى :to\n:place\n\nكشف الحساب (PDF، الرابط صالح لمدة :days أيام):\n:link\n\n:app",
    'statement_all' => 'جميع عقاراتك',
    'rent_due' => "مرحبًا :name،\nإيجار:\n:place\nالمبلغ: \u{200E}:amount\nتاريخ الاستحقاق: :date\nشكرًا لك.\n:app",
    'rent_overdue' => "مرحبًا :name،\nإيجار:\n:place\nالمبلغ المتبقي: \u{200E}:amount\nكان مستحقًا بتاريخ :date. نرجو منك التكرّم بتسديده في أقرب وقت ممكن. شكرًا لك.\n:app",
    'rent_overdue_total' => "مرحبًا :name،\nإيجار:\n:place\nمجموع المتأخرات: \u{200E}:amount\nأقدم استحقاق بتاريخ :date. نرجو منك التكرّم بتسديده في أقرب وقت ممكن. شكرًا لك.\n:app",
    'lease_renewal' => "مرحبًا :name،\nيتجدّد عقد إيجار:\n:place\nبتاريخ :date. نرجو التواصل معنا للاتفاق على التجديد.\nشكرًا لك.\n:app",
    'rent_receipt' => "إيصال إيجار\n:place\nالفترة: :period\nالمبلغ المستلم: \u{200E}:amount\nالتاريخ: :date\n:remaining\nشكرًا لك.\n:app",
    'rent_receipt_pdf' => "سند قبض رقم \u{200E}:number\nإيجار:\n:place\nالفترة: :period\nالمبلغ المستلم: \u{200E}:amount\nالتاريخ: :date\n\nسند القبض (PDF، الرابط صالح لمدة :days أيام):\n:link\n\nشكرًا لك.\n:app",
    'rent_remaining' => "المتبقي عن هذه الفترة: \u{200E}:amount",
    'rent_paid' => 'هذه الفترة مسدَّدة بالكامل.',
];
