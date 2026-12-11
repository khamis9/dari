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
];
