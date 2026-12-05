<?php

/*
|--------------------------------------------------------------------------
| WhatsApp templates the CRM sends by name
|--------------------------------------------------------------------------
|
| Business-initiated WhatsApp messages must use a template Meta has approved.
| The CRM looks each of these up by exact name, so a template with another name
| is invisible to it and the message is logged but never sent.
|
| `variables` are the values the CRM fills in, in order ({{1}}, {{2}}, ...).
| `examples` are the sample values Meta insists on when reviewing. Changing a
| variable's meaning here means changing the code that fills it in.
|
*/

return [

    'demo_reminder_client' => [
        'label' => 'Demo reminder to the client',
        'purpose' => 'Sent on the morning of a demo or meeting, to the person being met.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, this is a reminder that your OralCares demo is scheduled for {{2}}. Meeting details: {{3}}. We look forward to meeting you.',
        'variables' => ['Client name', 'Date and time', 'Meeting link or place'],
        'examples' => ['Dr. Sharma', '24 Nov 2026, 11:00 AM', 'https://meet.example.com/abc'],
        'buttons' => [],
    ],

    'demo_reminder_rep' => [
        'label' => 'Demo digest to the sales rep',
        'purpose' => 'Sent to a rep on the morning they have demos, with how many and when the first is.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, you have {{2}} demo(s) today. The first one is at {{3}}. Open OralCares for the details.',
        'variables' => ['Rep name', 'Number of demos', 'First demo time'],
        'examples' => ['Asha', '2', '11:00 AM'],
        'buttons' => [],
    ],

    'rep_daily_agenda' => [
        'label' => 'Daily agenda to the sales rep',
        'purpose' => 'Sent each morning with the rep\'s demos, trials and overdue follow-ups in one line.',
        'category' => 'UTILITY',
        'body' => 'Good morning {{1}}. Your day: {{2}}.',
        'variables' => ['Rep name', 'Summary of the day'],
        'examples' => ['Asha', '2 demos · 1 trial ending · 3 follow-ups overdue'],
        'buttons' => [],
    ],

    'attendance_reminder' => [
        'label' => 'Attendance reminder to staff',
        'purpose' => 'Sent to a staff member who is expected at work and has not checked in.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, you have not checked in today. Office started at {{2}}. Please check in on OralCares or apply for leave.',
        'variables' => ['Staff name', 'Office start time'],
        'examples' => ['Asha', '9:30 AM'],
        'buttons' => [],
    ],

    'demo_feedback_request' => [
        'label' => 'Feedback request after a demo',
        'purpose' => 'Sent after a demo is completed. The client taps one of three buttons and the answer is saved on the deal.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, thank you for attending the OralCares demo. How was it for you?',
        'variables' => ['Client name'],
        'examples' => ['Dr. Sharma'],
        'buttons' => ['Excellent', 'Good', 'Needs improvement'],
    ],

    'quotation_shared' => [
        'label' => 'Quotation shared with the client',
        'purpose' => 'Sent when a quotation is sent, with a link to open and download it.',
        'category' => 'UTILITY',
        'body' => 'Hello {{1}}, your OralCares quotation {{2}} is ready. You can view and download it here: {{3}} . Reply to this message if you have any questions.',
        'variables' => ['Client name', 'Quotation number', 'Link to the quotation'],
        'examples' => ['Dr. Sharma', 'QT-2026-0042', 'https://oralcares.example/q/abc123'],
        'buttons' => [],
    ],

];
