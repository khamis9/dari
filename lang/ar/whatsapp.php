<?php

// رسائل واتساب إلى المالكين. تُملأ المتغيرات في App\Support\WhatsApp.
// \u{200E} (علامة اتجاه من اليسار إلى اليمين، غير مرئية) قبل كل مبلغ: يبقى "$95.00" كما هو داخل النص العربي.
return [
    'receipt' => "إيصال دفع\nالبناية: :building\nالشقة: :apartment\nالمبلغ المستلم: \u{200E}:amount\nالتاريخ: :date\n:balance\nشكرًا لك.\n:app",
    'reminder' => "مرحبًا،\nالبناية: :building\nالشقة: :apartment\n:balance\nنرجو منك التكرّم بتسديد المبلغ في أقرب وقت ممكن. شكرًا لك.\n:app",
    'reminder_several' => "مرحبًا،\n\n:apartments\n\nنرجو منك التكرّم بتسديد المبلغ في أقرب وقت ممكن. شكرًا لك.\n:app",
    'reminder_line' => "البناية: :building\nالشقة: :apartment\n:balance",
    'balance_due' => "الرصيد المتبقي: \u{200E}:amount",
    'credit' => "رصيد دائن لك: \u{200E}:amount",
    'paid_up' => "الرصيد: \u{200E}:amount (مسدَّد بالكامل)",
    'invite' => "مرحبًا :name،\nحسابك على :app جاهز. افتح هذا الرابط لإنشاء كلمة المرور الخاصة بك (صالح لمدة :days أيام، ولمرة واحدة فقط):\n:link\nبعدها سجّل الدخول برقم هاتفك \u{200E}:phone وكلمة المرور.\n:app",
];
