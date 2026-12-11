<?php

/*
|--------------------------------------------------------------------------
| Patient messages
|--------------------------------------------------------------------------
|
| The messages a clinic sends its patients, by template code. These are the
| starting wording: the first time a clinic sends one, it is copied into the
| clinic's own `notification_templates` (code below), where the clinic can
| change it. {{placeholders}} are filled from the event.
|
| `reminder_hours_before`: when the appointment reminder goes out. A booking
| made inside that window gets no reminder (its confirmation is enough).
| `second_reminder_hours_before` is the optional later one, for clinics that
| switch it on in WhatsApp.
|
*/

return [

    'reminder_hours_before' => 24,

    'second_reminder_hours_before' => 2,

    /** Wall-clock hour a follow-up reminder is sent, the day before the review. */
    'follow_up_hour' => 9,

    /** Wall-clock hour a birthday wish is sent. */
    'birthday_hour' => 10,

    /*
     * Care advice sent after a procedure is recorded (`PatientMessaging::procedureAftercare`):
     * the first entry whose pattern matches the procedure's name is used, once per
     * consultation and kind. General advice only; it never replaces the doctor's.
     */
    'aftercare' => [
        'extraction' => ['pattern' => '/extract|removal of tooth/i', 'care' => 'Bite on the gauze for 30–45 minutes. Do not rinse, spit or use a straw for 24 hours, and eat soft, cool food today.'],
        'root_canal' => ['pattern' => '/root canal|\brct\b|endodont|pulpectomy/i', 'care' => 'The tooth may feel tender for a few days. Avoid chewing hard food on that side until the final filling or crown is placed.'],
        'implant' => ['pattern' => '/implant/i', 'care' => 'Some swelling is normal. Use a cold pack on the cheek today, eat soft food, and rinse gently from tomorrow.'],
        'surgery' => ['pattern' => '/wisdom|surgical|flap|gingivectomy|apicoectomy/i', 'care' => 'Keep a cold pack on the cheek for the first day, eat soft cool food, do not rinse hard for 24 hours, and take your medicines on time. Come back on the day we asked to have the stitches checked.'],
        'crown_bridge' => ['pattern' => '/crown|bridge|veneer|zirconia|ceramic cap|\bcap\b/i', 'care' => 'A temporary crown can come loose: avoid sticky and hard food on that side and do not pull floss upward around it. Call us at once if it falls off.'],
        'denture' => ['pattern' => '/denture/i', 'care' => 'Sore spots are common in the first week. Wear it as advised, take it out at night, and clean it daily. Come back if any spot hurts, and we will adjust it.'],
        'whitening' => ['pattern' => '/whiten|bleach/i', 'care' => 'Teeth can feel sensitive for a day or two. Avoid tea, coffee, red wine and smoking for 48 hours to keep the result.'],
        'braces' => ['pattern' => '/braces|aligner|orthodont|wire/i', 'care' => 'Teeth feel sore for 2–3 days after an adjustment: eat soft food and use the wax we gave you on any wire that pokes. Brush after every meal.'],
        'scaling' => ['pattern' => '/scaling|cleaning|prophylaxis|root planing/i', 'care' => 'Your gums may feel sensitive for a day or two. Brush gently twice a day with a soft brush.'],
        'filling' => ['pattern' => '/filling|restoration|composite/i', 'care' => 'If your mouth is numb, wait until it wears off before eating. Avoid very hard or sticky food for 24 hours.'],
    ],

    'templates' => [
        'procedure_aftercare' => [
            'name' => 'Care after a procedure',
            'subject' => 'Caring for yourself after your {{procedure}}',
            'content' => 'Hello {{patient}}, after your {{procedure}} at {{clinic}}: {{care}} Call us if you have any concerns.',
        ],
        'appointment_confirmed' => [
            'name' => 'Appointment confirmation',
            'subject' => 'Your appointment at {{clinic}}',
            'content' => 'Hello {{patient}}, your appointment with {{doctor}} at {{clinic}} is confirmed for {{when}}.',
        ],
        'appointment_reminder' => [
            'name' => 'Appointment reminder',
            'subject' => 'Reminder: your appointment at {{clinic}}',
            'content' => 'Hello {{patient}}, a reminder of your appointment with {{doctor}} at {{clinic}} on {{when}}.',
        ],
        'appointment_reminder_soon' => [
            'name' => 'Second reminder, 2 hours before',
            'subject' => 'See you soon at {{clinic}}',
            'content' => 'Hello {{patient}}, we will see you soon. Your appointment with {{doctor}} at {{clinic}} is on {{when}}.',
        ],
        'birthday_wish' => [
            'name' => 'Birthday wish',
            'subject' => 'Happy birthday from {{clinic}}',
            'content' => 'Happy birthday, {{patient}}! All of us at {{clinic}} wish you a healthy year ahead.',
        ],
        'appointment_rescheduled' => [
            'name' => 'Appointment rescheduled',
            'subject' => 'Your appointment at {{clinic}} has moved',
            'content' => 'Hello {{patient}}, your appointment at {{clinic}} is now on {{when}} with {{doctor}}.',
        ],
        'appointment_cancelled' => [
            'name' => 'Appointment cancelled',
            'subject' => 'Your appointment at {{clinic}} is cancelled',
            'content' => 'Hello {{patient}}, your appointment at {{clinic}} on {{when}} has been cancelled. Call us to book again.',
        ],
        'follow_up_reminder' => [
            'name' => 'Follow-up reminder',
            'subject' => 'Your review at {{clinic}}',
            'content' => 'Hello {{patient}}, {{doctor}} asked to see you again on {{when}}. Please book your visit with {{clinic}}.',
        ],
        'prescription_ready' => [
            'name' => 'Prescription issued',
            'subject' => 'Your prescription from {{clinic}}',
            'content' => 'Hello {{patient}}, your prescription {{number}} from {{doctor}} is ready. Ask {{clinic}} for a copy if you need one.',
        ],
        'appointment_missed' => [
            'name' => 'Missed appointment',
            'subject' => 'We missed you at {{clinic}}',
            'content' => 'Hello {{patient}}, we missed you at your appointment on {{when}}. Please contact {{clinic}} to book a new time.',
        ],
        'checkin_confirmation' => [
            'name' => 'Check-in confirmation',
            'subject' => 'You are checked in at {{clinic}}',
            'content' => 'Hello {{patient}}, you are checked in at {{clinic}}. Your token is {{token}}.',
        ],
        'queue_turn' => [
            'name' => 'Your turn',
            'subject' => 'It is your turn at {{clinic}}',
            'content' => 'Hello {{patient}}, it is your turn now at {{clinic}}. Please come in.',
        ],
        'dental_plan_waiting' => [
            'name' => 'Treatment waiting for a visit',
            'subject' => 'Your treatment at {{clinic}}',
            'content' => 'Hello {{patient}}, your treatment at {{clinic}} is waiting for your next visit. Please book a time that suits you.',
        ],
        'dental_treatment_followup' => [
            'name' => 'Treatment follow-up',
            'subject' => 'Your next visit at {{clinic}}',
            'content' => 'Hello {{patient}}, this step of your treatment is complete. Please book your next visit with {{clinic}}.',
        ],
        'dental_procedure_followup' => [
            'name' => 'After-visit check',
            'subject' => 'After your visit to {{clinic}}',
            'content' => 'Hello {{patient}}, we hope you are feeling well after your visit to {{clinic}}. Call us if you have any concerns.',
        ],
        'physio_session_reminder' => [
            'name' => 'Session reminder',
            'subject' => 'Your session at {{clinic}}',
            'content' => 'Hello {{patient}}, a reminder of your session at {{clinic}} on {{when}}.',
        ],
        'physio_next_session' => [
            'name' => 'Next session',
            'subject' => 'Your next session at {{clinic}}',
            'content' => 'Hello {{patient}}, today\'s session at {{clinic}} is complete. Next: {{next}}.',
        ],
        'physio_package_balance' => [
            'name' => 'Package balance',
            'subject' => 'Sessions left at {{clinic}}',
            'content' => 'Hello {{patient}}, you have {{remaining}} session(s) left in your package at {{clinic}}.',
        ],
        'physio_package_expiry' => [
            'name' => 'Package expiry',
            'subject' => 'Your package at {{clinic}}',
            'content' => 'Hello {{patient}}, your session package at {{clinic}} is valid until {{date}}. Book your remaining sessions before then.',
        ],
        'bill_invoice' => [
            'name' => 'Invoice',
            'subject' => 'Your bill from {{clinic}}',
            'content' => 'Hello {{patient}}, your bill {{number}} for {{amount}} from {{clinic}} is ready.',
        ],
        'payment_due' => [
            'name' => 'Payment due',
            'subject' => 'Payment due at {{clinic}}',
            'content' => 'Hello {{patient}}, {{amount}} is due on bill {{number}} at {{clinic}}.',
        ],
        'payment_request' => [
            'name' => 'Payment request',
            'subject' => 'Pay your bill at {{clinic}}',
            'content' => 'Hello {{patient}}, {{amount}} is due on your bill at {{clinic}}. Pay by UPI with this link: {{link}}',
        ],
        'payment_overdue' => [
            'name' => 'Payment overdue',
            'subject' => 'Payment overdue at {{clinic}}',
            'content' => 'Hello {{patient}}, {{amount}} on bill {{number}} at {{clinic}} is overdue. Please contact us to settle it.',
        ],
        'payment_received' => [
            'name' => 'Payment received',
            'subject' => 'Payment received by {{clinic}}',
            'content' => 'Hello {{patient}}, {{clinic}} received {{amount}}. Balance due: {{balance}}.',
        ],
        'payment_receipt' => [
            'name' => 'Receipt',
            'subject' => 'Your receipt from {{clinic}}',
            'content' => 'Hello {{patient}}, receipt {{number}} for {{amount}} from {{clinic}}. Thank you.',
        ],
        'follow_up_due' => [
            'name' => 'Follow-up due today',
            'subject' => 'Your follow-up at {{clinic}}',
            'content' => 'Hello {{patient}}, your follow-up visit at {{clinic}} is due today ({{when}}). Please call us to book.',
        ],
        'feedback_request' => [
            'name' => 'Feedback request',
            'subject' => 'How was your visit to {{clinic}}?',
            'content' => 'Hello {{patient}}, thank you for visiting {{clinic}}. How was your experience? Reply to let us know.',
        ],
        'report_ready' => [
            'name' => 'Report ready',
            'subject' => 'Your report from {{clinic}}',
            'content' => 'Hello {{patient}}, your {{test}} result has been reviewed by your doctor. Contact {{clinic}} to discuss it.',
        ],
        'lab_work_ready' => [
            'name' => 'Lab work has arrived',
            'subject' => 'Your {{work}} has arrived at {{clinic}}',
            'content' => 'Hello {{patient}}, your {{work}} has arrived at {{clinic}}. Please book a visit to have it fitted.',
        ],
    ],
];
