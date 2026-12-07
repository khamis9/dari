<?php

// رسائل واتساب إلى المالكين. تُملأ المتغيرات في App\Support\WhatsApp.
return [
    'receipt' => "إيصال دفع\nالبناية: :building\nالشقة: :apartment\nالمبلغ المستلم: :amount\nالتاريخ: :date\n:balance\nشكرًا لك.",
    'reminder' => "مرحبًا،\nالبناية: :building\nالشقة: :apartment\n:balance\nنرجو منك التكرّم بتسديد المبلغ في أقرب وقت ممكن. شكرًا لك.",
    'balance_due' => 'الرصيد المتبقي: :amount',
    'credit' => 'رصيد دائن لك: :amount',
    'paid_up' => 'الرصيد: :amount (مسدَّد بالكامل)',
];
